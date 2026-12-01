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
          return fin;
        }, function (err) {
          post('abort', csrf, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: init.id }) });
          throw err;
        });
      });
  }
  return { upload: upload, format: format };
})();
