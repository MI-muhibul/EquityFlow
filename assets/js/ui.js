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
    var firstInvalidQueued = false;
    document.addEventListener('invalid', function (e) {
      var el = e.target;
      announced.add(el);
      syncAria(el, false);
      if (el && el.form && el.form.hasAttribute('data-custom-validation')) {
        e.preventDefault();
        if (!firstInvalidQueued) {
          firstInvalidQueued = true;
          setTimeout(function () { firstInvalidQueued = false; }, 0);
          if (typeof el.focus === 'function') el.focus();
        }
      }
    }, true);
    document.addEventListener('reset', function (e) {
      setTimeout(function () {
        if (e.target && e.target.elements) {
          Array.prototype.forEach.call(e.target.elements, function (el) { syncAria(el, false); });
        }
      });
    }, true);

    // Lightweight <link rel="prefetch"> fallback for browsers without Speculation Rules
    var supportsSpeculation = typeof HTMLScriptElement !== 'undefined'
      && typeof HTMLScriptElement.supports === 'function'
      && HTMLScriptElement.supports('speculationrules');

    if (!supportsSpeculation) {
      var linkPrefetched = new Set();
      document.addEventListener('pointerenter', function (e) {
        var a = e.target && e.target.closest ? e.target.closest('nav.app-nav a[href*="?page="]') : null;
        if (!a || a.hasAttribute('download')) return;
        try {
          var url = new URL(a.href, window.location.href);
          if (url.origin !== window.location.origin) return;
          if (/logout|delete|export|google-login|google-callback|action=|lang=|theme=/i.test(url.search || '')) return;
          if (url.href === window.location.href || linkPrefetched.has(url.href)) return;
          linkPrefetched.add(url.href);
          var link = document.createElement('link');
          link.rel = 'prefetch';
          link.href = url.href;
          document.head.append(link);
        } catch (_) {}
      }, true);
    }

    // Purchase Form: Strictly Exclusive Product Type Radio Toggle & Live Autocomplete
    var setProductMode = function (form, mode) {
      if (!form) return;
      var exRadio = form.querySelector('[data-product-mode-radio="existing"]');
      var newRadio = form.querySelector('[data-product-mode-radio="new"]');
      var exWrap = form.querySelector('[data-product-existing-wrap]');
      var newWrap = form.querySelector('[data-product-new-wrap]');
      var exInput = form.querySelector('[data-ac-input="products"]');
      var exHidden = form.querySelector('[data-ac-hidden="products"]');
      var newInput = form.querySelector('[data-new-product-input]');
      var isNew = mode === 'new';

      if (exRadio) exRadio.checked = !isNew;
      if (newRadio) newRadio.checked = isNew;
      if (exWrap) exWrap.hidden = isNew;
      if (newWrap) newWrap.hidden = !isNew;
      if (exInput) exInput.required = !isNew;
      if (newInput) newInput.required = isNew;
      if (isNew) {
        if (exHidden) exHidden.value = '';
        if (exInput) exInput.value = '';
      } else if (newInput) {
        newInput.value = '';
      }
    };

    document.addEventListener('change', function (e) {
      var radio = e.target && e.target.closest ? e.target.closest('[data-product-mode-radio]') : null;
      if (!radio) return;
      setProductMode(radio.closest('form'), radio.getAttribute('data-product-mode-radio'));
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
          if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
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

    function initPasswordToggles(root) {
      var inputs = (root || document).querySelectorAll('input[type="password"]');
      if (!inputs.length) return;
      var isBn = document.documentElement.lang === 'bn';
      var showLabel = isBn ? 'পাসওয়ার্ড দেখুন' : 'Show password';
      var hideLabel = isBn ? 'পাসওয়ার্ড লুকান' : 'Hide password';

      inputs.forEach(function (input) {
        if (input.closest('.ef-password-wrap') || input.dataset.noPasswordToggle === '1') return;

        var wrap = document.createElement('div');
        wrap.className = 'ef-password-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ef-password-toggle';
        btn.setAttribute('aria-pressed', 'false');
        btn.setAttribute('aria-label', showLabel);
        btn.setAttribute('title', showLabel);
        if (input.id) {
          btn.setAttribute('aria-controls', input.id);
        }
        btn.innerHTML =
          '<svg class="ef-eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>' +
            '<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>' +
            '<path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>' +
            '<line x1="1" y1="1" x2="23" y2="23"/>' +
          '</svg>' +
          '<svg class="ef-eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
            '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>' +
            '<circle cx="12" cy="12" r="3"/>' +
          '</svg>';

        btn.addEventListener('click', function () {
          var visible = input.type === 'password';
          input.type = visible ? 'text' : 'password';
          btn.classList.toggle('is-visible', visible);
          btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
          var nextLabel = visible ? hideLabel : showLabel;
          btn.setAttribute('aria-label', nextLabel);
          btn.setAttribute('title', nextLabel);
        });

        wrap.appendChild(btn);
      });
    }

    initPasswordToggles(document);

    // Quick Sale: show & live-filter suggested products on search focus/click/input without clicking Search
    (function initQuickSaleSearch() {
      var root = document.querySelector('[data-qs-search-root]');
      if (!root || typeof window.fetch !== 'function') return;

      var input = root.querySelector('[data-qs-search-input]');
      var categorySelect = root.querySelector('[data-qs-category-select]');
      var listWrap = root.querySelector('[data-qs-product-list]');
      if (!input || !listWrap) return;

      var csrf = root.getAttribute('data-qs-csrf') || '';
      var noProductsText = root.getAttribute('data-qs-no-products') || 'No products found';
      var selectCategoryHint = root.getAttribute('data-qs-select-category-hint') || 'Select a category or click search to view products.';
      var stockLabel = root.getAttribute('data-qs-stock-label') || 'Stock';
      var outOfStockLabel = root.getAttribute('data-qs-out-of-stock') || 'Out of stock';
      var favoritesLabel = root.getAttribute('data-qs-favorites-label') || 'Favorites';
      var qtyLabel = root.getAttribute('data-qs-qty-label') || 'Qty';
      var addLabel = root.getAttribute('data-qs-add-label') || '+ Add';

      var timer = null;
      var reqSeq = 0;
      var activeController = null;
      var lastLoadedKey = null;

      function renderMessage(text) {
        listWrap.innerHTML = '';
        var p = document.createElement('p');
        p.className = 'text-muted text-center';
        p.style.padding = '1.5rem 0';
        p.textContent = text;
        listWrap.appendChild(p);
      }

      function createHidden(name, value) {
        var hid = document.createElement('input');
        hid.type = 'hidden';
        hid.name = name;
        hid.value = value;
        return hid;
      }

      function createActionForm(actionUrl, fields) {
        var form = document.createElement('form');
        form.method = 'post';
        form.action = actionUrl;
        form.appendChild(createHidden('csrf_token', csrf));
        Object.keys(fields).forEach(function (k) {
          form.appendChild(createHidden(k, fields[k]));
        });
        return form;
      }

      function renderProducts(items, query, category) {
        if (!items || items.length === 0) {
          renderMessage(noProductsText);
          return;
        }
        listWrap.innerHTML = '';

        var container = document.createElement('div');
        container.style.display = 'flex';
        container.style.flexDirection = 'column';
        container.style.gap = '0.65rem';
        container.style.maxHeight = '540px';
        container.style.overflowY = 'auto';

        var actionUrl = 'index.php?page=quick-sale'
          + (query !== '' ? '&q=' + encodeURIComponent(query) : '')
          + (category !== '' ? '&category=' + encodeURIComponent(category) : '');

        items.forEach(function (prod) {
          var stockVal = Number(prod.stock || 0);
          var inStock = stockVal > 0;

          var card = document.createElement('div');
          card.style.border = '1px solid rgba(255,255,255,0.18)';
          card.style.borderRadius = '10px';
          card.style.padding = '0.7rem 0.85rem';
          card.style.background = 'rgba(255,255,255,0.04)';

          var row = document.createElement('div');
          row.className = 'd-flex justify-between align-center flex-wrap gap-1';

          var info = document.createElement('div');
          info.style.minWidth = '140px';
          info.style.flex = '1';

          var nameEl = document.createElement('div');
          nameEl.style.fontWeight = '600';
          nameEl.style.fontSize = '0.98rem';
          nameEl.textContent = String(prod.name || '');

          var meta = document.createElement('div');
          meta.className = 'text-muted';
          meta.style.fontSize = '0.8rem';
          meta.appendChild(document.createTextNode(
            String(prod.price_formatted || '') + ' / ' + String(prod.unit_label || '') + ' \u00b7 '
          ));

          var stockSpan = document.createElement('span');
          if (inStock) {
            stockSpan.className = 'text-success';
            stockSpan.textContent = stockLabel + ': ' + String(prod.stock_formatted || '');
          } else {
            stockSpan.className = 'text-danger';
            stockSpan.textContent = outOfStockLabel;
          }
          meta.appendChild(stockSpan);

          if (prod.sku) {
            meta.appendChild(document.createTextNode(' \u00b7 SKU: ' + String(prod.sku)));
          }

          info.appendChild(nameEl);
          info.appendChild(meta);
          row.appendChild(info);

          if (inStock) {
            var actions = document.createElement('div');
            actions.className = 'd-flex align-center gap-1 flex-wrap';

            var favForm = createActionForm(actionUrl, {
              cart_action: 'toggle_favorite',
              prod_id: String(prod.prod_id),
              q: query,
              category: category
            });
            var favBtn = document.createElement('button');
            favBtn.type = 'submit';
            favBtn.className = 'btn btn-ghost btn-sm';
            favBtn.title = favoritesLabel;
            favBtn.style.minHeight = '42px';
            favBtn.textContent = prod.is_favorite ? '\u2605' : '\u2606';
            favForm.appendChild(favBtn);
            actions.appendChild(favForm);

            [0.5, 1, 2, 5].forEach(function (quickQty) {
              if (stockVal >= quickQty) {
                var qForm = createActionForm(actionUrl, {
                  cart_action: 'add_item',
                  prod_id: String(prod.prod_id),
                  qty: String(quickQty),
                  q: query,
                  category: category
                });
                var qBtn = document.createElement('button');
                qBtn.type = 'submit';
                qBtn.className = 'btn btn-secondary btn-sm';
                qBtn.style.minHeight = '42px';
                qBtn.textContent = '+' + String(quickQty);
                qForm.appendChild(qBtn);
                actions.appendChild(qForm);
              }
            });

            var customForm = createActionForm(actionUrl, {
              cart_action: 'add_item',
              prod_id: String(prod.prod_id),
              q: query,
              category: category
            });
            customForm.className = 'd-flex align-center gap-1';

            var qtyInput = document.createElement('input');
            qtyInput.type = 'number';
            qtyInput.name = 'qty';
            qtyInput.value = '1';
            qtyInput.min = '0.01';
            qtyInput.max = stockVal.toFixed(2);
            qtyInput.step = 'any';
            qtyInput.required = true;
            qtyInput.className = 'form-control';
            qtyInput.style.width = '70px';
            qtyInput.style.minHeight = '42px';
            qtyInput.style.textAlign = 'center';
            qtyInput.setAttribute('aria-label', qtyLabel);

            var addBtn = document.createElement('button');
            addBtn.type = 'submit';
            addBtn.className = 'btn btn-primary';
            addBtn.style.minHeight = '42px';
            addBtn.style.minWidth = '70px';
            addBtn.textContent = addLabel;

            customForm.appendChild(qtyInput);
            customForm.appendChild(addBtn);
            actions.appendChild(customForm);

            row.appendChild(actions);
          } else {
            var oos = document.createElement('span');
            oos.className = 'badge badge-danger';
            oos.textContent = outOfStockLabel;
            row.appendChild(oos);
          }

          card.appendChild(row);
          container.appendChild(card);
        });

        listWrap.appendChild(container);
      }

      function fetchSuggestions(force, allowEmptyAll) {
        var query = input.value.trim();
        var category = categorySelect ? categorySelect.value.trim() : '';
        if (query === '' && category === '' && !allowEmptyAll) {
          lastLoadedKey = null;
          if (activeController && typeof activeController.abort === 'function') {
            activeController.abort();
          }
          renderMessage(selectCategoryHint);
          return;
        }
        var key = query + '|' + category;
        if (!force && key === lastLoadedKey) return;
        lastLoadedKey = key;
        var mySeq = ++reqSeq;
        if (activeController && typeof activeController.abort === 'function') {
          activeController.abort();
        }
        activeController = typeof AbortController !== 'undefined' ? new AbortController() : null;

        var url = 'index.php?page=quick-sale&action=search_products&q=' + encodeURIComponent(query)
          + (category !== '' ? '&category=' + encodeURIComponent(category) : '');

        fetch(url, {
          credentials: 'same-origin',
          signal: activeController ? activeController.signal : undefined
        })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (data) {
            if (mySeq !== reqSeq || !data || !Array.isArray(data.items)) return;
            renderProducts(data.items, query, category);
          })
          .catch(function () {});
      }

      if (categorySelect) {
        categorySelect.addEventListener('change', function () {
          clearTimeout(timer);
          fetchSuggestions(true, false);
        });
      }
      input.addEventListener('click', function () {
        fetchSuggestions(true, true);
      });
      input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          fetchSuggestions(true, false);
        }, 180);
      });
      input.addEventListener('search', function () {
        clearTimeout(timer);
        fetchSuggestions(true, false);
      });
    })();
  });
})();
