/* Zero-flash color-scheme initialization before CSS paints */
(function () {
  try {
    var saved = localStorage.getItem('color-scheme');
    if (saved === 'light' || saved === 'dark') {
      var meta = document.querySelector('meta[name="color-scheme"]');
      if (meta) {
        meta.setAttribute('content', saved);
      }
      document.documentElement.setAttribute('data-theme', saved);
    }
  } catch (_) {}
})();
