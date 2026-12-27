/* Minimal progressive enhancements; oat.ink components handle menus and uploads. */
(function () {
  'use strict';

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
  var PER_PAGE_SCROLL_KEY = 'cwf:per-page-scroll';
  function captureScrollPosition() {
    var main = document.querySelector('main.site-main, main.admin-main');
    return {
      scrollX: window.scrollX,
      scrollY: window.scrollY,
      mainScrollTop: main ? main.scrollTop : 0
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
    if (state.scrollX === pos.scrollX && state.scrollY === pos.scrollY && state.mainScrollTop === pos.mainScrollTop) {
      return;
    }
    state.scrollX = pos.scrollX;
    state.scrollY = pos.scrollY;
    state.mainScrollTop = pos.mainScrollTop;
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

  // Restore scroll position saved before a full-page per_page navigation.
  function takePerPageScroll() {
    try {
      var raw = window.sessionStorage.getItem(PER_PAGE_SCROLL_KEY);
      if (!raw) {
        return null;
      }
      window.sessionStorage.removeItem(PER_PAGE_SCROLL_KEY);
      var saved = JSON.parse(raw);
      var current = window.location.pathname + window.location.search + window.location.hash;
      return saved && saved.url === current ? saved : null;
    } catch (e) {
      return null;
    }
  }
  var perPageScroll = takePerPageScroll();
  if (perPageScroll) {
    restoreScrollPosition(perPageScroll);
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(function () {
        restoreScrollPosition(perPageScroll);
      });
    }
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
      if (code) {
        window.location.href = localeSwitchUrl(code);
      } else if (select.value) {
        window.location.href = select.value;
      }
    });
  });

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
        try {
          var pos = captureScrollPosition();
          pos.url = next;
          window.sessionStorage.setItem(PER_PAGE_SCROLL_KEY, JSON.stringify(pos));
        } catch (e) {}
        window.location.href = next;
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

})();
