(function () {
  'use strict';
  var enabled = (document.querySelector('meta[name="pwa-enabled"]') || {}).content === '1';
  var swUrl = (document.querySelector('meta[name="sw-url"]') || {}).content;
  var btn = document.getElementById('pwa-install');
  var deferred = null;

  if ('serviceWorker' in navigator && swUrl) {
    if (enabled) {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register(swUrl).catch(function () { /* butuh HTTPS; abaikan */ });
      });
    } else {
      // PWA dimatikan di Pengaturan: bersihkan service worker & cache lama.
      navigator.serviceWorker.getRegistrations().then(function (rs) { rs.forEach(function (r) { r.unregister(); }); }).catch(function () {});
      if (window.caches) { caches.keys().then(function (ks) { ks.forEach(function (k) { if (k.indexOf('rp-') === 0) { caches.delete(k); } }); }).catch(function () {}); }
    }
  }

  var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;

  window.addEventListener('beforeinstallprompt', function (e) {
    if (!enabled || standalone) { return; }
    e.preventDefault();
    deferred = e;
    if (btn) { btn.classList.remove('d-none'); }
  });
  if (btn) {
    btn.addEventListener('click', function () {
      if (!deferred) { return; }
      deferred.prompt();
      deferred.userChoice.finally(function () { deferred = null; btn.classList.add('d-none'); });
    });
  }
  window.addEventListener('appinstalled', function () { if (btn) { btn.classList.add('d-none'); } });
})();
