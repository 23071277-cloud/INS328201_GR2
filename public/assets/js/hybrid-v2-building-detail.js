
/* Hybrid v2 — zones table of an existing building. Display-only; never writes DB. */
(function () {
  'use strict';
  // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
  function tr(key, vi, params) {
    return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
  }
  function initialize() {
    var root = document.querySelector('[data-building-detail]');
    if (!root || root.dataset.zoneReady === '1') return;
    var form = root.querySelector('[data-zone-filter]');
    if (!form) return; // No zones yet: nothing to filter.
    root.dataset.zoneReady = '1';
    var query = root.querySelector('[data-zone-query]');
    var status = root.querySelector('[data-zone-status]');
    var reset = root.querySelector('[data-zone-reset]');
    var size = root.querySelector('[data-zone-size]');
    var prev = root.querySelector('[data-zone-prev]');
    var next = root.querySelector('[data-zone-next]');
    var pageLabel = root.querySelector('[data-zone-page]');
    var counter = root.querySelector('[data-zone-count]');
    var empty = root.querySelector('[data-zone-empty]');
    var rows = Array.prototype.slice.call(root.querySelectorAll('[data-zone-row]'));
    var page = 1;
    var effectiveQuery = '';
    var effectiveStatus = '';

    function normalize(text) {
      return String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase();
    }
    function render() {
      var filtered = rows.filter(function (row) {
        return (!effectiveQuery || normalize(row.dataset.zoneSearchText).includes(effectiveQuery))
          && (!effectiveStatus || row.dataset.zoneStatusValue === effectiveStatus);
      });
      var perPage = Number(size.value) || 20;
      var totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
      page = Math.max(1, Math.min(page, totalPages));
      var start = (page - 1) * perPage;
      var visible = new Set(filtered.slice(start, start + perPage));
      rows.forEach(function (row) { row.hidden = !visible.has(row); });
      if (counter) counter.textContent = filtered.length
        ? tr('js.bd_counter', 'Hiển thị :from–:to / :total bản ghi', { from: start + 1, to: Math.min(start + perPage, filtered.length), total: filtered.length })
        : tr('js.bd_none', '0 bản ghi phù hợp');
      if (empty) empty.hidden = filtered.length !== 0;
      if (pageLabel) pageLabel.textContent = page + ' / ' + totalPages;
      if (prev) prev.disabled = page <= 1;
      if (next) next.disabled = page >= totalPages;
    }
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      effectiveQuery = normalize(query.value.trim());
      effectiveStatus = status.value;
      page = 1;
      render();
    });
    reset.addEventListener('click', function () {
      form.reset(); effectiveQuery = ''; effectiveStatus = ''; page = 1; render();
    });
    size.addEventListener('change', function () { page = 1; render(); });
    prev.addEventListener('click', function () { page--; render(); });
    next.addEventListener('click', function () { page++; render(); });
    render();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
  document.addEventListener('app:live-updated', initialize);
})();
