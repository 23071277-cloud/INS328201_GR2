
/* Hybrid v2 Payments: client-side filtering of rows the backend has already returned.
   No API calls, no changes to payment/business data. Works with app.js live navigation. */
(function () {
  'use strict';

  function initializePayments() {
    var page = document.querySelector('.hv-payments');
    if (!page) return;
    var tools = page.querySelector('[data-pay-filter-tools]');
    if (!tools || tools.dataset.ready === '1') return;
    var search = tools.querySelector('[data-pay-search]');
    var filter = tools.querySelector('[data-pay-status-filter]');
    var rows = Array.prototype.slice.call(page.querySelectorAll('.hv-pay-list [data-payment-row]'));
    var count = page.querySelector('[data-pay-visible-count]');
    var empty = page.querySelector('[data-pay-filter-empty]');
    if (!search || !filter || !rows.length) return;
    tools.dataset.ready = '1';
    tools.hidden = false;

    function apply() {
      var query = search.value.trim().toLocaleLowerCase('vi');
      var status = filter.value;
      var visible = 0;
      rows.forEach(function (row) {
        var text = (row.getAttribute('data-pay-row-search') || '').toLocaleLowerCase('vi');
        var match = (!query || text.includes(query)) && (!status || row.getAttribute('data-pay-row-status') === status);
        row.hidden = !match;
        if (match) visible++;
      });
      if (count) count.textContent = String(visible);
      if (empty) empty.hidden = visible !== 0;
    }

    search.addEventListener('input', apply);
    filter.addEventListener('change', apply);
    apply();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializePayments);
  } else {
    initializePayments();
  }
  document.addEventListener('app:live-updated', initializePayments);
})();
