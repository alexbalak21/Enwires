/* Chunked video upload (see admin/video-upload.php).
 *
 *   EnwVideoUpload.upload(file, csrfToken, onProgress(fraction)) -> Promise<{name, size, videos}>
 *   EnwVideoUpload.format(bytes)                                  -> "12.3 MB"
 *
 * The file is cut into pieces sized by the server, each sent with its own request and retried a few
 * times, so a long upload survives a network hiccup and PHP's per-request limits.
 */
window.EnwVideoUpload = (function () {
  'use strict';
  var URL_ = 'video-upload.php';

  function format(n) {
    if (n >= 1073741824) return (n / 1073741824).toFixed(1) + ' GB';
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    return Math.max(1, Math.round(n / 1024)) + ' KB';
  }
  function post(action, csrf, init) {
    init.method = 'POST'; init.credentials = 'same-origin';
    init.headers = Object.assign({ 'X-CSRF-Token': csrf }, init.headers || {});
    return fetch(URL_ + '?action=' + action, init).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Unexpected answer from the server (HTTP ' + r.status + ').' }; });
    });
  }
  function sendChunk(id, index, blob, csrf, tries) {
    var fd = new FormData();
    fd.append('id', id); fd.append('index', String(index)); fd.append('file', blob, 'piece');
    return post('chunk', csrf, { body: fd }).then(function (j) {
      if (j.ok) return j;
      if (tries > 1 && !/expired|Unknown|larger/.test(j.error || '')) return sendChunk(id, index, blob, csrf, tries - 1);
      throw new Error(j.error || 'Upload failed.');
    }, function (e) {
      if (tries > 1) return new Promise(function (res) { setTimeout(res, 1200); }).then(function () { return sendChunk(id, index, blob, csrf, tries - 1); });
      throw new Error('Network problem while uploading.');
    });
  }
  /** A JPEG of the video at about 1 s, or null if the browser cannot decode this file. */
  function capturePoster(file) {
    return new Promise(function (resolve) {
      var done = false, url = URL.createObjectURL(file), v = document.createElement('video');
      function finish(blob) { if (done) return; done = true; URL.revokeObjectURL(url); resolve(blob); }
      setTimeout(function () { finish(null); }, 8000);
      v.muted = true; v.preload = 'auto'; v.playsInline = true;
      v.addEventListener('error', function () { finish(null); });
      v.addEventListener('loadedmetadata', function () { v.currentTime = Math.min(1, (v.duration || 2) / 10); });
      v.addEventListener('seeked', function () {
        try {
          var w = Math.min(1280, v.videoWidth), h = Math.round(v.videoHeight * w / v.videoWidth);
          var c = document.createElement('canvas'); c.width = w; c.height = h;
          c.getContext('2d').drawImage(v, 0, 0, w, h);
          c.toBlob(function (b) { finish(b); }, 'image/jpeg', 0.82);
        } catch (e) { finish(null); }
      });
      v.src = url;
    });
  }

  function upload(file, csrf, onProgress) {
    return post('init', csrf, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ name: file.name, size: file.size }) })
      .then(function (init) {
        if (!init.ok) throw new Error(init.error || 'The server refused this file.');
        var total = Math.ceil(file.size / init.chunk), i = 0;
        function next() {
          if (i >= total) return Promise.resolve();
          var blob = file.slice(i * init.chunk, Math.min(file.size, (i + 1) * init.chunk));
          return sendChunk(init.id, i, blob, csrf, 3).then(function () {
            i++; if (onProgress) onProgress(i / total);
            return next();
          });
        }
        return next().then(function () {
          return post('finish', csrf, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: init.id }) });
        }).then(function (fin) {
          if (!fin.ok) throw new Error(fin.error || 'Could not finish the upload.');
          // Best effort: a picture of the video becomes its poster (never blocks or fails the upload).
          return capturePoster(file).then(function (blob) {
            if (!blob) return fin;
            var fd = new FormData(); fd.append('name', fin.name); fd.append('file', blob, 'poster.jpg');
            return post('poster', csrf, { body: fd }).then(function () { return fin; }, function () { return fin; });
          }, function () { return fin; });
        }, function (err) {
          post('abort', csrf, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: init.id }) });
          throw err;
        });
      });
  }
  return { upload: upload, format: format };
})();
