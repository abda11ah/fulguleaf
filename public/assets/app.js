/* Minimal progressive enhancements; oat.ink components handle menus and uploads. */
(function () {
  'use strict';

  // Login lockout countdown: tick the remaining seconds down every second,
  // then hide the whole alert when the lock has expired.
  // Kept at the top so an error later in this file cannot stop it.
  var loginCountdown = document.querySelector('[data-login-countdown]');
  if (loginCountdown) {
    var loginCountdownAlert = loginCountdown.closest('[role="alert"]');
    var secondsLeft = parseInt(loginCountdown.getAttribute('data-login-countdown'), 10) || 0;
    var hideCountdownAlert = function () {
      if (loginCountdownAlert) {
        loginCountdownAlert.hidden = true;
      }
    };
    loginCountdown.textContent = String(secondsLeft);
    if (secondsLeft <= 0) {
      hideCountdownAlert();
    } else {
      var countdownTimer = setInterval(function () {
        secondsLeft--;
        if (secondsLeft <= 0) {
          secondsLeft = 0;
          loginCountdown.textContent = '0';
          clearInterval(countdownTimer);
          hideCountdownAlert();
          return;
        }
        loginCountdown.textContent = String(secondsLeft);
      }, 1000);
    }
  }

  // Language selector dropdowns (dynamic locales) navigate on change and keep
  // the current path + query parameters, including after MuJS SPA navigation
  // (header/footer live outside #app and must be refreshed in place).
  function localeSwitchUrl(code, baseHref) {
    var url = new URL(baseHref || window.location.href, window.location.origin);
    url.searchParams.set('lang', code);
    return url.pathname + url.search;
  }

  function refreshLanguageSelectors(baseHref) {
    document.querySelectorAll('[data-language-switch]').forEach(function (select) {
      var selected = select.querySelector('option[selected]');
      var selectedCode = selected ? selected.getAttribute('data-locale') : null;
      if (!selectedCode) {
        selectedCode = document.documentElement.getAttribute('lang') || '';
      }
      select.querySelectorAll('option').forEach(function (option) {
        var code = option.getAttribute('data-locale');
        if (!code) {
          try {
            code = new URL(option.value, window.location.origin).searchParams.get('lang');
          } catch (e) {
            code = '';
          }
          if (code) {
            option.setAttribute('data-locale', code);
          }
        }
        if (code) {
          option.value = localeSwitchUrl(code, baseHref);
          option.selected = code === selectedCode;
        }
      });
    });
  }

  refreshLanguageSelectors();

  // MuJS restores window scroll on back/forward through history.state. Our
  // mobile layout scrolls <main> instead of window, so keep the current scroll
  // position saved in the history entry (window + main) and restore it only for
  // popstate renders; regular page changes start at the top.
  var restoringHistory = false;
  var scrollSaveScheduled = false;
  function tableScrollContainer() {
    var table = document.querySelector('[data-admin-table]');
    return table ? table.closest('.table') : null;
  }
  function captureScrollPosition() {
    var main = document.querySelector('main.site-main, main.admin-main');
    var tableWrap = tableScrollContainer();
    return {
      scrollX: window.scrollX,
      scrollY: window.scrollY,
      mainScrollTop: main ? main.scrollTop : 0,
      tableScrollLeft: tableWrap ? tableWrap.scrollLeft : 0
    };
  }
  function restoreScrollPosition(pos) {
    if (!pos || typeof pos !== 'object') {
      return;
    }
    var x = typeof pos.scrollX === 'number' ? pos.scrollX : 0;
    var y = typeof pos.scrollY === 'number' ? pos.scrollY : 0;
    window.scrollTo(x, y);
    var main = document.querySelector('main.site-main, main.admin-main');
    if (main) {
      main.scrollTop = typeof pos.mainScrollTop === 'number' ? pos.mainScrollTop : 0;
    }
    var tableWrap = tableScrollContainer();
    if (tableWrap) {
      tableWrap.scrollLeft = typeof pos.tableScrollLeft === 'number' ? pos.tableScrollLeft : 0;
    }
    var app = document.getElementById('app');
    if (app) {
      app.scrollTop = 0;
    }
  }
  function saveScrollPosition() {
    scrollSaveScheduled = false;
    var state = window.history.state;
    if (!state || !state.mu) {
      return;
    }
    var pos = captureScrollPosition();
    if (state.scrollX === pos.scrollX && state.scrollY === pos.scrollY && state.mainScrollTop === pos.mainScrollTop && state.tableScrollLeft === pos.tableScrollLeft) {
      return;
    }
    state.scrollX = pos.scrollX;
    state.scrollY = pos.scrollY;
    state.mainScrollTop = pos.mainScrollTop;
    state.tableScrollLeft = pos.tableScrollLeft;
    window.history.replaceState(state, '');
  }
  function scheduleScrollSave() {
    if (scrollSaveScheduled) {
      return;
    }
    scrollSaveScheduled = true;
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(saveScrollPosition);
    } else {
      saveScrollPosition();
    }
  }
  document.addEventListener('scroll', scheduleScrollSave, { capture: true, passive: true });

  // Full-page navigations that keep their scroll position (per_page, language):
  // store the position in the target history entry, reload, then restore once.
  function navigateWithScrollRestore(target) {
    try {
      var url = new URL(target, window.location.origin);
      var state = Object.assign({}, window.history.state || {}, captureScrollPosition(), { cwfScrollRestore: true });
      window.history.replaceState(state, '', url.pathname + url.search + url.hash);
      window.location.reload();
    } catch (e) {
      window.location.href = target;
    }
  }
  var restoredScroll = window.history.state;
  if (restoredScroll && restoredScroll.cwfScrollRestore === true) {
    restoreScrollPosition(restoredScroll);
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () {
        restoreScrollPosition(restoredScroll);
      });
    }
    var cleaned = Object.assign({}, restoredScroll);
    delete cleaned.cwfScrollRestore;
    delete cleaned.scrollX;
    delete cleaned.scrollY;
    delete cleaned.mainScrollTop;
    delete cleaned.tableScrollLeft;
    window.history.replaceState(cleaned, '');
  }

  document.addEventListener('mu:before-render', function (event) {
    restoringHistory = !!(event && event.detail && event.detail.config && event.detail.config._popstate);
  });
  document.addEventListener('mu:after-render', function (event) {
    var finalUrl = event && event.detail && event.detail.finalUrl ? event.detail.finalUrl : null;
    refreshLanguageSelectors(finalUrl);
    if (restoringHistory) {
      restoreScrollPosition(window.history.state || {});
      restoringHistory = false;
      return;
    }
    restoreScrollPosition({ scrollX: 0, scrollY: 0, mainScrollTop: 0 });
  });
  window.addEventListener('popstate', function () {
    refreshLanguageSelectors();
  });
  document.querySelectorAll('[data-language-switch]').forEach(function (select) {
    select.addEventListener('change', function () {
      var option = select.options[select.selectedIndex];
      var code = option ? option.getAttribute('data-locale') : null;
      if (!code && option) {
        try {
          code = new URL(option.value, window.location.origin).searchParams.get('lang');
        } catch (e) {
          code = null;
        }
      }
      var target = code ? localeSwitchUrl(code) : select.value;
      if (target) {
        navigateWithScrollRestore(target);
      }
    });
  });

  // CAPTCHA widgets (provider-agnostic): challenges expire after the delay
  // advertised by the widget (data-captcha-refresh-delay, default 5000ms), so
  // auto-refresh on expiry; reload buttons work via delegation (widgets may
  // be replaced by AJAX fragments).
  function captchaDelay(field) {
    var d = parseInt(field.getAttribute('data-captcha-refresh-delay') || '0', 10);
    return d > 0 ? d : 5000;
  }
  function refreshCaptchaField(field) {
    var img = field.querySelector('[data-captcha-image]');
    var btn = field.querySelector('[data-captcha-reload]');
    if (!img) return;
    var refreshUrl = btn ? btn.getAttribute('data-captcha-refresh-url') || '' : '';
    function done() { field.dataset.captchaNext = String(Date.now() + captchaDelay(field)); }
    if (refreshUrl) {
      fetch(refreshUrl, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.text(); })
        .then(function (html) {
          var tpl = document.createElement('template');
          tpl.innerHTML = String(html).trim();
          var fresh = tpl.content.querySelector('[data-captcha-image]');
          if (fresh && fresh.getAttribute('src')) img.setAttribute('src', fresh.getAttribute('src'));
          var freshDelay = tpl.content.querySelector('[data-captcha-refresh-delay]');
          if (freshDelay) field.setAttribute('data-captcha-refresh-delay', freshDelay.getAttribute('data-captcha-refresh-delay') || '');
          done();
        })
        .catch(done);
      return;
    }
    var base = (img.getAttribute('src') || '').split('?')[0];
    img.setAttribute('src', base + '?_=' + Date.now());
    done();
  }
  document.addEventListener('click', function (event) {
    var btn = event.target && event.target.closest ? event.target.closest('[data-captcha-reload]') : null;
    if (!btn) return;
    var field = btn.closest('[data-field]');
    if (field) {
      refreshCaptchaField(field);
      var input = field.querySelector('input[name="captcha-response"]');
      if (input) input.focus();
    }
  });
  document.querySelectorAll('[data-captcha-image]').forEach(function (img) {
    var field = img.closest('[data-field]');
    if (field && !field.dataset.captchaNext) field.dataset.captchaNext = String(Date.now() + captchaDelay(field));
  });
  setInterval(function () {
    document.querySelectorAll('[data-captcha-image]').forEach(function (img) {
      var field = img.closest('[data-field]');
      if (!field) return;
      var next = parseInt(field.dataset.captchaNext || '0', 10);
      if (!next) { field.dataset.captchaNext = String(Date.now() + captchaDelay(field)); return; }
      if (Date.now() >= next) refreshCaptchaField(field);
    });
  }, 1000);

  // CAPTCHA provider fields: load the selected provider's options dynamically.
  var captchaProvider = document.getElementById('captcha_provider');
  var captchaFieldsBox = document.getElementById('captcha-fields');
  if (captchaProvider && captchaFieldsBox) {
    var loginCaptchaToggle = document.getElementById('login_captcha_enabled');
    function syncLoginCaptchaToggle() {
      if (!loginCaptchaToggle) return;
      var none = captchaProvider.value === '';
      loginCaptchaToggle.disabled = none;
      if (none) loginCaptchaToggle.checked = false;
    }
    syncLoginCaptchaToggle();
    captchaProvider.addEventListener('change', function () {
      syncLoginCaptchaToggle();
      var url = captchaFieldsBox.dataset.captchaFieldsUrl || '';
      if (!url) return;
      fetch(url + '&provider=' + encodeURIComponent(captchaProvider.value), { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.text(); })
        .then(function (html) { captchaFieldsBox.innerHTML = html; })
        .catch(function () {});
    });
  }

  // Database settings: mirror the installer — SQLite path only for SQLite,
  // server fields for MariaDB/PostgreSQL, port defaults to 3306/5432 on change.
  var dbDriver = document.getElementById('db_driver');
  if (dbDriver) {
    var dbPort = document.getElementById('db_port');
    function syncDbDriver(updatePort) {
      var v = dbDriver.value;
      document.querySelectorAll('[data-db-for]').forEach(function (el) {
        el.hidden = el.dataset.dbFor === 'sqlite' ? v !== 'sqlite' : v === 'sqlite';
      });
      if (updatePort && dbPort && !dbPort.dataset.touched) {
        dbPort.value = v === 'pgsql' ? '5432' : '3306';
      }
    }
    dbDriver.addEventListener('change', function () { syncDbDriver(true); });
    if (dbPort) {
      dbPort.addEventListener('input', function () { this.dataset.touched = '1'; });
    }
    syncDbDriver(false);
  }
  var dbTestBtn = document.getElementById('db_test');
  if (dbTestBtn) {
    var dbTestResult = document.getElementById('db_test_result');
    var testOkSvg = '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#15803d" stroke-width="3" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5"/></svg>';
    var testBadSvg = '<svg width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="3" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    dbTestBtn.addEventListener('click', function () {
      var meta = document.querySelector('meta[name="csrf-token"]');
      var body = new FormData();
      ['db_driver', 'db_sqlite_path', 'db_host', 'db_port', 'db_database', 'db_user', 'db_password'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) body.append(id, el.value);
      });
      dbTestResult.innerHTML = '';
      dbTestResult.textContent = '…';
      fetch(dbTestBtn.dataset.testDbUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': meta ? meta.content : '' },
        body: body
      }).then(function (r) { return r.json(); }).then(function (data) {
        dbTestResult.innerHTML = data.ok ? testOkSvg : testBadSvg;
        dbTestResult.appendChild(document.createTextNode(' ' + (data.message || '')));
        dbTestResult.style.color = data.ok ? '#15803d' : '#dc2626';
      }).catch(function () {
        dbTestResult.innerHTML = testBadSvg + ' ' + (dbTestBtn.dataset.failText || 'Connection failed');
        dbTestResult.style.color = '#dc2626';
      });
    });
  }

  // Theme swatches: instant preview only, persisted when the settings form is saved.
  document.querySelectorAll('input[type="radio"][name="theme"]').forEach(function (input) {
    input.addEventListener('change', function () {
      if (input.checked) {
        document.documentElement.setAttribute('data-theme', input.value);
      }
    });
  });

  // Submenus are pure HTML <details>; close siblings/outside clicks minimally.
  // oat.ink owns the hamburger toggle (data-sidebar-toggle / data-sidebar-open);
  // close the drawer on navigation so SPA renders don't leave it open.
  function closeMobileSidebar() {
    document.querySelectorAll('[data-sidebar-layout][data-sidebar-open]').forEach(function (layout) {
      layout.removeAttribute('data-sidebar-open');
    });
  }
  document.addEventListener('click', function (event) {
    var group = event.target && event.target.closest ? event.target.closest('.submenu-group') : null;
    document.querySelectorAll('header[data-topnav] nav details[open], aside[data-sidebar] nav details[open]').forEach(function (details) {
      var container = details.closest('.submenu-group') || details.closest('.nav-tab-combo') || details;
      var inGroup = group && (container === group || container.contains(event.target));
      if (!details.contains(event.target) && !inGroup) {
        details.removeAttribute('open');
      }
    });
    if (event.target && event.target.closest && event.target.closest('aside[data-sidebar] a[href]')) {
      closeMobileSidebar();
    }
  });
  document.addEventListener('mu:after-render', closeMobileSidebar);

  // MuJS must not intercept admin pages, file downloads or XML/asset routes
  // (those are full-document/native navigations, not #app fragments). This also
  // covers links inserted through editable header/footer HTML.
  function isNativeOnlyUrl(href) {
    return /^\/admin(?:[/?#]|$)/.test(href)
      || /^\/downloads\/\d+\/file(?:[?#]|$)/.test(href)
      || /^\/(?:sitemap\.xml|site\/logo|assets\/)(?:[?#]|$)/.test(href);
  }
  document.addEventListener('click', function (event) {
    var anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
    if (!anchor) {
      return;
    }
    var href = anchor.getAttribute('href') || '';
    if (anchor.matches('[data-table-sort-button]')
        && href !== ''
        && event.button === 0
        && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      event.preventDefault();
      event.stopImmediatePropagation();
      navigateWithScrollRestore(href);
      return;
    }
    if (isNativeOnlyUrl(href)) {
      event.stopImmediatePropagation();
    }
  }, true);
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var action = form && form.getAttribute ? (form.getAttribute('action') || '') : '';
    if (/^\/admin(?:[/?#]|$)/.test(action)) {
      event.stopImmediatePropagation();
    }
  }, true);

  // Items-per-page selector: store the chosen value only in the GET URL
  // (per_page), preserving current query parameters and resetting pagination.
  document.querySelectorAll('[data-per-page-select]').forEach(function (input) {
    function applyPerPage() {
      var raw = String(input.value || '').trim();
      if (!/^\d+$/.test(raw) || parseInt(raw, 10) < 1) {
        input.value = input.defaultValue || '10';
        return;
      }
      var n = Math.min(parseInt(raw, 10), 1000);
      var url = new URL(window.location.href);
      url.searchParams.set('per_page', String(n));
      url.searchParams.delete('page');
      var next = url.pathname + url.search + url.hash;
      var current = window.location.pathname + window.location.search + window.location.hash;
      if (next !== current) {
        navigateWithScrollRestore(next);
      }
    }
    input.addEventListener('change', applyPerPage);
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        applyPerPage();
      }
    });
  });

  // Category tree element-limit selector: same GET-only pattern with the
  // `limit` parameter. Delegated so it also works after MuJS partial renders.
  document.addEventListener('change', function (event) {
    var input = event.target && event.target.closest ? event.target.closest('[data-tree-limit-select]') : null;
    if (!input) {
      return;
    }
    var raw = String(input.value || '').trim();
    if (!/^\d+$/.test(raw) || parseInt(raw, 10) < 1) {
      input.value = input.defaultValue || '20';
      return;
    }
    var n = Math.min(parseInt(raw, 10), 1000);
    var url = new URL(window.location.href);
    url.searchParams.set('limit', String(n));
    var next = url.pathname + url.search + url.hash;
    var current = window.location.pathname + window.location.search + window.location.hash;
    if (next !== current) {
      navigateWithScrollRestore(next);
    }
  });
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && event.target && event.target.closest
        && event.target.closest('[data-tree-limit-select]')) {
      event.preventDefault();
      event.target.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });

})();
