/* Sekunde FM redesign — prototype behaviours.
   Everything here is progressive: the pages read fine without JS. */
(function () {
  'use strict';

  var toastEl = document.querySelector('.toast');
  var toastTimer;

  function toast(message) {
    if (!toastEl) return;
    toastEl.textContent = message;
    toastEl.classList.add('is-open');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
      toastEl.classList.remove('is-open');
    }, 3200);
  }

  /* ---------- date + clock (Africa/Accra) ---------- */
  function tick() {
    var now = new Date();
    var dateEl = document.getElementById('today-date');
    var clockEl = document.getElementById('live-clock');
    try {
      if (dateEl) {
        dateEl.textContent = now.toLocaleDateString('en-GB', {
          timeZone: 'Africa/Accra', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
        });
      }
      if (clockEl) {
        clockEl.textContent = now.toLocaleTimeString('en-GB', {
          timeZone: 'Africa/Accra', hour: '2-digit', minute: '2-digit'
        }) + ' GMT';
      }
    } catch (e) { /* older engines: leave the static text */ }
  }
  tick();
  setInterval(tick, 30000);

  /* ---------- footer year ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('[data-year]'), function (el) {
    el.textContent = String(new Date().getFullYear());
  });

  /* ---------- mobile nav ---------- */
  var navToggle = document.querySelector('.nav__toggle');
  var navList = document.getElementById('nav-list');
  if (navToggle && navList) {
    navToggle.addEventListener('click', function () {
      var open = navList.classList.toggle('is-open');
      navToggle.setAttribute('aria-expanded', String(open));
    });
    navList.addEventListener('click', function (e) {
      if (e.target.closest('a') && window.matchMedia('(max-width: 860px)').matches) {
        navList.classList.remove('is-open');
        navToggle.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* ---------- mobile search ---------- */
  var masthead = document.querySelector('.masthead');
  var searchToggle = document.querySelector('[data-search-toggle]');
  if (searchToggle && masthead) {
    searchToggle.addEventListener('click', function () {
      masthead.classList.toggle('is-search');
      var input = masthead.querySelector('.search input');
      if (masthead.classList.contains('is-search') && input) input.focus();
    });
  }

  /* ---------- listen buttons + player ---------- */
  var player = document.querySelector('.player');
  var playing = false;
  function setPlaying(next) {
    playing = next;
    Array.prototype.forEach.call(document.querySelectorAll('.player__btn'), function (btn) {
      btn.setAttribute('aria-label', playing ? 'Pause live stream' : 'Play live stream');
      btn.innerHTML = playing
        ? '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4h4v16H7zM13 4h4v16h-4z"/></svg>'
        : '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg>';
    });
    var state = document.querySelector('[data-player-state]');
    if (state) state.textContent = playing ? 'Playing' : 'On air';
    if (player) player.classList.toggle('is-playing', playing);
    try { localStorage.setItem('sfm:playing', playing ? '1' : '0'); } catch (e) { /* private mode */ }
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-play]'), function (el) {
    el.addEventListener('click', function (e) {
      e.preventDefault();
      setPlaying(!playing);
      if (playing) toast('Live stream will connect here — this is a design prototype.');
    });
  });

  /* keep the player state across page loads, the way a real station player would */
  try {
    if (localStorage.getItem('sfm:playing') === '1') setPlaying(true);
  } catch (e) { /* private mode */ }

  /* listen-to-this-story (radio/news crossover) */
  Array.prototype.forEach.call(document.querySelectorAll('[data-listen-story]'), function (btn) {
    btn.addEventListener('click', function () {
      toast('The audio version of this story would play here.');
    });
  });

  /* ---------- share ---------- */
  var pageUrl = location.href;
  var pageTitle = document.title;
  Array.prototype.forEach.call(document.querySelectorAll('[data-share]'), function (btn) {
    btn.addEventListener('click', function () {
      var kind = btn.getAttribute('data-share');
      if (kind === 'copy') {
        if (navigator.clipboard) {
          navigator.clipboard.writeText(pageUrl).then(function () {
            toast('Link copied to clipboard.');
          }, function () { toast('Could not copy the link.'); });
        } else {
          toast('Copy this page address from the browser bar.');
        }
        return;
      }
      var urls = {
        facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(pageUrl),
        x: 'https://twitter.com/intent/tweet?url=' + encodeURIComponent(pageUrl) + '&text=' + encodeURIComponent(pageTitle),
        whatsapp: 'https://wa.me/?text=' + encodeURIComponent(pageTitle + ' ' + pageUrl)
      };
      if (urls[kind]) window.open(urls[kind], '_blank', 'noopener');
    });
  });

  /* ---------- section filters (news page) ---------- */
  var chips = Array.prototype.slice.call(document.querySelectorAll('[data-filter]'));
  var rows = Array.prototype.slice.call(document.querySelectorAll('.archive__list [data-section]'));
  function applyFilter(name) {
    chips.forEach(function (chip) {
      chip.setAttribute('aria-pressed', String(chip.getAttribute('data-filter') === name));
    });
    var shown = 0;
    rows.forEach(function (row) {
      var match = name === 'all' || row.getAttribute('data-section').split(' ').indexOf(name) !== -1;
      row.hidden = !match;
      if (match) shown++;
    });
    var pager = document.querySelector('.pager');
    if (pager) pager.hidden = name !== 'all';
    var empty = document.getElementById('filter-empty');
    if (empty) empty.hidden = shown !== 0;
  }
  if (chips.length) {
    chips.forEach(function (chip) {
      chip.addEventListener('click', function () {
        applyFilter(chip.getAttribute('data-filter'));
      });
    });
    var wanted = new URLSearchParams(location.search).get('section');
    if (wanted && chips.some(function (c) { return c.getAttribute('data-filter') === wanted; })) {
      applyFilter(wanted);
    }
  }

  /* ---------- programme day tabs ---------- */
  var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-day]'));
  if (tabs.length) {
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        var day = tab.getAttribute('data-day');
        tabs.forEach(function (t) {
          t.setAttribute('aria-selected', String(t === tab));
        });
        Array.prototype.forEach.call(document.querySelectorAll('[data-day-panel]'), function (panel) {
          panel.hidden = panel.getAttribute('data-day-panel') !== day;
        });
      });
    });
  }

  /* ---------- prototype forms ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('form[data-prototype]'), function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      toast('Prototype only — this form is not connected to a server yet.');
      form.reset();
    });
  });
})();
