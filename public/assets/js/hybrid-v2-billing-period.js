
/* Energy & Utility DSS Hybrid v2 — billing period table interactions.
   All operations are client-side and read-only; no financial calculations or writes. */
(function () {
  'use strict';
  // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
  function tr(key, vi, params) {
    return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
  }
  function initialize() {
    var root = document.querySelector('[data-hv-billing]');
    if (!root || root.dataset.billingReady === '1') return;
    root.dataset.billingReady = '1';
    var tbody = root.querySelector('[data-bill-body]');
    if (!tbody) return;
    var rows = Array.from(tbody.querySelectorAll('[data-bill-row]'));
    var original = new Map(rows.map(function (r, i) { return [r, i]; }));
    var building = root.querySelector('[data-bill-building]');
    var zone = root.querySelector('[data-bill-zone]');
    var state = root.querySelector('[data-bill-state]');
    var search = root.querySelector('[data-bill-search]');
    var size = root.querySelector('[data-bill-size]');
    var sort = root.querySelector('[data-bill-sort]');
    var counter = root.querySelector('[data-bill-counter]');
    var pages = root.querySelector('[data-bill-pages]');
    var prev = root.querySelector('[data-bill-prev]');
    var next = root.querySelector('[data-bill-next]');
    var all = root.querySelector('[data-bill-all]');
    var chosen = root.querySelector('[data-bill-selected]');
    var copy = root.querySelector('[data-bill-copy]');
    var feedback = root.querySelector('[data-bill-feedback]');
    var filtered = rows.slice();
    var page = 1;
    var collator = new Intl.Collator('vi', {numeric:true, sensitivity:'base'});

    function normalize(value) {
      return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd').toLowerCase();
    }
    function selected() {
      return rows.filter(function (r) {
        return r.querySelector('[data-bill-check]').checked;
      });
    }
    function refreshSelection() {
      var displayed = rows.filter(function (r) { return !r.hidden; });
      var checked = displayed.filter(function (r) {
        return r.querySelector('[data-bill-check]').checked;
      }).length;
      var total = selected().length;
      if (all) {
        all.checked = displayed.length > 0 && displayed.length === checked;
        all.indeterminate = checked > 0 && checked < displayed.length;
      }
      if (chosen) chosen.textContent = tr('js.bp_selected', 'Đã chọn :n căn', { n: total });
      if (copy) copy.disabled = total === 0;
    }
    function perPage() {
      return Number(size && size.value) || 10;
    }
    function pageTotal() {
      return Math.max(1, Math.ceil(filtered.length / perPage()));
    }
    function pageButton(n) {
      var button = document.createElement('button');
      button.type = 'button';
      button.textContent = String(n);
      button.setAttribute('aria-label', 'Trang ' + n);
      if (n === page) {
        button.className = 'is-active';
        button.setAttribute('aria-current','page');
      }
      button.addEventListener('click', function () {
        page = n;
        render();
      });
      return button;
    }
    function render() {
      page = Math.max(1, Math.min(page, pageTotal()));
      var first = (page - 1) * perPage();
      var shown = new Set(filtered.slice(first, first + perPage()));
      rows.forEach(function (r) {
        r.hidden = !shown.has(r);
      });
      if (counter) {
        counter.textContent = filtered.length
          ? tr('js.bp_counter', 'Hiển thị :from–:to / :total căn', { from: first + 1, to: Math.min(first + perPage(),filtered.length), total: filtered.length })
          : tr('js.bp_none', 'Không có căn phù hợp');
      }
      if (prev) prev.disabled = page === 1;
      if (next) next.disabled = page === pageTotal();
      if (pages) {
        pages.replaceChildren();
        var wanted = new Set([1, pageTotal()]);
        for (var n = Math.max(1,page-1); n <= Math.min(pageTotal(),page+1); n++) wanted.add(n);
        var last = 0;
        Array.from(wanted).sort(function(a,b){return a-b;}).forEach(function(n) {
          if (n-last>1) {
            var dots=document.createElement('span');
            dots.textContent='…';
            pages.appendChild(dots);
          }
          pages.appendChild(pageButton(n));
          last=n;
        });
      }
      refreshSelection();
    }
    function apply() {
      var q = normalize(search.value.trim());
      var states = state.value ? state.value.split(',') : [];
      filtered = rows.filter(function (r) {
        return (!building.value || r.dataset.billBuilding === building.value)
          && (!zone.value || r.dataset.billZone === zone.value)
          && (!states.length || states.indexOf(r.dataset.billState) !== -1)
          && (!q || normalize(r.dataset.billSearchText).includes(q));
      });
      var mode = sort.value;
      filtered.sort(function (a, b) {
        if (mode === 'apartment') {
          return collator.compare(a.dataset.billCode, b.dataset.billCode);
        }
        if (mode === 'due' || mode === 'consumption') {
          var prop = mode === 'due' ? 'billDue' : 'billConsumption';
          var av = a.dataset[prop], bv = b.dataset[prop];
          if (av === '' && bv !== '') return 1;
          if (bv === '' && av !== '') return -1;
          var delta = Number(bv)-Number(av);
          if (delta) return delta;
        }
        return original.get(a)-original.get(b);
      });
      page = 1;
      render();
    }
    var applyButton = root.querySelector('[data-bill-apply]');
    var clear = root.querySelector('[data-bill-clear]');
    if (applyButton) applyButton.addEventListener('click', apply);
    if (clear) clear.addEventListener('click', function () {
      building.value = '';
      zone.value='';
      state.value='';
      search.value='';
      sort.value='original';
      filtered=rows.slice().sort(function(a,b){
        return original.get(a)-original.get(b);
      });
      page=1;
      render();
    });
    if (search) search.addEventListener('keydown', function(e){
      if(e.key==='Enter'){
        e.preventDefault();
        apply();
      }
    });
    if (size) size.addEventListener('change', function(){
      page=1;
      render();
    });
    if (sort) sort.addEventListener('change', apply);
    if (prev) prev.addEventListener('click', function(){
      if(page>1){
        page--;
        render();
      }
    });
    if (next) next.addEventListener('click', function(){
      if(page<pageTotal()){
        page++;
        render();
      }
    });
    if (all) all.addEventListener('change', function () {
      rows.forEach(function(r){
        if(!r.hidden)r.querySelector('[data-bill-check]').checked=all.checked;
      });
      refreshSelection();
    });
    rows.forEach(function(r){
      r.querySelector('[data-bill-check]').addEventListener('change',refreshSelection);
    });
    if (copy) copy.addEventListener('click', function () {
      var result = selected().map(function(r){
        return r.dataset.billCode;
      }).join('\n');
      if (!result) return;
      if (!navigator.clipboard || !navigator.clipboard.writeText) {
        if(feedback)feedback.textContent=tr('js.bp_no_clipboard', 'Clipboard không khả dụng trên trình duyệt này.');
        return;
      }
      navigator.clipboard.writeText(result).then(
        function(){
          if(feedback)feedback.textContent=tr('js.bp_copied', 'Đã sao chép mã căn.');
        },
        function(){
          if(feedback)feedback.textContent=tr('js.bp_copy_denied', 'Không có quyền sao chép.');
        }
      );
    });
    root.querySelectorAll('[data-bill-column]').forEach(function(c) {
      c.addEventListener('change', function () {
        root.querySelectorAll('[data-bill-col="'+c.value+'"]').forEach(function(cell){
          cell.hidden=!c.checked;
        });
      });
    });
    var exportButton = root.querySelector('[data-bill-export]');
    if (exportButton) exportButton.addEventListener('click', function () {
      var table = root.querySelector('[data-bill-table]');
      var headers = Array.from(table.tHead.rows[0].cells);
      var indexes = headers.map(function(th,i){
        return {th:th,i:i};
      }).filter(function(v){
        return !v.th.classList.contains('no-print') && !v.th.hidden;
      });
      var chosenRows = selected();
      var outputRows = chosenRows.length ? chosenRows : filtered;
      function csvSafe(value) {
        var s=String(value||'').replace(/\s+/g,' ').trim();
        if (/^[\s\u0000-\u001f]*[=+@\-]/.test(s)) s="'"+s;
        return '"'+s.replace(/"/g,'""')+'"';
      }
      var csv = [indexes.map(function(v){
        return csvSafe(v.th.textContent);
      }).join(';')];
      outputRows.forEach(function(r){
        csv.push(indexes.map(function(v){
          return csvSafe(r.cells[v.i].innerText);
        }).join(';'));
      });
      var blob = new Blob(['\uFEFF'+csv.join('\r\n')],{
        type:'text/csv;charset=utf-8;'
      });
      var url = URL.createObjectURL(blob);
      var a=document.createElement('a');
      a.href=url;
      a.download='tinh_phi_ky_'+root.dataset.period+'.csv';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function(){
        URL.revokeObjectURL(url);
      },1000);
      if (feedback) feedback.textContent = tr('js.bp_exported', 'Đã xuất :n dòng CSV.', { n: outputRows.length });
    });
    window.addEventListener('beforeprint', function(){
      rows.forEach(function(r){
        r.hidden=false;
      });
    });
    window.addEventListener('afterprint', render);
    render();
  }
  if(document.readyState==='loading'){
    document.addEventListener('DOMContentLoaded',initialize);
  } else {
    initialize();
  }
  document.addEventListener('app:live-updated',initialize);
})();
