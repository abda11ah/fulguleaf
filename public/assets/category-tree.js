// Category tree drag & drop (admin). Categories, articles and pages can be
// dragged onto a category (inside) or before/after a category (sibling move
// for categories, reassign for articles/pages). The server derives sibling
// order (name order) — this script only sends the resolved new parent.
// Collapse state is kept in memory only and is never persisted to any
// Web Storage. Self-guards: handlers no-op outside the tree.
(() => {
  'use strict';
  if (window.__catTreeBound) {
    return;
  }
  window.__catTreeBound = true;

  var dragged = null;
  var targetLi = null;
  var dropMode = null; // 'before' | 'inside' | 'after'
  var inFlight = false;
  var collapsed = new Set();

  function treeRoot() {
    return document.querySelector('#cat-tree');
  }
  function baseUrl() {
    var meta = document.querySelector('meta[name="base-url"]');
    return meta ? meta.content.replace(/\/$/, '') : '';
  }
  function rootMessage(key, fallback) {
    var root = treeRoot();
    return (root && root.dataset[key]) || fallback;
  }
  function clearIndicators() {
    document.querySelectorAll('.cat-tree .drop-before, .cat-tree .drop-inside, .cat-tree .drop-after')
      .forEach(function (el) { el.classList.remove('drop-before', 'drop-inside', 'drop-after'); });
  }
  function makeToggle(li, label, expanded) {
    var root = treeRoot();
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'tree-toggle';
    btn.setAttribute('data-tree-toggle', '');
    btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    btn.setAttribute('aria-label', (root && root.dataset.labelToggle) || 'Expand or collapse');
    btn.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';
    return btn;
  }
  // Recompute every category's toggle button/spacer and collapsed state from
  // its actual direct children after a move or partial render.
  function refreshTreeToggles() {
    var root = treeRoot();
    if (!root) {
      return;
    }
    root.querySelectorAll('li[data-type="category"]').forEach(function (li) {
      var label = li.querySelector(':scope > .node-label');
      if (!label) {
        return;
      }
      var ul = directUl(li);
      var hasChildren = !!(ul && ul.children.length > 0);
      var toggle = label.querySelector(':scope > [data-tree-toggle]');
      var spacer = label.querySelector(':scope > .tree-toggle-spacer');
      if (hasChildren) {
        if (!toggle) {
          toggle = makeToggle(li, label, !collapsed.has(li.dataset.id));
          if (spacer) {
            spacer.replaceWith(toggle);
          } else {
            label.insertBefore(toggle, label.firstChild);
          }
        } else {
          toggle.setAttribute('aria-expanded', collapsed.has(li.dataset.id) ? 'false' : 'true');
        }
        if (spacer) {
          spacer.remove();
        }
        li.classList.toggle('collapsed', collapsed.has(li.dataset.id));
      } else {
        if (toggle) {
          toggle.remove();
        }
        if (!spacer) {
          spacer = document.createElement('span');
          spacer.className = 'tree-toggle-spacer';
          label.insertBefore(spacer, label.firstChild);
        }
        collapsed.delete(li.dataset.id);
        li.classList.remove('collapsed');
      }
    });
  }
  function parentCategoryId(catLi) {
    var ul = catLi.parentElement;
    var parentLi = ul ? ul.closest('li[data-type="category"]') : null;
    return parentLi ? Number(parentLi.dataset.id) : null;
  }
  function directUl(catLi) {
    var uls = catLi.querySelectorAll(':scope > ul');
    return uls.length ? uls[0] : null;
  }
  function showError(text) {
    var alert = document.getElementById('tree-move-alert');
    var span = document.getElementById('tree-move-error');
    if (alert && span) {
      span.textContent = text;
      alert.hidden = false;
    }
  }
  function resetDrag() {
    clearIndicators();
    if (dragged) {
      dragged.classList.remove('dragging');
    }
    dragged = null;
    targetLi = null;
    dropMode = null;
  }

  document.addEventListener('dragstart', function (e) {
    if (inFlight || !e.target.closest) {
      return;
    }
    var li = e.target.closest('li[data-type]');
    if (!li || !li.closest('.cat-tree')) {
      return;
    }
    dragged = li;
    try {
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', li.dataset.type + ':' + li.dataset.id);
    } catch (err) {}
    requestAnimationFrame(function () { li.classList.add('dragging'); });
  });

  document.addEventListener('dragover', function (e) {
    if (inFlight || !dragged || !e.target.closest) {
      return;
    }
    // Only the row under the pointer counts: never fall back to an ancestor
    // category when hovering a leaf or another node inside its subtree.
    var label = e.target.closest('.node-label');
    var li = label && label.parentElement && label.parentElement.matches('li[data-type="category"]')
      ? label.parentElement
      : null;
    if (!li || !li.closest('.cat-tree')) {
      clearIndicators();
      targetLi = null;
      dropMode = null;
      return;
    }
    if (li === dragged || dragged.contains(li)) {
      clearIndicators();
      targetLi = null;
      dropMode = null;
      return;
    }
    e.preventDefault();
    try { e.dataTransfer.dropEffect = 'move'; } catch (err) {}
    clearIndicators();
    targetLi = li;
    var rect = label.getBoundingClientRect();
    var ratio = rect.height ? (e.clientY - rect.top) / rect.height : 0.5;
    if (ratio < 0.25) {
      dropMode = 'before';
      li.classList.add('drop-before');
    } else if (ratio > 0.75) {
      dropMode = 'after';
      li.classList.add('drop-after');
    } else {
      dropMode = 'inside';
      li.classList.add('drop-inside');
    }
    // Articles cannot live at root: no indicator, silently ignore the drop.
    if (dragged.dataset.type === 'article' && dropMode !== 'inside' && parentCategoryId(li) === null) {
      clearIndicators();
      targetLi = null;
      dropMode = null;
    }
  });

  document.addEventListener('drop', async function (e) {
    if (inFlight || !dragged || !targetLi) {
      return;
    }
    e.preventDefault();
    var draggedEl = dragged;
    var targetEl = targetLi;
    var mode = dropMode;
    if (!mode) {
      resetDrag();
      return;
    }
    var type = draggedEl.dataset.type;
    var id = Number(draggedEl.dataset.id);
    var newParentId = null;
    var anchorId = null;
    if (mode === 'inside') {
      newParentId = Number(targetEl.dataset.id);
    } else {
      newParentId = parentCategoryId(targetEl);
      anchorId = Number(targetEl.dataset.id);
    }
    if (type === 'article' && newParentId === null) {
      resetDrag();
      return;
    }
    if (type === 'category' && anchorId === id) {
      resetDrag();
      return;
    }
    var lang = (treeRoot() && treeRoot().dataset.lang) || 'en';

    // Mutate the DOM first (subtree <ul> moves wholesale), then persist.
    targetEl.classList.remove('collapsed');
    collapsed.delete(targetEl.dataset.id);
    var toggle = targetEl.querySelector(':scope > .node-label [data-tree-toggle]');
    if (toggle) {
      toggle.setAttribute('aria-expanded', 'true');
    }
    if (mode === 'inside') {
      var ul = directUl(targetEl);
      if (ul) {
        ul.appendChild(draggedEl);
      }
    } else if (mode === 'before') {
      targetEl.parentNode.insertBefore(draggedEl, targetEl);
    } else {
      targetEl.parentNode.insertBefore(draggedEl, targetEl.nextSibling);
    }
    clearIndicators();
    refreshTreeToggles();
    draggedEl.classList.remove('dragging');
    dragged = null;
    targetLi = null;
    dropMode = null;

    var meta = document.querySelector('meta[name="csrf-token"]');
    var controller = new AbortController();
    var timer = setTimeout(function () { controller.abort(); }, 10000);
    inFlight = true;
    var ok = false;
    var errorText = rootMessage('msgMoveFailed', 'The move failed.');
    try {
      var r = await fetch(baseUrl() + '/admin/tree-move?lang=' + encodeURIComponent(lang), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': meta ? meta.content : ''
        },
        body: JSON.stringify({
          type: type,
          id: id,
          new_parent_id: newParentId,
          mode: mode,
          anchor_id: anchorId
        }),
        signal: controller.signal
      });
      var data = null;
      var ct = r.headers.get('content-type') || '';
      if (ct.indexOf('application/json') !== -1) {
        data = await r.json().catch(function () { return null; });
      }
      ok = r.ok && !r.redirected && data !== null && data.ok === true;
      if (!ok && data && typeof data.error === 'string' && data.error !== '') {
        errorText = data.error;
      }
    } catch (err) {
      ok = false;
    } finally {
      clearTimeout(timer);
      inFlight = false;
    }
    if (!ok) {
      showError(errorText);
    } else {
      var alert = document.getElementById('tree-move-alert');
      if (alert) {
        alert.hidden = true;
        var span = document.getElementById('tree-move-error');
        if (span) {
          span.textContent = '';
        }
      }
    }
  });

  document.addEventListener('dragend', function () {
    if (!inFlight) {
      resetDrag();
    }
  });

  document.addEventListener('click', function (e) {
    if (!e.target.closest) {
      return;
    }
    if (e.target.closest('#tree-move-reload')) {
      window.location.reload();
      return;
    }
    var createBtn = e.target.closest('[data-tree-create]');
    if (createBtn) {
      var dialog = document.getElementById('tree-create-dialog');
      if (!dialog) {
        return;
      }
      var id = encodeURIComponent(createBtn.dataset.treeCreate || '');
      var lang = (treeRoot() && treeRoot().dataset.lang) || 'en';
      var context = document.getElementById('tree-create-context');
      if (context) {
        context.textContent = createBtn.dataset.treeCreateName || '';
      }
      var catLink = document.getElementById('tree-create-category');
      var pageLink = document.getElementById('tree-create-page');
      var articleLink = document.getElementById('tree-create-article');
      var originPath = (treeRoot() && treeRoot().dataset.originPath) || '';
      var originSuffix = originPath ? '&origin=' + encodeURIComponent(originPath) : '';
      if (catLink) { catLink.href = baseUrl() + '/admin/categories/new?parent=' + id + '&lang=' + encodeURIComponent(lang) + originSuffix; }
      if (pageLink) { pageLink.href = baseUrl() + '/admin/pages/new?category=' + id + '&lang=' + encodeURIComponent(lang) + originSuffix; }
      if (articleLink) { articleLink.href = baseUrl() + '/admin/articles/new?category=' + id + '&lang=' + encodeURIComponent(lang) + originSuffix; }
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      }
      return;
    }
    var btn = e.target.closest('[data-tree-toggle]');
    if (!btn) {
      return;
    }
    var li = btn.closest('li[data-type="category"]');
    if (!li) {
      return;
    }
    if (collapsed.has(li.dataset.id)) {
      collapsed.delete(li.dataset.id);
      li.classList.remove('collapsed');
      btn.setAttribute('aria-expanded', 'true');
    } else {
      collapsed.add(li.dataset.id);
      li.classList.add('collapsed');
      btn.setAttribute('aria-expanded', 'false');
    }
  });

  // Fresh partial DOM after MuJS navigation: collapse state starts clean.
  document.addEventListener('mu:after-render', function () {
    collapsed.clear();
    refreshTreeToggles();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', refreshTreeToggles);
  } else {
    refreshTreeToggles();
  }
})();
