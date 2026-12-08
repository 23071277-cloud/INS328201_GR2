
/* Hybrid v2 / Utility report: in-browser operations on rows already returned
   by UtilityReportService. Does not recalculate charges or call write APIs. */
(function () {
  'use strict';

  // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
  function tr(key, vi, params) {
    return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
  }

  function init() {
    var root = document.querySelector('[data-hv-report]');
    if (!root || root.dataset.hvReady === '1') return;
    root.dataset.hvReady = '1';

    var body = root.querySelector('[data-rpt-body]');
    if (!body) return;
    var rows = Array.prototype.slice.call(body.querySelectorAll('[data-rpt-row]'));
    var originalIndex = new Map(rows.map(function (row, i) { return [row, i]; }));
    var search = root.querySelector('[data-rpt-search]');
    var size = root.querySelector('[data-rpt-size]');
    var counter = root.querySelector('[data-rpt-counter]');
    var pages = root.querySelector('[data-rpt-pages]');
    var prev = root.querySelector('[data-rpt-prev]');
    var next = root.querySelector('[data-rpt-next]');
    var jump = root.querySelector('[data-rpt-jump]');
    var go = root.querySelector('[data-rpt-go]');
    var checkAll = root.querySelector('[data-rpt-all]');
    var copyButton = root.querySelector('[data-rpt-copy]');
    var selectedLabel = root.querySelector('[data-rpt-selected]');
    var copyMessage = root.querySelector('[data-rpt-copy-message]');
    var page = 1;
    var sortIndex = -1;
    var ascending = true;
    var collator = new Intl.Collator('vi', { numeric: true, sensitivity: 'base' });
    var normalize = function (text) {
      return String(text || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').toLowerCase();
    };

    function matched() {
      var q = normalize(search ? search.value.trim() : '');
      return rows.filter(function (row) {
        return !q || normalize(row.dataset.rptSearchText).includes(q);
      });
    }
    function perPage() { return size && size.value === 'all' ? Math.max(1, rows.length) : Math.max(1, Number(size ? size.value : 20)); }
    function pageCount(filtered) { return Math.max(1, Math.ceil(filtered.length / perPage())); }
    function selected() { return rows.filter(function (row) { return row.querySelector('[data-rpt-check]').checked; }); }

    function refreshSelection() {
      var visibleChecks = rows.filter(function (row) { return !row.hidden; }).map(function (row) { return row.querySelector('[data-rpt-check]'); });
      var checkedOnPage = visibleChecks.filter(function (box) { return box.checked; }).length;
      var total = selected().length;
      if (checkAll) {
        checkAll.checked = visibleChecks.length > 0 && checkedOnPage === visibleChecks.length;
        checkAll.indeterminate = checkedOnPage > 0 && checkedOnPage < visibleChecks.length;
      }
      if (selectedLabel) selectedLabel.textContent = tr('js.rp_selected', 'Đã chọn :n căn hộ', { n: total });
      if (copyButton) copyButton.disabled = total === 0;
    }

    function makeButton(label, target, active) {
      var button = document.createElement('button');
      button.type = 'button';
      button.textContent = String(label);
      button.setAttribute('aria-label', 'Trang ' + target);
      if (active) { button.classList.add('is-active'); button.setAttribute('aria-current', 'page'); }
      button.addEventListener('click', function () { page = target; render(); });
      return button;
    }

    function render() {
      var filtered = matched();
      var max = pageCount(filtered);
      page = Math.max(1, Math.min(page, max));
      var start = (page - 1) * perPage();
      var displayed = new Set(filtered.slice(start, start + perPage()));
      rows.forEach(function (row) { row.hidden = !displayed.has(row); });

      if (counter) counter.textContent = filtered.length
        ? tr('js.rp_counter', 'Hiển thị :from–:to trong :total căn hộ', { from: start + 1, to: Math.min(start + perPage(), filtered.length), total: filtered.length })
        : tr('js.rp_none', 'Không có căn hộ phù hợp với tìm kiếm');
      if (prev) prev.disabled = page === 1;
      if (next) next.disabled = page === max;
      if (jump) { jump.max = String(max); jump.value = String(page); }
      if (pages) {
        pages.replaceChildren();
        var wanted = new Set([1, max]);
        for (var i = Math.max(1, page - 2); i <= Math.min(max, page + 2); i++) wanted.add(i);
        var ordered = Array.from(wanted).sort(function (a,b) { return a-b; });
        var last = 0;
        ordered.forEach(function (n) {
          if (n - last > 1) {
            var more = document.createElement('span'); more.textContent = '…'; more.className = 'hv-report-ellipsis'; pages.appendChild(more);
          }
          pages.appendChild(makeButton(n, n, n === page)); last = n;
        });
      }
      refreshSelection();
    }

    if (search) search.addEventListener('input', function () { page = 1; render(); });
    if (size) size.addEventListener('change', function () { page = 1; render(); });
    if (prev) prev.addEventListener('click', function () { if (page > 1) { page--; render(); } });
    if (next) next.addEventListener('click', function () { if (page < pageCount(matched())) { page++; render(); } });
    if (go) go.addEventListener('click', function () {
      var n = Number(jump && jump.value);
      if (Number.isInteger(n)) { page = Math.max(1, Math.min(n, pageCount(matched()))); render(); }
    });
    if (jump) jump.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); if (go) go.click(); } });

    root.querySelectorAll('th[data-rpt-sort]').forEach(function (header) {
      var button = header.querySelector('button');
      var index = Array.prototype.indexOf.call(header.parentElement.children, header);
      button.addEventListener('click', function () {
        if (sortIndex === index) ascending = !ascending;
        else { sortIndex = index; ascending = true; }
        var numeric = header.dataset.rptSort === 'number';
        rows.sort(function (a, b) {
          var left = a.cells[index].dataset.sortValue || '';
          var right = b.cells[index].dataset.sortValue || '';
          if (!left && !right) return originalIndex.get(a) - originalIndex.get(b);
          if (!left) return 1;
          if (!right) return -1;
          var cmp = numeric ? Number(left) - Number(right) : collator.compare(left, right);
          return (ascending ? cmp : -cmp) || originalIndex.get(a) - originalIndex.get(b);
        });
        rows.forEach(function (row) { body.appendChild(row); });
        root.querySelectorAll('th[data-rpt-sort]').forEach(function (h) { h.removeAttribute('aria-sort'); });
        header.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
        page = 1;
        render();
      });
    });

    rows.forEach(function (row) { row.querySelector('[data-rpt-check]').addEventListener('change', refreshSelection); });
    if (checkAll) checkAll.addEventListener('change', function () {
      rows.forEach(function (row) { if (!row.hidden) row.querySelector('[data-rpt-check]').checked = checkAll.checked; });
      refreshSelection();
    });
    if (copyButton) copyButton.addEventListener('click', function () {
      var codes = selected().map(function (row) { return row.dataset.rptCode; }).join('\n');
      if (!codes) return;
      var done = function (ok) { if (copyMessage) copyMessage.textContent = ok ? tr('js.rp_copied', 'Đã sao chép mã căn.') : tr('js.rp_copy_failed', 'Không thể sao chép. Kiểm tra quyền Clipboard.'); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(codes).then(function () { done(true); }, function () { done(false); });
      } else { done(false); }
    });

    window.addEventListener('beforeprint', function () { rows.forEach(function (row) { row.hidden = false; }); });
    window.addEventListener('afterprint', render);
    render();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
  document.addEventListener('app:live-updated', init);
})();

