(function () {
  'use strict';
  var root = document.documentElement;
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var icons = { light: 'bi-sun', dark: 'bi-moon-stars', auto: 'bi-circle-half' };

  function mode() { return root.getAttribute('data-theme-mode') || 'auto'; }

  function apply(m) {
    var dark = m === 'dark' || (m === 'auto' && mq && mq.matches);
    root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
    root.setAttribute('data-theme-mode', m);
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) { meta.setAttribute('content', dark ? '#0b1220' : '#0f2a47'); }
    var ico = document.getElementById('theme-ico');
    if (ico) { ico.className = 'bi ' + icons[m]; }
    document.querySelectorAll('[data-theme-set]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-theme-set') === m);
    });
  }

  function set(m) {
    try { localStorage.setItem('rp-theme', m); } catch (e) {}
    apply(m);
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-theme-set],[data-theme-cycle]') : null;
    if (!b) { return; }
    if (b.hasAttribute('data-theme-cycle')) {
      var order = ['auto', 'light', 'dark'];
      set(order[(order.indexOf(mode()) + 1) % 3]);
    } else {
      var m = b.getAttribute('data-theme-set');
      if (icons[m]) { set(m); }
    }
  });

  if (mq) {
    var onChange = function () { if (mode() === 'auto') { apply('auto'); } };
    if (mq.addEventListener) { mq.addEventListener('change', onChange); } else if (mq.addListener) { mq.addListener(onChange); }
  }
  apply(mode());
})();
