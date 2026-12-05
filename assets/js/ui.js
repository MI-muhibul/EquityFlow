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
    document.querySelectorAll('[data-theme-option]').forEach(function (opt) {
      var optTheme = opt.getAttribute('data-theme-option');
      var isActive = optTheme === theme;
      opt.classList.toggle('active', isActive);
      opt.setAttribute('aria-checked', isActive ? 'true' : 'false');
      var check = opt.querySelector('.menu-item-check');
      if (check) {
        if (isActive) {
          check.removeAttribute('hidden');
        } else {
          check.setAttribute('hidden', '');
        }
      }
    });
  }

  function setTheme(theme) {
    if (theme !== 'light' && theme !== 'dark') return;
    try {
      localStorage.setItem(STORAGE_KEY, theme);
    } catch (_) {}
    applyTheme(theme);
  }
  window.setTheme = setTheme;

  document.addEventListener('DOMContentLoaded', function () {
    activateFonts();
    applyTheme(getResolvedTheme());

    document.addEventListener('click', function (e) {
      var target = e.target && e.target.closest ? e.target.closest('#theme-toggle, [data-theme-toggle]') : null;
      if (target) {
        setTheme(getResolvedTheme() === 'dark' ? 'light' : 'dark');
        return;
      }

      var themeOpt = e.target && e.target.closest ? e.target.closest('[data-theme-option]') : null;
      if (themeOpt) {
        var choice = themeOpt.getAttribute('data-theme-option');
        if (choice !== 'light' && choice !== 'dark') return;
        e.preventDefault();
        setTheme(choice);
        if (typeof window.fetch === 'function' && themeOpt.href) {
          fetch(themeOpt.href, { credentials: 'same-origin' }).catch(function () {});
        }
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

    // Purchase Form: Mutually Exclusive Product Mode Toggle & Live Autocomplete
    var setProductMode = function (form, mode) {
      if (!form) return;
      var exCb = form.querySelector('[data-product-mode-checkbox="existing"]');
      var newCb = form.querySelector('[data-product-mode-checkbox="new"]');
      var modeInput = form.querySelector('[data-product-mode-input]');
      var exWrap = form.querySelector('[data-product-existing-wrap]');
      var newWrap = form.querySelector('[data-product-new-wrap]');
      var exInput = form.querySelector('[data-ac-input="products"]');
      var exHidden = form.querySelector('[data-ac-hidden="products"]');
      var newInput = form.querySelector('[data-new-product-input]');
      var isNew = mode === 'new';

      if (exCb) exCb.checked = !isNew;
      if (newCb) newCb.checked = isNew;
      if (modeInput) modeInput.value = isNew ? 'new' : 'existing';
      if (exWrap) exWrap.hidden = isNew;
      if (newWrap) newWrap.hidden = !isNew;
      if (exInput) exInput.required = !isNew;
      if (newInput) newInput.required = isNew;
      if (isNew && exHidden) {
        exHidden.value = '';
      }
    };

    document.addEventListener('change', function (e) {
      var cb = e.target && e.target.closest ? e.target.closest('[data-product-mode-checkbox]') : null;
      if (!cb) return;
      var form = cb.closest('form');
      var mode = cb.getAttribute('data-product-mode-checkbox');
      if (!cb.checked) {
        mode = mode === 'new' ? 'existing' : 'new';
      }
      setProductMode(form, mode);
    });

    var acTimers = new WeakMap();
    var closeAllAc = function (exceptRoot) {
      document.querySelectorAll('[data-ac-list]').forEach(function (list) {
        var root = list.closest('[data-ac-root]');
        if (exceptRoot && root === exceptRoot) return;
        list.hidden = true;
        var inp = root ? root.querySelector('[data-ac-input]') : null;
        if (inp) inp.setAttribute('aria-expanded', 'false');
      });
    };

    var selectAcItem = function (root, itemBtn) {
      var type = root.getAttribute('data-ac-root');
      var input = root.querySelector('[data-ac-input]');
      var hidden = root.querySelector('[data-ac-hidden]');
      var list = root.querySelector('[data-ac-list]');
      if (!input || !hidden || !itemBtn) return;

      input.value = itemBtn.getAttribute('data-ac-name') || '';
      hidden.value = itemBtn.getAttribute('data-ac-id') || '';
      if (list) list.hidden = true;
      input.setAttribute('aria-expanded', 'false');

      if (type === 'products') {
        var form = root.closest('form');
        var unitSel = form ? form.querySelector('#pur_iunit') : null;
        var costInp = form ? form.querySelector('#pur_cost') : null;
        var baseUnit = itemBtn.getAttribute('data-ac-unit');
        var costVal = itemBtn.getAttribute('data-ac-cost');
        if (unitSel && baseUnit) unitSel.value = baseUnit;
        if (costInp && costVal && (costInp.value === '0' || costInp.value === '0.00' || costInp.value === '')) {
          costInp.value = costVal;
        }
      } else if (type === 'suppliers' && input.hasAttribute('data-ac-sync-target')) {
        var saveInp = document.querySelector('[data-ac-save-supplier]');
        var saveRoot = saveInp ? saveInp.closest('[data-ac-root="suppliers"]') : null;
        var saveHid = saveRoot ? saveRoot.querySelector('[data-ac-hidden="suppliers"]') : null;
        if (saveInp) saveInp.value = input.value;
        if (saveHid) saveHid.value = hidden.value;
      }
    };

    var runAcSearch = function (root, query) {
      var type = root.getAttribute('data-ac-root');
      var list = root.querySelector('[data-ac-list]');
      var input = root.querySelector('[data-ac-input]');
      if (!list || !input) return;

      var action = type === 'suppliers' ? 'search_suppliers' : 'search_products';
      fetch('index.php?page=purchases&action=' + action + '&q=' + encodeURIComponent(query), {
        credentials: 'same-origin'
      })
        .then(function (r) { return r.ok ? r.json() : { items: [] }; })
        .then(function (data) {
          var items = Array.isArray(data && data.items) ? data.items : [];
          list.innerHTML = '';
          if (items.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'ef-ac-empty';
            empty.textContent = type === 'suppliers'
              ? (query ? 'No matching supplier — will create "' + query + '" on save' : 'No matching supplier found')
              : 'No matching product found';
            list.appendChild(empty);
          } else {
            items.forEach(function (it, idx) {
              var btn = document.createElement('button');
              btn.type = 'button';
              btn.className = 'ef-ac-item' + (idx === 0 ? ' is-active' : '');
              btn.setAttribute('role', 'option');
              btn.setAttribute('data-ac-id', type === 'suppliers' ? String(it.supplier_id) : String(it.prod_id));
              btn.setAttribute('data-ac-name', String(it.name || ''));
              if (type === 'products') {
                btn.setAttribute('data-ac-unit', String(it.base_unit || 'piece'));
                btn.setAttribute('data-ac-cost', String(it.cost_price || '0'));
              }
              var left = document.createElement('span');
              left.textContent = String(it.name || '');
              var right = document.createElement('span');
              right.style.opacity = '0.75';
              right.style.fontSize = '0.8rem';
              right.textContent = type === 'suppliers'
                ? String(it.phone || '')
                : (String(it.base_unit || '') + ' · ' + String(it.stock || '0'));
              btn.appendChild(left);
              btn.appendChild(right);
              list.appendChild(btn);
            });
          }
          list.hidden = false;
          input.setAttribute('aria-expanded', 'true');
        })
        .catch(function () {});
    };

    document.addEventListener('input', function (e) {
      var input = e.target && e.target.closest ? e.target.closest('[data-ac-input]') : null;
      if (!input) return;
      var root = input.closest('[data-ac-root]');
      var hidden = root ? root.querySelector('[data-ac-hidden]') : null;
      if (hidden) hidden.value = '';
      if (input.hasAttribute('data-ac-sync-target')) {
        var saveInp = document.querySelector('[data-ac-save-supplier]');
        var saveRoot = saveInp ? saveInp.closest('[data-ac-root="suppliers"]') : null;
        var saveHid = saveRoot ? saveRoot.querySelector('[data-ac-hidden="suppliers"]') : null;
        if (saveInp) saveInp.value = input.value;
        if (saveHid) saveHid.value = '';
      }
      clearTimeout(acTimers.get(input));
      acTimers.set(input, setTimeout(function () {
        runAcSearch(root, input.value.trim());
      }, 220));
    });

    document.addEventListener('focusin', function (e) {
      var input = e.target && e.target.closest ? e.target.closest('[data-ac-input]') : null;
      if (!input) return;
      var root = input.closest('[data-ac-root]');
      closeAllAc(root);
      runAcSearch(root, input.value.trim());
    });

    document.addEventListener('keydown', function (e) {
      var input = e.target && e.target.closest ? e.target.closest('[data-ac-input]') : null;
      if (!input) return;
      var root = input.closest('[data-ac-root]');
      var list = root ? root.querySelector('[data-ac-list]') : null;
      if (!list || list.hidden) return;
      var opts = Array.prototype.slice.call(list.querySelectorAll('.ef-ac-item'));
      if (!opts.length) return;
      var curIdx = opts.findIndex(function (el) { return el.classList.contains('is-active'); });
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (curIdx >= 0) opts[curIdx].classList.remove('is-active');
        opts[(curIdx + 1) % opts.length].classList.add('is-active');
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (curIdx >= 0) opts[curIdx].classList.remove('is-active');
        opts[(curIdx - 1 + opts.length) % opts.length].classList.add('is-active');
      } else if (e.key === 'Enter' && curIdx >= 0) {
        e.preventDefault();
        selectAcItem(root, opts[curIdx]);
      } else if (e.key === 'Escape') {
        closeAllAc(null);
      }
    });

    document.addEventListener('mousedown', function (e) {
      var item = e.target && e.target.closest ? e.target.closest('.ef-ac-item') : null;
      if (item) {
        e.preventDefault();
        var root = item.closest('[data-ac-root]');
        if (root) selectAcItem(root, item);
        return;
      }
      if (!e.target || !e.target.closest || !e.target.closest('[data-ac-root]')) {
        closeAllAc(null);
      }
    });

    // Auto-dismiss login success alert after 2s with smooth fade/collapse
    document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (alertEl) {
      var delay = parseInt(alertEl.getAttribute('data-auto-dismiss'), 10) || 2000;
      setTimeout(function () {
        alertEl.style.transition = 'opacity 250ms ease, max-height 250ms ease, margin 250ms ease, padding 250ms ease';
        alertEl.style.overflow = 'hidden';
        alertEl.style.maxHeight = alertEl.offsetHeight + 'px';
        requestAnimationFrame(function () {
          alertEl.style.opacity = '0';
          alertEl.style.maxHeight = '0';
          alertEl.style.marginTop = '0';
          alertEl.style.marginBottom = '0';
          alertEl.style.paddingTop = '0';
          alertEl.style.paddingBottom = '0';
        });
        setTimeout(function () {
          var container = alertEl.closest('.flash-container');
          alertEl.remove();
          if (container && !container.querySelector('.alert')) {
            container.remove();
          }
        }, 260);
      }, delay);
    });

    // Auto-submit forms when [data-auto-submit="1"] selects change
    document.addEventListener('change', function (e) {
      var sel = e.target && e.target.closest ? e.target.closest('[data-auto-submit="1"]') : null;
      if (sel && sel.form) {
        sel.form.submit();
      }
    });

    // Auto-open report modal when ?open_report=1 fallback is present
    var autoOpenDialog = document.querySelector('dialog.ef-dialog[data-auto-open="1"]');
    if (autoOpenDialog && typeof autoOpenDialog.showModal === 'function' && !autoOpenDialog.open) {
      autoOpenDialog.showModal();
    }

    // Smooth AJAX filtering inside the Business Profit & Performance Report modal
    document.addEventListener('submit', function (e) {
      var filterForm = e.target && e.target.closest ? e.target.closest('[data-report-modal-filter]') : null;
      if (!filterForm) return;

      var container = document.getElementById('daily-profit-report-content');
      if (!container || typeof window.fetch !== 'function') return;

      e.preventDefault();
      var formData = new FormData(filterForm);
      var params = new URLSearchParams();
      params.set('page', 'reports');
      params.set('action', 'profit_modal');
      if (formData.get('period')) params.set('period', String(formData.get('period')));
      if (formData.get('date')) params.set('date', String(formData.get('date')));
      if (formData.get('year')) params.set('year', String(formData.get('year')));
      if (formData.get('month')) params.set('month', String(formData.get('month')));

      var applyBtn = filterForm.querySelector('[data-report-apply-btn]');
      if (applyBtn) applyBtn.disabled = true;
      container.setAttribute('aria-busy', 'true');

      fetch('index.php?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      })
        .then(function (res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
        })
        .then(function (html) {
          container.innerHTML = html;
        })
        .catch(function () {
          // Graceful fallback to full GET navigation with open_report=1
          filterForm.removeAttribute('data-report-modal-filter');
          filterForm.submit();
        })
        .finally(function () {
          container.removeAttribute('aria-busy');
        });
    });
  });
})();