(function(){
 function initAi(){
  var root=document.querySelector('[data-hv-report]');if(!root)return;
  var entry=document.querySelector('[data-ai-entry]'),filters=root.querySelector('.hv-report-filters'),results=root.querySelector('.hv-report-results');
  var heroActions=root.querySelector('.hv-report-hero__actions');if(entry&&!entry.dataset.moved&&!entry.closest('.hv-report-hero__actions')){if(heroActions){heroActions.insertAdjacentElement('afterbegin',entry);entry.classList.add('hv-ai-entry--hero');}else if(filters){filters.insertAdjacentElement('afterend',entry);}entry.dataset.moved='1';}
  var report=document.querySelector('[data-ai-report]');
  /* vị trí khối AI do server sắp xếp (trang có 2 chế độ: chưa / đã phân tích AI) */
  
  var filterForm=root.querySelector('.hv-report-filter-form'),aiForm=entry&&entry.querySelector('[data-ai-form]');if(!filterForm||!aiForm)return;
  var applied={};aiForm.querySelectorAll('input[type=hidden][name]').forEach(function(el){if(el.name!=='csrf_token')applied[el.name]=String(el.value||'');});
  function dirty(){return Array.from(filterForm.elements).some(function(el){return el.name&&Object.prototype.hasOwnProperty.call(applied,el.name)&&String(el.value||'')!==applied[el.name];});}
  aiForm.addEventListener('submit',function(event){if(dirty()){event.preventDefault();var msg=aiForm.querySelector('[data-ai-dirty]');msg.classList.remove('sr-only');msg.setAttribute('role','alert');}});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAi);else initAi();
})();
