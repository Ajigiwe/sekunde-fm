/* Sekunde FM — progressive enhancement only.
   Everything here is optional: without JavaScript the site is fully readable. */
(function () {
  'use strict';
  document.documentElement.setAttribute('data-app', '1');
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------- 1. mobile section drawer ---------- */
  var toggle = document.getElementById('navtoggle');
  var bar = document.getElementById('catbar');
  if (toggle && bar) {
    var setOpen = function (open) {
      bar.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    toggle.addEventListener('click', function () {
      setOpen(!bar.classList.contains('is-open'));
    });
    document.addEventListener('click', function (e) {
      if (!bar.classList.contains('is-open')) return;
      if (bar.contains(e.target) || toggle.contains(e.target)) return;
      setOpen(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });
  }

  /* ---------- 2. scroll reveal ---------- */
  var revealables = document.querySelectorAll('.reveal');
  if (revealables.length) {
    if (reduce || !('IntersectionObserver' in window)) {
      revealables.forEach(function (el) { el.classList.add('is-visible'); });
    } else {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) return;
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        });
      }, { rootMargin: '0px 0px -60px 0px', threshold: 0.05 });
      revealables.forEach(function (el) { io.observe(el); });
    }
  }

  /* ---------- 3. reading progress ---------- */
  var progress = document.getElementById('progress');
  var totop = document.getElementById('totop');
  var masthead = document.getElementById('masthead');

  var onScroll = function () {
    var y = window.scrollY || document.documentElement.scrollTop;
    var height = document.documentElement.scrollHeight - window.innerHeight;

    if (progress) {
      var pct = height > 200 ? Math.min(100, (y / height) * 100) : 0;
      progress.style.width = pct.toFixed(2) + '%';
    }
    if (totop) totop.classList.toggle('is-on', y > 700);
    if (masthead) masthead.classList.toggle('is-tight', y > 120);
  };

  var queued = false;
  window.addEventListener('scroll', function () {
    if (queued) return;
    queued = true;
    window.requestAnimationFrame(function () { onScroll(); queued = false; });
  }, { passive: true });
  onScroll();

  /* ---------- 4. back to top ---------- */
  if (totop) {
    totop.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
    });
  }

  /* ---------- 5. breaking ticker rotation ---------- */
  var items = document.querySelectorAll('.ticker__item');
  if (items.length > 1 && !reduce) {
    var index = 0;
    setInterval(function () {
      items[index].classList.add('is-hidden');
      index = (index + 1) % items.length;
      items[index].classList.remove('is-hidden');
    }, 5000);
  }

  /* ---------- 6. fade images in once decoded ---------- */
  if (!reduce) {
    document.querySelectorAll('img').forEach(function (img) {
      if (img.complete) return;
      img.style.opacity = '0';
      img.style.transition = 'opacity .35s ease';
      var show = function () { img.style.opacity = '1'; };
      img.addEventListener('load', show, { once: true });
      img.addEventListener('error', show, { once: true });
    });
  }
})();
