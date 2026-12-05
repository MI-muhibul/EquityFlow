/* EquityFlow UI Progressive Enhancement: Fonts, Theme Toggle, Validation ARIA & Double-Submit Guard */
(function () {
  var STORAGE_KEY = 'color-scheme';

  function activateFonts() {
    var fontLink = document.getElementById('google-fonts-css');
    if (!fontLink) return;
    if (fontLink.sheet) {
      fontLink.media = 'all';
    } else {
      fontLink.addEventListener('load', function () {
        fontLink.media = 'all';
      });
    }
  }
  activateFonts();

  function getResolvedTheme() {
    var attr = document.documentElement.getAttribute('data-theme');
    if (attr === 'light' || attr === 'dark') {
      return attr;
    }
    try {
      var saved = localStorage.getItem(STORAGE_KEY);
      if (saved === 'light' || saved === 'dark') {
        return saved;
      }
    } catch (_) {}
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }

  function applyTheme(theme) {
    var meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) {
      meta.setAttribute('content', theme);
    }
    document.documentElement.setAttribute('data-theme', theme);
    var isDark = theme === 'dark';
    document.querySelectorAll('#theme-toggle, [data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      var icon = btn.querySelector('[data-theme-icon]');
      if (icon) {
        icon.textContent = isDark ? '☀️' : '🌙';
      }
      var label = btn.querySelector('[data-theme-label]');
      if (label) {
        var nextText = isDark ? label.getAttribute('data-light-label') : label.getAttribute('data-dark-label');
        if (nextText) label.textContent = nextText;
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    activateFonts();
    applyTheme(getResolvedTheme());

    document.addEventListener('click', function (e) {
      var target = e.target && e.target.closest ? e.target.closest('#theme-toggle, [data-theme-toggle]') : null;
      if (target) {
        var next = getResolvedTheme() === 'dark' ? 'light' : 'dark';
        try {
          localStorage.setItem(STORAGE_KEY, next);
        } catch (_) {}
        applyTheme(next);
        return;
      }

      var menuTheme = e.target && e.target.closest ? e.target.closest('#theme-toggle-menu') : null;
      if (menuTheme) {
        var choice = menuTheme.getAttribute('data-theme-choice');
        if (choice !== 'light' && choice !== 'dark') return;
        try {
          localStorage.setItem(STORAGE_KEY, choice);
        } catch (_) {}
        applyTheme(choice);
        return;
      }

      var openDlgBtn = e.target && e.target.closest ? e.target.closest('[data-open-dialog]') : null;
      if (openDlgBtn) {
        var dlg = document.getElementById(openDlgBtn.getAttribute('data-open-dialog'));
        if (dlg && typeof dlg.showModal === 'function') {
          dlg.showModal();
        }
        return;
      }

      var closeDlgBtn = e.target && e.target.closest ? e.target.closest('[data-close-dialog]') : null;
      if (closeDlgBtn) {
        var closeDlg = document.getElementById(closeDlgBtn.getAttribute('data-close-dialog'));
        if (closeDlg && typeof closeDlg.close === 'function') {
          closeDlg.close();
        }
        return;
      }

      if (e.target && e.target.tagName === 'DIALOG' && e.target.classList.contains('ef-dialog')) {
        e.target.close();
      }
    });

    window.addEventListener('storage', function (e) {
      if (e.key === STORAGE_KEY && (e.newValue === 'light' || e.newValue === 'dark')) {
        applyTheme(e.newValue);
      }
    });

    // Double-submit guard on valid POST forms
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.tagName !== 'FORM') return;
      if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;

      form.setAttribute('aria-busy', 'true');
      var submitter = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
      if (submitter) {
        submitter.disabled = true;
      }
    });

    // Sync aria-invalid, aria-describedby, and polite live announcements with :user-invalid
    var linkError = function (el, shown) {
      var errorId = el.dataset.error;
      if (!errorId) return;
      var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (id) {
        return id && id !== errorId;
      });
      if (shown) ids.push(errorId);
      if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
      else el.removeAttribute('aria-describedby');
    };

    var announcer = document.createElement('div');
    announcer.setAttribute('aria-live', 'polite');
    announcer.classList.add('visually-hidden');
    document.body.append(announcer);
    var announceTimer;
    var announcedField;

    var spokenText = function (node) {
      var copy = node.cloneNode(true);
      copy.querySelectorAll('[aria-hidden="true"]').forEach(function (n) { n.remove(); });
      copy.querySelectorAll('[role="img"][aria-label]').forEach(function (n) {
        n.replaceWith(n.getAttribute('aria-label') + ': ');
      });
      return copy.textContent.replace(/\s+/g, ' ').trim();
    };

    var announceError = function (el) {
      var error = document.getElementById(el.dataset.error);
      if (!error) return;
      var label = el.labels && el.labels[0] ? spokenText(el.labels[0]) + ': ' : '';
      clearTimeout(announceTimer);
      announcer.textContent = '';
      announcedField = el;
      announceTimer = setTimeout(function () {
        announcer.textContent = label + spokenText(error);
      }, 500);
    };

    var flagged = new WeakSet();
    var announced = new WeakSet();
    var syncAria = function (el, announce) {
      if (!el || !el.matches || !el.matches('input, select, textarea')) return;
      var invalid = el.matches(':user-invalid');
      if (invalid) {
        if (announce && !announced.has(el)) {
          announceError(el);
          announced.add(el);
        }
        el.setAttribute('aria-invalid', 'true');
        linkError(el, true);
        flagged.add(el);
      } else if (flagged.has(el) || el.getAttribute('aria-invalid') !== 'true') {
        el.setAttribute('aria-invalid', 'false');
        linkError(el, false);
        flagged.delete(el);
        announced.delete(el);
        if (announcedField === el) {
          clearTimeout(announceTimer);
          announcer.textContent = '';
        }
      }
    };

    document.querySelectorAll('input, select, textarea').forEach(function (el) { syncAria(el, false); });
    document.addEventListener('blur', function (e) { syncAria(e.target, true); }, true);
    document.addEventListener('input', function (e) {
      if (e.target && e.target.hasAttribute && e.target.hasAttribute('aria-invalid')) {
        syncAria(e.target, false);
      }
    });
    document.addEventListener('change', function (e) { syncAria(e.target, true); }, true);
    document.addEventListener('invalid', function (e) {
      announced.add(e.target);
      syncAria(e.target, false);
    }, true);
    document.addEventListener('reset', function (e) {
      setTimeout(function () {
        if (e.target && e.target.elements) {
          Array.prototype.forEach.call(e.target.elements, function (el) { syncAria(el, false); });
        }
      });
    }, true);

    // Progressive-enhanced instant PJAX router & hover prefetch for MPA routes
    var navCache = new Map();
    var NAV_TTL_MS = 15000;
    var progressBar = document.createElement('div');
    progressBar.className = 'ef-nav-progress';
    document.body.append(progressBar);

    var isEligibleLink = function (a) {
      if (!a || a.tagName !== 'A') return false;
      if (a.target && a.target !== '_self') return false;
      if (a.hasAttribute('download')) return false;
      var href = a.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#') return false;
      try {
        var url = new URL(a.href, window.location.href);
        if (url.origin !== window.location.origin) return false;
        if (!/index\.php$/i.test(url.pathname) && url.pathname !== '/') return false;
        var q = url.search || '';
        if (/logout|google-login|google-callback|action=|lang=|theme=|export=|print=/i.test(q)) return false;
        return true;
      } catch (_) {
        return false;
      }
    };

    var supportsSpeculation = typeof HTMLScriptElement !== 'undefined'
      && typeof HTMLScriptElement.supports === 'function'
      && HTMLScriptElement.supports('speculationrules');
    var linkPrefetched = new Set();

    var prefetchPage = function (urlStr) {
      var now = Date.now();
      var cached = navCache.get(urlStr);
      if (cached && (now - cached.ts) < NAV_TTL_MS) {
        return cached.promise;
      }
      if (!supportsSpeculation && !linkPrefetched.has(urlStr)) {
        linkPrefetched.add(urlStr);
        var link = document.createElement('link');
        link.rel = 'prefetch';
        link.href = urlStr;
        document.head.append(link);
      }
      var p = fetch(urlStr, { credentials: 'same-origin', headers: { 'X-Requested-With': 'ef-nav' } })
        .then(function (res) {
          if (!res.ok || res.redirected) {
            navCache.delete(urlStr);
            return null;
          }
          return res.text();
        })
        .catch(function () {
          navCache.delete(urlStr);
          return null;
        });
      navCache.set(urlStr, { ts: now, promise: p });
      return p;
    };

    document.addEventListener('submit', function () {
      navCache.clear();
    }, true);

    document.addEventListener('pointerenter', function (e) {
      var a = e.target && e.target.closest ? e.target.closest('a') : null;
      if (isEligibleLink(a)) prefetchPage(a.href);
    }, true);

    var swapDocument = function (html, targetUrl, push) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var newMain = doc.getElementById('main-content');
      var curMain = document.getElementById('main-content');
      if (!newMain || !curMain) return false;
      if (newMain.querySelector('style, script')) return false;

      var newHeader = doc.querySelector('header.app-header');
      var curHeader = document.querySelector('header.app-header');
      if (newHeader && curHeader) {
        curHeader.replaceWith(newHeader);
      }
      curMain.replaceWith(newMain);
      document.title = doc.title || document.title;
      if (push) {
        history.pushState({ efNav: true }, '', targetUrl);
      }
      applyTheme(getResolvedTheme());
      document.querySelectorAll('input, select, textarea').forEach(function (el) { syncAria(el, false); });
      window.scrollTo({ top: 0, behavior: 'auto' });
      return true;
    };

    var navigateTo = function (urlStr, push) {
      progressBar.classList.add('is-loading');
      prefetchPage(urlStr).then(function (html) {
        progressBar.classList.remove('is-loading');
        if (!html || !swapDocument(html, urlStr, push)) {
          window.location.href = urlStr;
        }
      });
    };

    document.addEventListener('click', function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target && e.target.closest ? e.target.closest('a') : null;
      if (!isEligibleLink(a)) return;
      if (a.href === window.location.href) return;
      e.preventDefault();
      navigateTo(a.href, true);
    });

    window.addEventListener('popstate', function () {
      navigateTo(window.location.href, false);
    });
  });
})();
