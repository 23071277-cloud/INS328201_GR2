
/* Hybrid v2 Technical Intelligence —
   Charts from backend values; no mock data or writes. */

(function () {
  'use strict';

  // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
  function tr(key, vi, params) {
    return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
  }

  function init() {
    document.querySelectorAll('[data-techpro]').forEach(function (root) {
      if (root.dataset.proReady === '1') return;
      root.dataset.proReady = '1';

      var dataNode = root.querySelector('[data-techpro-data]');
      if (!dataNode) return;

      var data;

      try {
        data = JSON.parse(dataNode.textContent);
      } catch (_) {
        return;
      }

      var ns = 'http://www.w3.org/2000/svg';

      var colors = {
        dien: '#287bd0',
        nuoc: '#13a79b'
      };

      var fmt = function (n) {
        return new Intl.NumberFormat('vi-VN', {
          maximumFractionDigits: 1
        }).format(n);
      };

      function el(tag, attrs, txt) {
        var n = document.createElementNS(ns, tag);

        Object.keys(attrs || {}).forEach(function (k) {
          n.setAttribute(k, attrs[k]);
        });

        if (txt !== undefined) {
          n.textContent = txt;
        }

        return n;
      }

      function empty(node, msg) {
        if (!node) return;

        node.replaceChildren();

        var t = document.createElement('p');
        t.className = 'techpro-empty';
        t.textContent = msg;

        node.appendChild(t);
      }

      /*
       * Điện và Nước cùng một biểu đồ.
       * Hai trục Y độc lập.
       * Không tự điền các kỳ trống.
       */
      function combinedChart(node, trends, limit) {
        var sources = ['dien', 'nuoc'].filter(function (u) {
          return Array.isArray(trends[u]);
        });

        var values = {};
        var labels = new Set();

        sources.forEach(function (u) {
          values[u] = new Map();

          trends[u].forEach(function (p) {
            var v = p
              && p.value !== null
              && p.value !== ''
              && Number.isFinite(Number(p.value))
                ? Number(p.value)
                : null;

            values[u].set(String(p.label), v);

            if (v !== null) {
              labels.add(String(p.label));
            }
          });
        });

        function monthSort(a, b) {
          var x = /^(\d{1,2})\/(\d{4})$/.exec(a);
          var y = /^(\d{1,2})\/(\d{4})$/.exec(b);

          return x && y
            ? Number(x[2]) * 12 + Number(x[1])
              - Number(y[2]) * 12 - Number(y[1])
            : a.localeCompare(b, 'vi');
        }

        var periods = Array.from(labels)
          .sort(monthSort)
          .slice(-limit);

        if (!periods.length) {
          empty(
            node,
            tr('js.tp_no_trend', 'Chưa có dữ liệu tiêu thụ hợp lệ theo bộ lọc.')
          );
          return;
        }

        var W = 940;
        var H = 285;
        var L = 64;
        var R = 68;
        var T = 32;
        var B = 42;

        var base = H - B;
        var width = W - L - R;
        var range = base - T;

        var svg = el('svg', {
          viewBox: '0 0 ' + W + ' ' + H,
          role: 'img',
          'aria-label':
            tr('js.tp_trend_aria', 'Xu hướng điện và nước với hai trục Y riêng')
        });

        var defs = el('defs');

        sources.forEach(function (u) {
          var gradient = el('linearGradient', {
            id: 'techpro-merge-' + u,
            x1: '0',
            y1: '0',
            x2: '0',
            y2: '1'
          });

          gradient.append(
            el('stop', {
              offset: '0%',
              'stop-color': colors[u],
              'stop-opacity': '.2'
            }),
            el('stop', {
              offset: '100%',
              'stop-color': colors[u],
              'stop-opacity': '0'
            })
          );

          defs.appendChild(gradient);
        });

        svg.appendChild(defs);

        function axisMax(u) {
          var actual = periods
            .map(function (p) {
              return values[u].get(p);
            })
            .filter(function (v) {
              return v !== null && Number.isFinite(v);
            });

          var max = actual.length
            ? Math.max.apply(null, actual)
            : 0;

          return max > 0 ? max * 1.15 : 1;
        }

        var scales = {};

        sources.forEach(function (u) {
          scales[u] = axisMax(u);
        });

        /* Lưới và hai trục số */

        for (var k = 0; k <= 4; k++) {
          var y = T + range * k / 4;

          svg.appendChild(el('line', {
            x1: L,
            x2: W - R,
            y1: y,
            y2: y,
            stroke: '#e7eff8',
            'stroke-width': 1
          }));

          if (scales.dien !== undefined) {
            svg.appendChild(el('text', {
              x: L - 12,
              y: y + 4,
              fill: '#6e91b8',
              'font-size': 11,
              'text-anchor': 'end'
            }, fmt(scales.dien * (4 - k) / 4)));
          }

          if (scales.nuoc !== undefined) {
            svg.appendChild(el('text', {
              x: W - R + 12,
              y: y + 4,
              fill: '#3f9d98',
              'font-size': 11,
              'text-anchor': 'start'
            }, fmt(scales.nuoc * (4 - k) / 4)));
          }
        }

        if (scales.dien !== undefined) {
          svg.appendChild(el('text', {
            x: L - 10,
            y: 17,
            fill: colors.dien,
            'font-size': 11,
            'text-anchor': 'end',
            'font-weight': 700
          }, 'kWh'));
        }

        if (scales.nuoc !== undefined) {
          svg.appendChild(el('text', {
            x: W - R + 12,
            y: 17,
            fill: colors.nuoc,
            'font-size': 11,
            'font-weight': 700
          }, 'm³'));
        }

        /* Nhãn kỳ, chỉ gồm những kỳ có dữ liệu */

        periods.forEach(function (p, i) {
          var x = L + (
            periods.length === 1
              ? width / 2
              : width * i / (periods.length - 1)
          );

          svg.appendChild(el('text', {
            x: x,
            y: H - 13,
            fill: '#7890ad',
            'font-size': 11,
            'text-anchor': 'middle'
          }, p));
        });

        /* Đường xu hướng và dải gradient */

        sources.forEach(function (u) {
          var pts = periods.map(function (p, i) {
            var v = values[u].get(p);

            var x = L + (
              periods.length === 1
                ? width / 2
                : width * i / (periods.length - 1)
            );

            return {
              label: p,
              value: v === undefined ? null : v,
              x: x,
              y: v === undefined || v === null
                ? null
                : base - (v / scales[u]) * range
            };
          });

          var segments = [];
          var segment = [];

          pts.forEach(function (p) {
            if (p.y === null) {
              if (segment.length) {
                segments.push(segment);
                segment = [];
              }
            } else {
              segment.push(p);
            }
          });

          if (segment.length) {
            segments.push(segment);
          }

          segments.forEach(function (seg) {
            if (seg.length > 1) {
              var coords = seg.map(function (p) {
                return p.x + ',' + p.y;
              }).join(' ');

              svg.appendChild(el('polygon', {
                points:
                  seg[0].x + ',' + base + ' '
                  + coords + ' '
                  + seg[seg.length - 1].x + ',' + base,
                fill: 'url(#techpro-merge-' + u + ')'
              }));

              svg.appendChild(el('polyline', {
                points: coords,
                fill: 'none',
                stroke: colors[u],
                'stroke-width': 3.2,
                'stroke-linejoin': 'round',
                'stroke-linecap': 'round'
              }));
            }

            seg.forEach(function (p) {
              var point = el('circle', {
                cx: p.x,
                cy: p.y,
                r: 5,
                fill: '#fff',
                stroke: colors[u],
                'stroke-width': 2.8
              });

              point.appendChild(el(
                'title',
                {},
                p.label + ' · '
                  + (u === 'dien' ? tr('js.tp_elec', 'Điện') : tr('js.tp_water', 'Nước'))
                  + ': ' + fmt(p.value)
                  + (u === 'dien' ? ' kWh' : ' m³')
              ));

              svg.appendChild(point);
            });
          });
        });

        node.replaceChildren(svg);
      }

      /* Khởi tạo biểu đồ gộp */

      var combined = root.querySelector(
        '[data-techpro-combined]'
      );

      if (combined) {
        var rangeSelect = combined
          .closest('.techpro-chart-panel')
          .querySelector('[data-techpro-range]');

        function drawCombined() {
          combinedChart(
            combined,
            data.trends || {},
            Number(rangeSelect ? rangeSelect.value : 6)
          );
        }

        if (rangeSelect) {
          rangeSelect.addEventListener(
            'change',
            drawCombined
          );
        }

        drawCombined();
      }

      /* Donut trạng thái cảnh báo */

      var donut = root.querySelector('[data-techpro-donut]');
      var legend = root.querySelector('[data-techpro-legend]');

      if (donut && legend) {
        var items = (
          (data.alerts || {}).status || []
        ).filter(function (v) {
          return v.value > 0;
        });

        var total = items.reduce(function (s, v) {
          return s + v.value;
        }, 0);

        if (!total) {
          empty(donut, tr('js.tp_no_alerts', 'Chưa có cảnh báo trong kỳ.'));
        } else {
          var palette = [
            '#2580d3',
            '#12ac99',
            '#f2a341',
            '#dd6271',
            '#8194b6',
            '#845fc3'
          ];

          var svg = el('svg', {
            viewBox: '0 0 200 200',
            role: 'img',
            'aria-label': tr('js.tp_donut_aria', 'Cơ cấu :n cảnh báo', { n: total })
          });

          svg.appendChild(el('circle', {
            cx: 100,
            cy: 100,
            r: 69,
            fill: 'none',
            stroke: '#ecf2f9',
            'stroke-width': 23
          }));

          var offset = 0;

          items.forEach(function (it, i) {
            var length =
              it.value / total * 2 * Math.PI * 69;

            var c = el('circle', {
              cx: 100,
              cy: 100,
              r: 69,
              fill: 'none',
              stroke: palette[i % palette.length],
              'stroke-width': 23,
              'stroke-dasharray':
                length + ' ' + (2 * Math.PI * 69 - length),
              'stroke-dashoffset': -offset,
              transform: 'rotate(-90 100 100)'
            });

            c.appendChild(el(
              'title',
              {},
              it.label + ': ' + it.value
            ));

            svg.appendChild(c);
            offset += length;

            var div = document.createElement('div');
            var color = document.createElement('i');
            var txt = document.createElement('span');
            var num = document.createElement('strong');

            color.style.background =
              palette[i % palette.length];

            txt.textContent = it.label;
            num.textContent = fmt(it.value);

            div.append(color, txt, num);
            legend.appendChild(div);
          });

          svg.appendChild(el('text', {
            x: 100,
            y: 99,
            'text-anchor': 'middle',
            'font-size': 29,
            'font-weight': 800,
            fill: '#13365f'
          }, fmt(total)));

          svg.appendChild(el('text', {
            x: 100,
            y: 118,
            'text-anchor': 'middle',
            'font-size': 11,
            fill: '#8b9eb3'
          }, tr('js.tp_alerts_word', 'cảnh báo')));

          donut.replaceChildren(svg);
        }
      }

      /* Biểu đồ thanh ngang */

      function bars(node, items, palette, unit) {
        if (!node) return;

        node.replaceChildren();

        items = (items || []).filter(function (v) {
          return v
            && Number.isFinite(Number(v.value))
            && v.value >= 0;
        });

        if (!items.length) {
          empty(
            node,
            tr('js.tp_no_scope_data', 'Chưa có dữ liệu theo phạm vi đã chọn.')
          );
          return;
        }

        var max = Math.max.apply(
          null,
          items.map(function (v) {
            return Number(v.value);
          })
        ) || 1;

        items.forEach(function (item, i) {
          var wrap = document.createElement('div');
          var head = document.createElement('div');
          var label = document.createElement('span');
          var value = document.createElement('strong');
          var track = document.createElement('div');
          var fill = document.createElement('span');

          wrap.className = 'techpro-bar-row';

          head.append(label, value);

          label.textContent = item.label;
          value.textContent =
            fmt(Number(item.value))
            + (unit ? ' ' + unit : '');

          track.className = 'techpro-bar-track';

          fill.style.width =
            (100 * Number(item.value) / max) + '%';

          fill.style.setProperty(
            '--bar-color',
            palette[i % palette.length]
          );

          track.appendChild(fill);
          wrap.append(head, track);
          node.appendChild(wrap);
        });
      }

      /* Biểu đồ mức độ ưu tiên */

      bars(
        root.querySelector('[data-techpro-priority]'),
        (data.alerts || {}).priority,
        ['#e65d69', '#f0a944', '#4e9ad5'],
        ''
      );

      /* Xếp hạng tiêu thụ Điện/Nước */

      var rank = root.querySelector(
        '[data-techpro-ranking]'
      );

      var unitSelect = root.querySelector(
        '[data-techpro-rank-utility]'
      );

      if (rank) {
        function rankDraw() {
          var utility = unitSelect
            ? unitSelect.value
            : rank.dataset.selectedUtility;

          bars(
            rank,
            (data.top || {})[utility] || [],
            [colors[utility] || colors.dien],
            utility === 'dien' ? 'kWh' : 'm³'
          );
        }

        if (unitSelect) {
          unitSelect.addEventListener(
            'change',
            rankDraw
          );
        }

        rankDraw();
      }

      /* Ma trận công việc */

      var matrix = root.querySelector(
        '[data-techpro-matrix]'
      );

      if (matrix) {
        var records = data.matrix || {};
        var keys = Object.keys(records);

        var cols = [
          'Mới / Giao',
          'Đang làm',
          'Cần kiểm tra',
          'Khác'
        ];

        var colLabel = {
          'Mới / Giao': tr('js.tp_col_new', 'Mới / Giao'),
          'Đang làm': tr('js.tp_col_doing', 'Đang làm'),
          'Cần kiểm tra': tr('js.tp_col_check', 'Cần kiểm tra'),
          'Khác': tr('js.tp_col_other', 'Khác')
        };

        if (!keys.length) {
          empty(
            matrix,
            tr('js.tp_no_work', 'Chưa có công việc trong danh sách gần nhất.')
          );
        } else {
          var grid = document.createElement('div');
          grid.className = 'techpro-matrix-grid';

          function addLabel(s) {
            var n = document.createElement('div');

            n.className = 'techpro-matrix-label';
            n.textContent = s;

            grid.appendChild(n);
          }

          addLabel('');
          cols.forEach(function (c) {
            addLabel(colLabel[c]);
          });

          var max = 0;

          keys.forEach(function (k) {
            cols.forEach(function (c) {
              max = Math.max(
                max,
                records[k][c] || 0
              );
            });
          });

          keys.forEach(function (k) {
            addLabel(k);

            cols.forEach(function (c) {
              var v = records[k][c] || 0;

              var n = document.createElement('div');
              n.className = 'techpro-matrix-cell';
              n.textContent = String(v);

              var strength = max
                ? v / max
                : 0;

              n.style.background = v
                ? 'rgba(39,117,200,'
                    + (.12 + strength * .5) + ')'
                : '#f3f7fb';

              n.title = k + ' · ' + colLabel[c] + ': ' + v;
              n.setAttribute('aria-label', n.title);

              grid.appendChild(n);
            });
          });

          matrix.replaceChildren(grid);
        }
      }

      /* Tab và tìm kiếm công việc */

      var filter = 'all';
      var query = '';

      var workRows = Array.from(
        root.querySelectorAll(
          '[data-techpro-work-row]'
        )
      );

      var counter = root.querySelector(
        '[data-techpro-work-counter]'
      );

      function normalize(s) {
        return String(s || '')
          .normalize('NFD')
          .replace(/[\u0300-\u036f]/g, '')
          .replace(/[đĐ]/g, 'd')
          .toLowerCase();
      }

      function update() {
        var shown = 0;

        workRows.forEach(function (row) {
          var ok = (
            filter === 'all'
              || row.dataset.kind === filter
          ) && normalize(
            row.dataset.search
          ).includes(query);

          row.hidden = !ok;

          if (ok) shown++;
        });

        if (counter) {
          counter.textContent =
            tr('js.tp_counter', 'Đang hiển thị :shown / :total mục gần nhất (trong phạm vi lọc).', {
              shown: shown,
              total: workRows.length
            });
        }
      }

      root.querySelectorAll(
        '[data-techpro-work-filter]'
      ).forEach(function (btn) {
        btn.addEventListener('click', function () {
          filter = btn.dataset.techproWorkFilter;

          root.querySelectorAll(
            '[data-techpro-work-filter]'
          ).forEach(function (b) {
            b.classList.toggle(
              'is-active',
              b === btn
            );
          });

          update();
        });
      });

      var search = root.querySelector(
        '[data-techpro-work-search]'
      );

      if (search) {
        search.addEventListener('input', function () {
          query = normalize(search.value.trim());
          update();
        });
      }

      update();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener(
      'DOMContentLoaded',
      init
    );
  } else {
    init();
  }

  document.addEventListener(
    'app:live-updated',
    init
  );
})();
