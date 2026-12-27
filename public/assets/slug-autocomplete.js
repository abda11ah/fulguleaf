/* Slug auto-suggestion for new article/page/category forms (loaded only there). */
(function () {
  'use strict';

  // Suggest a unique slug via AJAX when the title loses focus.
  // A manually edited slug is preserved.
  document.querySelectorAll('form[data-slug-autocomplete]').forEach(function (form) {
    var title = form.querySelector('#title') || form.querySelector('#name');
    var slug = form.querySelector('#slug');
    if (!title || !slug) {
      return;
    }
    var pending = null;
    slug.addEventListener('input', function () {
      if (slug.value !== (slug.dataset.autoSlug || '')) {
        slug.dataset.manual = 'true';
      }
    });
    title.addEventListener('blur', function () {
      var value = title.value.trim();
      if (!value) {
        return;
      }
      var manuallyEdited = slug.dataset.manual === 'true'
        && slug.value !== ''
        && slug.value !== (slug.dataset.autoSlug || '');
      if (manuallyEdited) {
        return;
      }
      if (pending && pending.abort) {
        pending.abort();
      }
      pending = typeof AbortController !== 'undefined' ? new AbortController() : null;
      var endpoint = form.getAttribute('data-slug-autocomplete') || '';
      var url = new URL(endpoint, window.location.origin);
      url.searchParams.set('title', value);
      fetch(url.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        signal: pending ? pending.signal : undefined
      })
        .then(function (response) {
          return response.ok ? response.json() : null;
        })
        .then(function (data) {
          if (!data || typeof data.slug !== 'string' || data.slug === '') {
            return;
          }
          slug.value = data.slug;
          slug.dataset.autoSlug = data.slug;
          delete slug.dataset.manual;
          slug.dispatchEvent(new Event('input', { bubbles: true }));
          slug.dispatchEvent(new Event('change', { bubbles: true }));
        })
        .catch(function () {});
    });
  });
})();
