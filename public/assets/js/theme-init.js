/* Dijalankan sinkron di <head> agar tidak ada kilatan tema yang salah. */
(function () {
  var root = document.documentElement, mode = null;
  try { mode = localStorage.getItem('rp-theme'); } catch (e) {}
  if (mode !== 'light' && mode !== 'dark' && mode !== 'auto') {
    mode = root.getAttribute('data-default-theme');
    if (mode !== 'light' && mode !== 'dark') { mode = 'auto'; }
  }
  var dark = mode === 'dark' || (mode === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
  root.setAttribute('data-theme-mode', mode);
})();
