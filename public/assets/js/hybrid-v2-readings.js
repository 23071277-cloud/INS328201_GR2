
/* Hybrid v2 — non-destructive selection and server-side sort/page-size controls. */
(function () {
  'use strict';
  // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
  function tr(key, vi, params) {
    return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
  }
  function start() {
    var root = document.querySelector('.hv-readings');
    if (!root || root.dataset.readingsReady === '1') return;
    root.dataset.readingsReady = '1';

    root.querySelectorAll('[data-rd-autosubmit]').forEach(function (select) {
      select.addEventListener('change', function () { select.form.requestSubmit(); });
    });

    var all = root.querySelector('[data-rd-check-all]');
    var boxes = Array.from(root.querySelectorAll('[data-rd-check]'));
    var button = root.querySelector('[data-rd-copy]');
    var count = root.querySelector('[data-rd-selected-count]');
    var feedback = root.querySelector('[data-rd-feedback]');
    if (!all || !button || !count) return;

    function selected() { return boxes.filter(function (item) { return item.checked; }); }
    function refresh() {
      var countValue = selected().length;
      count.textContent = tr('js.rd_selected', 'Đã chọn :n dòng trên trang', { n: countValue });
      button.disabled = countValue === 0;
      all.checked = countValue > 0 && countValue === boxes.length;
      all.indeterminate = countValue > 0 && countValue < boxes.length;
    }
    all.addEventListener('change', function () {
      boxes.forEach(function (item) { item.checked = all.checked; });
      refresh();
    });
    boxes.forEach(function (item) { item.addEventListener('change', refresh); });
    button.addEventListener('click', async function () {
      var value = selected().map(function (item) { return item.value; }).join('\n');
      if (!value) return;
      try {
        await navigator.clipboard.writeText(value);
        if (feedback) feedback.textContent = tr('js.rd_copied', 'Đã sao chép :n mã công tơ.', { n: selected().length });
      } catch (error) {
        if (feedback) feedback.textContent = tr('js.rd_copy_denied', 'Trình duyệt không cho phép sao chép. Vui lòng kiểm tra quyền Clipboard.');
      }
    });
    refresh();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
  document.addEventListener('app:live-updated', start);
})();
