
/*
 * Energy & Utility DSS — Hybrid v2
 * Period Picker — Modern & Pro
 * Uses real statistics from PHP.
 */

(function () {
    'use strict';

    // Song ngữ: App.tr (app.js) - tiếng Việt dùng chữ gốc
    function tr(key, vi, params) {
        return window.App && window.App.tr ? window.App.tr(key, vi, params) : vi;
    }

    function start() {
        var root = document.querySelector(
            '[data-period-picker]'
        );

        if (!root || root.dataset.hvpReady === '1') {
            return;
        }

        root.dataset.hvpReady = '1';

        var source = document.getElementById(
            'hv-pick-data'
        );

        if (!source) return;

        var data;

        try {
            data = JSON.parse(source.textContent);
        } catch (_) {
            return;
        }

        var ns = 'http://www.w3.org/2000/svg';

        var fmt = function (value) {
            return new Intl.NumberFormat('vi-VN', {
                maximumFractionDigits: 1
            }).format(value);
        };

        function svgNode(tag, attributes, content) {
            var node = document.createElementNS(ns, tag);

            Object.keys(attributes || {}).forEach(
                function (key) {
                    node.setAttribute(
                        key,
                        String(attributes[key])
                    );
                }
            );

            if (content !== undefined) {
                node.textContent = content;
            }

            return node;
        }

        function empty(node, label) {
            var paragraph = document.createElement('p');

            paragraph.className = 'hv-pick-empty';
            paragraph.textContent = label;

            node.replaceChildren(paragraph);
        }

        /* DAILY ENTRY CHART */

        function timeline(node) {
            var rows = Array.isArray(data.daily)
                ? data.daily.filter(function (record) {
                    return /^\d{4}-\d{2}-\d{2}$/.test(
                        record.day
                    )
                    && Number.isFinite(
                        Number(record.count)
                    )
                    && Number(record.count) >= 0;
                })
                : [];

            if (!rows.length) {
                empty(
                    node,
                    tr('js.pp_no_records', 'Chưa có bản ghi chỉ số nào để vẽ biểu đồ.')
                );
                return;
            }

            var W = 940;
            var H = 250;
            var L = 47;
            var R = 52;
            var T = 20;
            var B = 44;

            var base = H - B;
            var plotH = base - T;
            var plotW = W - L - R;

            var maxDaily = Math.max(
                1,
                ...rows.map(function (record) {
                    return Number(record.count);
                })
            );

            var grand = rows.reduce(
                function (sum, record) {
                    return sum + Number(record.count);
                },
                0
            );

            var accumulated = 0;
            var points = [];

            var svg = svgNode('svg', {
                viewBox: '0 0 ' + W + ' ' + H,
                role: 'img',
                'aria-label':
                    tr('js.pp_chart_aria', 'Số bản ghi được tạo theo ngày và lũy kế')
            });

            /* Y AXIS */

            for (var j = 0; j <= 4; j++) {
                var y = T + j * plotH / 4;

                svg.appendChild(svgNode('line', {
                    x1: L,
                    y1: y,
                    x2: W - R,
                    y2: y,
                    stroke: '#e6eff8',
                    'stroke-width': 1
                }));

                svg.appendChild(svgNode(
                    'text',
                    {
                        x: L - 8,
                        y: y + 4,
                        'text-anchor': 'end',
                        fill: '#829ab4',
                        'font-size': 11
                    },
                    fmt(maxDaily * (4 - j) / 4)
                ));

                svg.appendChild(svgNode(
                    'text',
                    {
                        x: W - R + 9,
                        y: y + 4,
                        fill: '#0e9c7a',
                        'font-size': 11
                    },
                    fmt(grand * (4 - j) / 4)
                ));
            }

            /* DAILY BARS */

            var step = plotW / rows.length;

            var barWidth = Math.min(
                32,
                Math.max(5, step * .5)
            );

            rows.forEach(function (record, index) {
                var count = Number(record.count);

                var x = L + (index + .5) * step;

                var y = base
                    - (count / maxDaily) * plotH;

                accumulated += count;

                var rect = svgNode('rect', {
                    x: x - barWidth / 2,
                    y: y,
                    width: barWidth,
                    height: Math.max(0, base - y),
                    rx: 3,
                    fill: '#4da3ea'
                });

                rect.appendChild(svgNode(
                    'title',
                    {},
                    tr('js.pp_new_records', ':day: :n bản ghi mới', { day: record.day, n: fmt(count) })
                ));

                svg.appendChild(rect);

                points.push({
                    x: x,
                    y: base
                        - (accumulated / grand) * plotH,
                    value: accumulated,
                    day: record.day
                });

                var labelStep = Math.max(
                    1,
                    Math.ceil(rows.length / 8)
                );

                if (
                    index % labelStep === 0
                    || index === rows.length - 1
                ) {
                    svg.appendChild(svgNode(
                        'text',
                        {
                            x: x,
                            y: H - 14,
                            fill: '#7e94ae',
                            'text-anchor': 'middle',
                            'font-size': 10
                        },
                        record.day.slice(8, 10)
                        + '/'
                        + record.day.slice(5, 7)
                    ));
                }
            });

            /* CUMULATIVE LINE */

            svg.appendChild(svgNode('polyline', {
                points: points.map(function (point) {
                    return point.x + ',' + point.y;
                }).join(' '),
                fill: 'none',
                stroke: '#12a880',
                'stroke-width': 3,
                'stroke-linecap': 'round',
                'stroke-linejoin': 'round'
            }));

            points.forEach(function (point) {
                var circle = svgNode('circle', {
                    cx: point.x,
                    cy: point.y,
                    r: 3.7,
                    fill: '#fff',
                    stroke: '#10a681',
                    'stroke-width': 2
                });

                circle.appendChild(svgNode(
                    'title',
                    {},
                    tr('js.pp_cumulative', ':day: lũy kế :n bản ghi', { day: point.day, n: fmt(point.value) })
                ));

                svg.appendChild(circle);
            });

            node.replaceChildren(svg);
        }

        /* DONUT CHART */

        function donut(node, legend) {
            var raw = Array.isArray(data.segments)
                ? data.segments
                : [];

            var items = raw.map(function (value) {
                return {
                    label: String(value.label || ''),
                    value: Math.max(
                        0,
                        Number(value.value) || 0
                    ),
                    color: String(
                        value.color || '#287bd0'
                    )
                };
            });

            var total = items.reduce(
                function (sum, item) {
                    return sum + item.value;
                },
                0
            );

            legend.replaceChildren();

            if (!total) {
                empty(
                    node,
                    tr('js.pp_no_meters', 'Chưa có công tơ trong kỳ này.')
                );
                return;
            }

            var svg = svgNode('svg', {
                viewBox: '0 0 200 200',
                role: 'img',
                'aria-label':
                    tr('js.pp_donut_aria', 'Phân bố :n công tơ', { n: fmt(total) })
            });

            svg.appendChild(svgNode('circle', {
                cx: 100,
                cy: 100,
                r: 72,
                fill: 'none',
                stroke: '#eaf0f7',
                'stroke-width': 20
            }));

            var circumference = 2 * Math.PI * 72;
            var offset = 0;

            items.forEach(function (item) {
                if (item.value) {
                    var length =
                        item.value / total * circumference;

                    var arc = svgNode('circle', {
                        cx: 100,
                        cy: 100,
                        r: 72,
                        fill: 'none',
                        stroke: item.color,
                        'stroke-width': 20,
                        'stroke-dasharray':
                            length
                            + ' '
                            + (circumference - length),
                        'stroke-dashoffset': -offset,
                        transform:
                            'rotate(-90 100 100)'
                    });

                    arc.appendChild(svgNode(
                        'title',
                        {},
                        item.label + ': ' + fmt(item.value)
                    ));

                    svg.appendChild(arc);
                    offset += length;
                }

                var line = document.createElement('div');
                var dot = document.createElement('i');
                var name = document.createElement('span');
                var value = document.createElement('strong');

                dot.style.background = item.color;
                name.textContent = item.label;
                value.textContent = fmt(item.value);

                line.append(dot, name, value);
                legend.appendChild(line);
            });

            var done = items.length
                ? items[0].value
                : 0;

            svg.appendChild(svgNode(
                'text',
                {
                    x: 100,
                    y: 96,
                    'text-anchor': 'middle',
                    'font-size': 27,
                    'font-weight': 800,
                    fill: '#17345b'
                },
                fmt(done / total * 100).replace('.', ',')
                    + '%'
            ));

            svg.appendChild(svgNode(
                'text',
                {
                    x: 100,
                    y: 114,
                    'text-anchor': 'middle',
                    'font-size': 10,
                    fill: '#8298b0'
                },
                tr('js.pp_recorded', 'đã ghi, không cần xử lý')
            ));

            node.replaceChildren(svg);
        }

        /* INITIALIZE */

        var chart = root.querySelector(
            '[data-pick-timeline]'
        );

        if (chart) {
            timeline(chart);
        }

        var ring = root.querySelector(
            '[data-pick-donut]'
        );

        var legend = root.querySelector(
            '[data-pick-legend]'
        );

        if (ring && legend) {
            donut(ring, legend);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            start
        );
    } else {
        start();
    }

    document.addEventListener(
        'app:live-updated',
        start
    );
})();
