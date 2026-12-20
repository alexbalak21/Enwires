document.addEventListener('DOMContentLoaded', function () {
  // --- mobile menu ---------------------------------------------------------
  var toggle = document.getElementById('navToggle');
  var nav = document.getElementById('siteNav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var isOpen = nav.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    nav.querySelectorAll('a').forEach(function (link) {
      link.addEventListener('click', function () {
        nav.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
      });
    });
  }

  // --- YouTube / Vimeo: nothing is loaded from them until the visitor presses play -------
  document.querySelectorAll('[data-enw-embed]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var f = document.createElement('iframe');
      f.src = btn.getAttribute('data-enw-embed');
      f.title = btn.getAttribute('data-enw-embed-title') || 'Video';
      f.className = 'absolute inset-0 h-full w-full';
      f.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture');
      f.setAttribute('allowfullscreen', '');
      f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
      btn.parentNode.replaceChild(f, btn);
    });
  });

  // --- silent looping videos -------------------------------------------------
  // Start when scrolled into view, stop when out of view, never autoplay for visitors who asked for
  // reduced motion, and always offer a pause button (WCAG 2.2.2). Without JS the poster image shows.
  var loops = document.querySelectorAll('video[data-enw-loop]');
  if (loops.length) {
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    loops.forEach(function (video) {
      var btn = video.parentNode.querySelector('[data-enw-video-toggle]');
      var userPaused = reduce;          // reduced motion starts paused
      function label() {
        if (!btn) return;
        var paused = video.paused;
        btn.textContent = paused ? '\u25B6' : '\u275A\u275A';
        btn.setAttribute('aria-label', paused ? 'Play video' : 'Pause video');
      }
      function play() { video.preload = 'auto'; var p = video.play(); if (p && p.catch) p.catch(function () {}); }
      if (btn) btn.addEventListener('click', function () {
        userPaused = !video.paused;
        if (userPaused) video.pause(); else play();
      });
      video.addEventListener('play', label);
      video.addEventListener('pause', label);
      label();
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
          entries.forEach(function (e) {
            if (e.isIntersecting && !userPaused) play(); else if (!e.isIntersecting) video.pause();
          });
        }, { threshold: 0.25 }).observe(video);
      } else if (!userPaused) {
        play();
      }
    });
  }
});

// --- contact form: signed time token + inline result (works without JS too: the form posts normally) ---
(function () {
  var form = document.querySelector('form[data-enw-contact]');
  if (!form || !window.fetch) return;
  var tokenInput = form.querySelector('[data-enw-token]');
  var status = document.querySelector('[data-enw-form-status]');
  function loadToken() {
    if (tokenInput.value) return;
    fetch('/api/contact/token', { credentials: 'same-origin' }).then(function (r) { return r.json(); })
      .then(function (d) { tokenInput.value = d.token || ''; }).catch(function () {});
  }
  form.addEventListener('focusin', loadToken, { once: true });
  function show(ok, text) {
    if (!status) return;
    status.textContent = '';
    var d = document.createElement('div');
    d.className = 'mb-6 rounded-[2px] border px-[18px] py-3.5 text-[.95rem] ' + (ok
      ? 'border-[#B9DCBB] bg-[#E4F2E5] text-[#1E5A24]' : 'border-[#F1B4AB] bg-[#FBE4E1] text-[#8A1B0E]');
    d.textContent = text; status.appendChild(d);
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = form.querySelector('button[type=submit]'); if (btn) btn.disabled = true;
    var go = function () {
      fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.ok) { show(true, d.message || ''); form.reset(); tokenInput.value = ''; }
          else show(false, (d.messages || []).join(' ') || 'Error');
        }).catch(function () { form.submit(); })
        .then(function () { if (btn) btn.disabled = false; });
    };
    if (!tokenInput.value) { loadToken(); setTimeout(go, 3200); } else go();   // the server wants the form to have been open for 3 s
  });
})();
