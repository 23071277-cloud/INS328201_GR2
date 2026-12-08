/* Energy AI Assistant – client: stream SSE, render văn bản / KPI / bảng / biểu đồ / nguồn. */
(function () {
  'use strict';
  var panel = document.getElementById('eaPanel');
  if (!panel) return;
  var launch = document.getElementById('eaLaunch');
  var log = document.getElementById('eaLog');
  var empty = document.getElementById('eaEmpty');
  var form = document.getElementById('eaForm');
  var input = document.getElementById('eaText');
  var send = document.getElementById('eaSend');
  var rel = function (u) { try { var x = new URL(u, location.href); return x.pathname + x.search; } catch (e) { return u; } };
  var urls = { chat: rel(panel.dataset.chat), history: rel(panel.dataset.history), reset: rel(panel.dataset.reset) };
  var csrf = panel.dataset.csrf;
  var appBase = urls.chat.replace(/\/assistant\/chat$/, '');
  var busy = null, loaded = false, lastQuestion = '';
  var nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });

  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } }

  // ---------------------------------------------------------------- mở / đóng
  function open() {
    panel.hidden = false;
    requestAnimationFrame(function () { panel.classList.add('is-open'); });
    document.body.classList.add('ea-docked');
    launch.setAttribute('aria-expanded', 'true');
    store('ea.open', '1');
    if (!loaded) loadHistory();
    setTimeout(function () { input.focus(); }, 180);
  }
  function close() {
    panel.classList.remove('is-open');
    document.body.classList.remove('ea-docked');
    launch.setAttribute('aria-expanded', 'false');
    store('ea.open', '0');
    setTimeout(function () { if (!panel.classList.contains('is-open')) panel.hidden = true; }, 240);
  }
  launch.addEventListener('click', open);
  document.getElementById('eaClose').addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (e.altKey && (e.key === 'a' || e.key === 'A')) { e.preventDefault(); panel.classList.contains('is-open') ? close() : open(); }
    if (e.key === 'Escape' && panel.classList.contains('is-open')) close();
  });
  if (store('ea.open') === '1') open();

  document.getElementById('eaNew').addEventListener('click', function () {
    if (busy) busy.abort();
    var fd = new FormData(); fd.append('csrf_token', csrf);
    fetch(urls.reset, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
    Array.prototype.slice.call(log.querySelectorAll('.ea-msg')).forEach(function (n) { n.remove(); });
    empty.hidden = false; input.focus();
  });
  log.addEventListener('click', function (e) {
    var chip = e.target.closest('[data-ask]');
    if (chip) { input.value = chip.dataset.ask; submit(); }
  });

  // ---------------------------------------------------------------- nhập liệu
  input.addEventListener('input', autosize);
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); submit(); } });
  form.addEventListener('submit', function (e) { e.preventDefault(); if (busy) { busy.abort(); return; } submit(); });
  function autosize() { input.style.height = 'auto'; input.style.height = Math.min(130, input.scrollHeight) + 'px'; }

  function loadHistory() {
    loaded = true;
    fetch(urls.history, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : { turns: [] }; })
      .then(function (d) {
        (d.turns || []).forEach(function (t) {
          if (t.role === 'user') userMsg(t.text);
          else {
            var m = aiMsg();
            m.setText(t.text || '', false);
            (t.blocks || []).forEach(m.block);
            if (t.sources && t.sources.length) m.sources(t.sources);
          }
        });
        scroll();
      }).catch(function () {});
  }

  // ---------------------------------------------------------------- gửi + stream
  function submit() {
    var q = input.value.trim();
    if (!q || busy) return;
    lastQuestion = q;
    input.value = ''; autosize();
    userMsg(q);
    var m = aiMsg();
    m.thinking();
    var ctrl = new AbortController(); busy = ctrl;
    send.classList.add('is-stop'); send.setAttribute('aria-label', 'Dừng');
    var fd = new FormData(); fd.append('csrf_token', csrf); fd.append('message', q);
    var raw = '', gotDone = false;

    fetch(urls.chat, { method: 'POST', body: fd, credentials: 'same-origin', signal: ctrl.signal, headers: { Accept: 'text/event-stream' } })
      .then(function (res) {
        if (!res.ok || !res.body) throw new Error(res.status === 403 ? 'Phiên làm việc hết hạn hoặc không có quyền. Tải lại trang.' : 'Máy chủ trả lỗi ' + res.status + '.');
        var reader = res.body.getReader(), dec = new TextDecoder(), buf = '';
        function pump() {
          return reader.read().then(function (r) {
            if (r.done) return;
            buf += dec.decode(r.value, { stream: true });
            var i;
            while ((i = buf.indexOf('\n\n')) >= 0) { handle(buf.slice(0, i)); buf = buf.slice(i + 2); }
            return pump();
          });
        }
        return pump();
      })
      .then(function () { if (!gotDone) m.done(); })
      .catch(function (err) {
        if (err.name === 'AbortError') { m.setText(raw + (raw ? '\n\n' : '') + '_Đã dừng._', false); m.done(); return; }
        m.error(err.message || 'Mất kết nối.');
      })
      .finally(function () { busy = null; send.classList.remove('is-stop'); send.setAttribute('aria-label', 'Gửi'); });

    function handle(chunk) {
      var ev = 'message', data = '';
      chunk.split('\n').forEach(function (l) {
        if (l.indexOf('event:') === 0) ev = l.slice(6).trim();
        else if (l.indexOf('data:') === 0) data += l.slice(5).trim();
      });
      if (!data) return;
      var d; try { d = JSON.parse(data); } catch (e) { return; }
      switch (ev) {
        case 'status': m.thinking(d.phase); break;
        case 'tool': m.step(d); break;
        case 'text': raw += d.delta || ''; m.setText(raw, true); break;
        case 'block': m.block(d); break;
        case 'sources': m.sources(d.items || []); break;
        case 'warning': m.warn(d.message, d.values); break;
        case 'error': m.error(d.message); gotDone = true; break;
        case 'done': gotDone = true; m.setText(raw, false); m.done(d); break;
      }
      scroll();
    }
  }

  // ---------------------------------------------------------------- render
  function userMsg(text) {
    empty.hidden = true;
    var el = document.createElement('div');
    el.className = 'ea-msg ea-msg--user'; el.textContent = text;
    log.appendChild(el); scroll();
  }

  function aiMsg() {
    empty.hidden = true;
    var el = document.createElement('div'); el.className = 'ea-msg ea-msg--ai';
    var steps = document.createElement('div'); steps.className = 'ea-steps';
    var text = document.createElement('div'); text.className = 'ea-text';
    var blocks = document.createElement('div'); blocks.style.cssText = 'display:flex;flex-direction:column;gap:8px';
    el.appendChild(steps); el.appendChild(text); el.appendChild(blocks);
    log.appendChild(el);
    var pending = null, stepMap = {};
    var api = {
      thinking: function (phase) {
        if (!pending) { pending = chip(phase === 'composing' ? 'Đang tổng hợp' : 'Đang phân tích câu hỏi', 'is-run'); steps.appendChild(pending); }
        else pending.firstChild.nodeValue = phase === 'composing' ? 'Đang tổng hợp' : 'Đang phân tích câu hỏi';
      },
      step: function (d) {
        if (pending) { pending.remove(); pending = null; }
        var key = d.name + JSON.stringify(d.args || {});
        if (d.state === 'start') {
          var c = chip(d.label, 'is-run'); c.title = argsText(d.args); stepMap[key] = c; steps.appendChild(c);
          stepMap['last:' + d.name] = c;
        } else {
          var c2 = stepMap['last:' + d.name];
          if (c2) { c2.className = 'ea-step ' + (d.state === 'done' ? 'is-done' : 'is-err'); if (d.error) c2.title = d.error; }
        }
      },
      setText: function (raw, streaming) {
        if (pending && raw) { pending.remove(); pending = null; }
        text.innerHTML = md(raw);
        text.classList.toggle('ea-cursor', !!streaming);
      },
      block: function (b) { var n = renderBlock(b); if (n) blocks.appendChild(n); },
      sources: function (items) {
        var box = document.createElement('div'); box.className = 'ea-sources';
        box.innerHTML = '<span>Nguồn</span>';
        items.forEach(function (s) {
          var a = document.createElement('a'); a.className = 'ea-src'; a.href = safeUrl(s.url) || '#';
          a.innerHTML = '<svg viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>';
          a.appendChild(document.createTextNode(s.label));
          box.appendChild(a);
        });
        el.appendChild(box);
      },
      warn: function (msg, vals) {
        var w = document.createElement('div'); w.className = 'ea-warn';
        w.textContent = '⚠ ' + msg + (vals && vals.length ? ' (' + vals.slice(0, 5).join(', ') + ')' : '');
        el.appendChild(w);
      },
      error: function (msg) {
        if (pending) { pending.remove(); pending = null; }
        text.classList.remove('ea-cursor');
        var e = document.createElement('div'); e.className = 'ea-err';
        var s = document.createElement('span'); s.textContent = msg; e.appendChild(s);
        var b = document.createElement('button'); b.type = 'button'; b.textContent = 'Thử lại';
        b.addEventListener('click', function () { el.remove(); input.value = lastQuestion; submit(); });
        e.appendChild(b); el.appendChild(e);
      },
      done: function (d) {
        if (pending) { pending.remove(); pending = null; }
        text.classList.remove('ea-cursor');
        Array.prototype.slice.call(steps.querySelectorAll('.is-run')).forEach(function (c) { c.className = 'ea-step is-done'; });
        if (d && d.tool_calls !== undefined) {
          var meta = document.createElement('div'); meta.className = 'ea-meta';
          meta.textContent = d.tool_calls + ' truy vấn · ' + (d.tokens && d.tokens.total ? nf.format(d.tokens.total) + ' token' : '') + (d.forced_final ? ' · đã chạm giới hạn công cụ' : '');
          el.appendChild(meta);
        }
      }
    };
    return api;
  }

  function chip(label, cls) { var c = document.createElement('span'); c.className = 'ea-step ' + cls; c.appendChild(document.createTextNode(label)); return c; }
  function argsText(a) { return Object.keys(a || {}).map(function (k) { return k + ': ' + a[k]; }).join(' · '); }
  function scroll() { log.scrollTop = log.scrollHeight; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function safeUrl(u) {
    if (!u) return null;
    try { var x = new URL(u, location.href); if (x.origin !== location.origin && !/^\//.test(u)) { x = new URL(x.pathname + x.search, location.href); } return x.pathname + x.search + x.hash; } catch (e) { return null; }
  }

  // markdown rút gọn: in đậm, nghiêng, code, link nội bộ, danh sách, đoạn
  function inline(s) {
    s = esc(s);
    s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (_, t, u) { u = u.replace(/&amp;/g, '&'); if (!/^(\/|https?:\/\/)/i.test(u)) return t; if (appBase && u.charAt(0) === '/' && u.indexOf(appBase + '/') !== 0) u = appBase + u; var h = safeUrl(u); return h ? '<a href="' + esc(h) + '">' + t + '</a>' : t; });
    s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>').replace(/(^|[\s(])_([^_]+)_(?=[\s).,!?]|$)/g, '$1<em>$2</em>').replace(/`([^`]+)`/g, '<code>$1</code>');
    return s;
  }
  function md(raw) {
    var out = [], list = null;
    String(raw || '').split(/\n/).forEach(function (line) {
      var m = line.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
      if (m) { if (!list) { list = []; } list.push('<li>' + inline(m[1]) + '</li>'); return; }
      if (list) { out.push('<ul>' + list.join('') + '</ul>'); list = null; }
      var h = line.match(/^#{1,4}\s+(.*)$/);
      if (h) { out.push('<p><strong>' + inline(h[1]) + '</strong></p>'); return; }
      if (line.trim()) out.push('<p>' + inline(line) + '</p>');
    });
    if (list) out.push('<ul>' + list.join('') + '</ul>');
    return out.join('');
  }

  function renderBlock(b) {
    var box = document.createElement('section'); box.className = 'ea-block';
    var head = '<div class="ea-block__title"><span>' + esc(b.title || '') + '</span>' + (b.source && safeUrl(b.source.url) ? '<a href="' + esc(safeUrl(b.source.url)) + '">Mở trang ›</a>' : '') + '</div>';
    if (b.type === 'kpi') {
      box.innerHTML = head + '<div class="ea-kpis">' + (b.items || []).map(function (k) {
        var note = k.note || '', cls = /^\s*\+|tăng/i.test(note) ? 'up' : (/^\s*[-−]|giảm/i.test(note) ? 'down' : '');
        return '<div class="ea-kpi"><span title="' + esc(k.label) + '">' + esc(k.label) + '</span><b>' + nf.format(k.value) + (k.unit ? '<small>' + esc(k.unit) + '</small>' : '') + '</b>' + (note ? '<em class="' + cls + '">' + esc(note) + '</em>' : '') + '</div>';
      }).join('') + '</div>';
    } else if (b.type === 'table') {
      var rows = b.rows || [];
      var isNum = (b.columns || []).map(function (_, i) { return rows.length > 0 && rows.every(function (r) { return /^[\s+\-−]?[\d.,]+\s*(%|kWh|m³|đ)?$/.test(String(r[i] || '').trim()) || !String(r[i] || '').trim(); }); });
      box.innerHTML = head + '<div class="ea-table-wrap"><table class="ea-table"><thead><tr>' + (b.columns || []).map(function (c, i) { return '<th' + (isNum[i] ? ' style="text-align:right"' : '') + '>' + esc(c) + '</th>'; }).join('') + '</tr></thead><tbody>' +
        rows.map(function (r) { return '<tr>' + r.map(function (c, i) { return '<td' + (isNum[i] ? ' class="num"' : '') + '>' + esc(c) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody></table></div>';
    } else if (b.type === 'bar_chart') {
      box.innerHTML = head + '<div class="ea-chart">' + barChart(b.series || []) + '</div>' + legend(b.series);
    } else if (b.type === 'line_chart') {
      box.innerHTML = head + '<div class="ea-chart ea-chart--line">' + lineChart(b.series || []) + '</div>' + legend(b.series);
    } else return null;
    return box;
  }
  function legend(series) {
    if (!series || series.length < 2) return series && series[0] && series[0].unit ? '<div class="ea-legend">Đơn vị: ' + esc(series[0].unit) + '</div>' : '';
    return '<div class="ea-legend">' + series.map(function (s, i) { return '<span><i class="s' + i + '"></i>' + esc(s.name) + (s.unit ? ' (' + esc(s.unit) + ')' : '') + '</span>'; }).join('') + '</div>';
  }
  function short(v) { var a = Math.abs(v); return a >= 1e9 ? nf.format(v / 1e9) + ' tỷ' : a >= 1e6 ? nf.format(Math.round(v / 1e5) / 10) + ' tr' : a >= 1e4 ? nf.format(Math.round(v / 100) / 10) + 'k' : nf.format(v); }

  // thanh ngang: hợp với nhãn dài (mã căn) và xếp hạng; độ dài theo độ lớn, màu theo dấu
  function barChart(series) {
    var labels = [];
    series.forEach(function (s) { s.points.forEach(function (p) { if (labels.indexOf(p.label) < 0) labels.push(p.label); }); });
    labels = labels.slice(0, 15);
    var max = 0, hasNeg = false;
    series.forEach(function (s) { s.points.forEach(function (p) { if (p.value != null) { max = Math.max(max, Math.abs(p.value)); if (p.value < 0) hasNeg = true; } }); });
    max = max || 1;
    var multi = series.length > 1, W = 400, L = 84, R = 58, rowH = multi ? 12 * series.length + 8 : 22, H = labels.length * rowH + 4;
    var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">';
    labels.forEach(function (lab, i) {
      var y = i * rowH + 2;
      svg += '<text x="' + (L - 8) + '" y="' + (y + rowH / 2) + '" text-anchor="end" dominant-baseline="middle"><title>' + esc(lab) + '</title>' + esc(String(lab).length > 13 ? String(lab).slice(0, 12) + '…' : lab) + '</text>';
      series.forEach(function (s, si) {
        var p = s.points.filter(function (q) { return q.label === lab; })[0];
        if (!p || p.value == null) return;
        var bh = multi ? 10 : 14, by = y + (multi ? si * 12 + 4 : (rowH - bh) / 2);
        var w = Math.max(2, (W - L - R) * Math.abs(p.value) / max);
        var cls = 'bar s' + si + (!multi && hasNeg ? (p.value < 0 ? ' neg' : ' pos') : '');
        svg += '<rect class="' + cls + '" x="' + L + '" y="' + by + '" width="' + w + '" height="' + bh + '" rx="3"><title>' + esc(lab + ': ' + nf.format(p.value)) + '</title></rect>';
        svg += '<text class="v" x="' + (L + w + 5) + '" y="' + (by + bh / 2) + '" dominant-baseline="middle">' + (p.value > 0 && hasNeg ? '+' : '') + short(p.value) + '</text>';
      });
    });
    return svg + '</svg>';
  }

  function lineChart(series) {
    var labels = [];
    series.forEach(function (s) { s.points.forEach(function (p) { if (labels.indexOf(p.label) < 0) labels.push(p.label); }); });
    var vals = []; series.forEach(function (s) { s.points.forEach(function (p) { if (p.value != null) vals.push(p.value); }); });
    if (!vals.length) return '';
    var max = Math.max.apply(null, vals), min = Math.min.apply(null, vals), pad = (max - min) * 0.15 || Math.abs(max) * 0.1 || 1;
    var lo = Math.max(0, min - pad) === 0 && min >= 0 && min - pad < 0 ? 0 : min - pad, hi = max + pad;
    var W = 400, H = 170, L = 42, R = 22, T = 16, B = 24, n = Math.max(1, labels.length - 1);
    var X = function (i) { return L + (W - L - R) * (labels.length === 1 ? 0.5 : i / n); };
    var Y = function (v) { return T + (H - T - B) * (1 - (v - lo) / ((hi - lo) || 1)); };
    var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">';
    for (var g = 0; g <= 3; g++) { var gv = lo + (hi - lo) * g / 3, gy = Y(gv); svg += '<line class="grid" x1="' + L + '" x2="' + (W - R) + '" y1="' + gy + '" y2="' + gy + '"/><text x="' + (L - 5) + '" y="' + (gy + 3) + '" text-anchor="end">' + short(gv) + '</text>'; }
    var step = Math.ceil(labels.length / 8);
    labels.forEach(function (lab, i) { if (i % step === 0 || i === labels.length - 1) svg += '<text x="' + X(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(String(lab).slice(0, 8)) + '</text>'; });
    series.forEach(function (s, si) {
      var d = '', pen = false;
      labels.forEach(function (lab, i) {
        var p = s.points.filter(function (q) { return q.label === lab; })[0];
        if (!p || p.value == null) { pen = false; return; }
        d += (pen ? 'L' : 'M') + X(i).toFixed(1) + ' ' + Y(p.value).toFixed(1) + ' '; pen = true;
      });
      svg += '<path class="line s' + si + '" d="' + d + '"/>';
      s.points.forEach(function (p) {
        if (p.value == null) return; var i = labels.indexOf(p.label);
        svg += '<circle class="dot s' + si + '" cx="' + X(i) + '" cy="' + Y(p.value) + '" r="3.2"><title>' + esc(p.label + ': ' + nf.format(p.value)) + '</title></circle>';
        if (series.length === 1 && (labels.length <= 6 || p.value === max || p.value === min || i === labels.length - 1)) svg += '<text class="v" x="' + X(i) + '" y="' + (Y(p.value) - 7) + '" text-anchor="middle">' + short(p.value) + '</text>';
      });
    });
    return svg + '</svg>';
  }
})();
