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
