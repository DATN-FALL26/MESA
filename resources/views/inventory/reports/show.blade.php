@extends('layouts.auth')

@section('title', $data['meta']['title'] . ' - Báo cáo kho - MESA Operations')
@section('heading', 'Báo cáo kho')

@section('content')
    @php
        $f = $data['filters'];
        $toneWord = ['ok' => 'Ổn định', 'warn' => 'Chú ý', 'bad' => 'Khẩn', 'info' => ''];
        $from = \Carbon\Carbon::parse($f['from']);
        $to = \Carbon\Carbon::parse($f['to']);
    @endphp

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Fira+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        .rpt { --ink:#0f172a; --ink-2:#334155; --ink-3:#64748b; --rule:#dfe3e8; --paper:#ffffff; --bg:#f6f7f9;
               --ok:#047857; --warn:#b45309; --bad:#b91c1c; --accent:#059669;
               font-family:'Fira Sans',system-ui,sans-serif; color:var(--ink); font-size:13px; }
        .rpt * { box-sizing:border-box; }
        .rpt .mono { font-family:'Fira Code',ui-monospace,monospace; font-variant-numeric:tabular-nums; }
        .rpt .eyebrow { font-size:10.5px; letter-spacing:.09em; text-transform:uppercase; color:var(--ink-3); font-weight:600; }

        .rpt-head { display:flex; flex-wrap:wrap; gap:16px; justify-content:space-between; align-items:flex-end;
                    padding-bottom:16px; border-bottom:2px solid var(--ink); }
        .rpt-head h1 { font-size:26px; line-height:1.15; font-weight:700; letter-spacing:-.01em; margin:6px 0 4px; }
        .rpt-head .code { font-family:'Fira Code',monospace; font-weight:600; color:var(--accent); margin-right:8px; }
        .rpt-head .q { color:var(--ink-2); font-size:14px; max-width:62ch; }
        .rpt-stamp { text-align:right; font-size:11px; color:var(--ink-3); line-height:1.6; }
        .rpt-stamp b { color:var(--ink); font-weight:500; }

        .btn { display:inline-flex; align-items:center; gap:6px; height:36px; padding:0 12px; font:500 12px 'Fira Sans',sans-serif;
               border:1px solid var(--ink-2); background:var(--paper); color:var(--ink); border-radius:2px; cursor:pointer;
               transition:background .15s, color .15s; }
        .btn:hover { background:var(--ink); color:#fff; }
        .btn.primary { background:var(--ink); color:#fff; }
        .btn.primary:hover { background:var(--accent); border-color:var(--accent); }
        .btn svg { width:15px; height:15px; }
        .rpt a:focus-visible, .rpt button:focus-visible, .rpt input:focus-visible, .rpt select:focus-visible { outline:2px solid var(--accent); outline-offset:2px; }

        .tabs { display:flex; flex-wrap:wrap; gap:2px; margin-top:14px; border-bottom:1px solid var(--rule); }
        .tabs a { padding:9px 12px; font:500 13px 'Fira Sans',sans-serif; color:var(--ink-3); border-bottom:2px solid transparent; margin-bottom:-1px; text-decoration:none; }
        .tabs a:hover { color:var(--ink); }
        .tabs a.on { color:var(--ink); border-color:var(--accent); font-weight:600; }
        .tabs .more-tabs { position:relative; margin-left:auto; }
        .tabs .more-tabs > summary { list-style:none; cursor:pointer; padding:9px 12px; font:500 12px 'Fira Sans',sans-serif; color:var(--ink-3); user-select:none; }
        .tabs .more-tabs > summary::-webkit-details-marker { display:none; }
        .tabs .more-tabs > summary:hover, .tabs .more-tabs[open] > summary { color:var(--ink); }
        .tabs .more-menu { position:absolute; right:0; top:100%; z-index:20; min-width:190px; background:var(--paper); border:1px solid var(--rule); box-shadow:0 8px 24px rgba(15,23,42,.08); padding:4px 0; }
        .tabs .more-menu a { display:block; border:0; margin:0; padding:8px 14px; font-size:12.5px; color:var(--ink-2); }
        .tabs .more-menu a:hover { background:#f4f8f6; color:var(--ink); }
        .tabs .more-menu a.on { color:var(--accent); font-weight:600; }

        .filters { display:flex; flex-wrap:wrap; gap:0; margin-top:16px; border:1px solid var(--rule); background:var(--paper); }
        .filters label { flex:1 1 150px; padding:8px 12px; border-right:1px solid var(--rule); display:block; }
        .filters label span { display:block; }
        .filters select, .filters input { width:100%; border:0; background:transparent; font:500 13px 'Fira Sans',sans-serif; padding:2px 0; color:var(--ink); }
        .filters button { flex:0 0 auto; border:0; background:var(--ink); color:#fff; padding:0 22px; font:600 12px 'Fira Sans',sans-serif; cursor:pointer; min-height:48px; transition:background .15s; }
        .filters button:hover { background:var(--accent); }

        .band { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); margin-top:20px; background:var(--paper); border:1px solid var(--rule); }
        .band .k { padding:14px 16px 14px; border-left:1px solid var(--rule); border-top:3px solid var(--ink-2); position:relative; min-width:0; }
        .band .k:first-child { border-left:0; }
        .band .k.ok { border-top-color:var(--ok); } .band .k.warn { border-top-color:var(--warn); } .band .k.bad { border-top-color:var(--bad); }
        .band .v { font:600 21px/1.25 'Fira Code',monospace; letter-spacing:-.02em; margin:6px 0 4px; overflow-wrap:anywhere; }
        .band .s { font-size:11.5px; color:var(--ink-3); line-height:1.4; }
        .band .tag { position:absolute; top:12px; right:12px; font-size:10px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; }
        .k.ok .tag { color:var(--ok); } .k.warn .tag { color:var(--warn); } .k.bad .tag { color:var(--bad); }

        .todo { margin-top:16px; border-left:3px solid var(--warn); background:#fffaf0; padding:10px 16px; }
        .todo ol { margin:6px 0 0; padding-left:20px; color:var(--ink-2); line-height:1.6; }

        .grid2 { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; margin-top:20px; }
        .grid2.cols3 { grid-template-columns:repeat(3,minmax(0,1fr)); }
        .fig { background:var(--paper); border:1px solid var(--rule); padding:14px 16px 12px; min-width:0; }
        .fig.wide { grid-column:1 / -1; }
        .fig h3 { display:flex; gap:10px; align-items:baseline; margin:0 0 10px; font-size:13px; font-weight:600; }
        .fig h3 em { font:500 11px 'Fira Code',monospace; color:var(--ink-3); font-style:normal; }
        @media (max-width:900px){ .grid2, .grid2.cols3 { grid-template-columns:1fr; } .rpt-stamp { text-align:left; } }

        .sheet { margin-top:20px; background:var(--paper); border:1px solid var(--rule); }
        .sheet-top { display:flex; flex-wrap:wrap; gap:10px; justify-content:space-between; align-items:center; padding:12px 16px; border-bottom:1px solid var(--rule); }
        .sheet-top h2 { margin:0; font-size:15px; font-weight:600; }
        .sheet-top h2 small { font:400 11px 'Fira Code',monospace; color:var(--ink-3); margin-left:8px; }
        .tools { display:flex; align-items:center; gap:14px; }
        .tools label.chk { display:flex; align-items:center; gap:6px; font-size:12px; color:var(--ink-2); cursor:pointer; }
        .tools input[type=search] { height:32px; width:200px; border:1px solid var(--rule); padding:0 10px; font:13px 'Fira Sans',sans-serif; border-radius:2px; }
        .scroll { overflow:auto; max-height:640px; }
        table.tbl { width:100%; border-collapse:collapse; font-size:12.5px; }
        .tbl th { position:sticky; top:0; background:#eef0f3; text-align:left; font:600 10.5px 'Fira Sans',sans-serif; letter-spacing:.07em; text-transform:uppercase;
                  color:var(--ink-2); padding:9px 12px; white-space:nowrap; border-bottom:1px solid var(--ink-3); cursor:pointer; user-select:none; }
        .tbl th.r, .tbl td.r { text-align:right; }
        .tbl th .ar { color:#aab2bd; margin-left:4px; font-size:9px; }
        .tbl th.sorted .ar { color:var(--accent); }
        .tbl td { padding:8px 12px; white-space:nowrap; border-bottom:1px solid #edf0f3; }
        .tbl td.n { font-family:'Fira Code',monospace; font-variant-numeric:tabular-nums; font-size:12px; }
        .tbl tbody tr { transition:background .12s; }
        .tbl tbody tr:hover { background:#f4f8f6; }
        .tbl tr.r-bad td:first-child { box-shadow:inset 3px 0 0 var(--bad); }
        .tbl tr.r-warn td:first-child { box-shadow:inset 3px 0 0 var(--warn); }
        .tbl tr.r-ok td:first-child { box-shadow:inset 3px 0 0 transparent; }
        .st { display:inline-flex; align-items:center; gap:6px; font-weight:500; font-size:12px; }
        .st i { width:8px; height:8px; display:inline-block; background:var(--ink-3); }
        .st-ok { color:var(--ok); } .st-ok i { background:var(--ok); }
        .st-warn { color:var(--warn); } .st-warn i { background:var(--warn); transform:rotate(45deg); }
        .st-bad { color:var(--bad); font-weight:600; } .st-bad i { background:var(--bad); border-radius:50%; }
        .st-info { color:var(--ink-2); }
        .dash { color:#b7bec8; }
        .empty { padding:36px; text-align:center; color:var(--ink-3); }

        @media (prefers-reduced-motion: reduce) { .rpt * { transition:none !important; } }
        @media print {
            aside, nav, header, .no-print { display:none !important; }
            .scroll { max-height:none; overflow:visible; }
            .rpt { font-size:11px; }
        }
    </style>

    <div class="rpt" id="report-page">
        <header class="rpt-head">
            <div>
                <span class="eyebrow" style="display:block">{{ $data['meta']['group'] }}</span>
                <h1 style="margin-top:2px">{{ $data['meta']['title'] }}</h1>
            </div>
            <div style="display:flex; flex-direction:column; gap:10px; align-items:flex-end">
                <div class="rpt-stamp mono">
                    <div>KỲ <b>{{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</b></div>
                    <div>LẬP <b>{{ $data['generated_at'] }}</b></div>
                </div>
                <div class="no-print" style="display:flex; gap:8px">
                    <button type="button" class="btn" id="btn-csv">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0-4-4m4 4 4-4M4 19h16"/></svg>
                        Xuất CSV
                    </button>
                    <button type="button" class="btn primary" onclick="window.print()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4v-7h16v7h-2M7 14h10v7H7z"/></svg>
                        In / PDF
                    </button>
                </div>
            </div>
        </header>

        @php
            $coreTabs = collect($catalog)->where('core', true);
            $extraTabs = collect($catalog)->where('core', false);
            $isExtraActive = $extraTabs->has($data['key']);
        @endphp
        <nav class="tabs no-print" aria-label="Chọn báo cáo">
            @foreach ($coreTabs as $k => $c)
                <a href="{{ route('inventory.reports.show', array_merge(['report' => $k], request()->query())) }}" title="{{ $c['title'] }}"
                    class="{{ $k === $data['key'] ? 'on' : '' }}" @if ($k === $data['key']) aria-current="page" @endif>{{ $c['short'] }}</a>
            @endforeach
            @if ($isExtraActive)
                @php $activeExtra = $extraTabs[$data['key']]; @endphp
                <a href="{{ route('inventory.reports.show', array_merge(['report' => $data['key']], request()->query())) }}" title="{{ $activeExtra['title'] }}" class="on" aria-current="page">{{ $activeExtra['short'] }}</a>
            @endif
            @if ($extraTabs->isNotEmpty())
                <details class="more-tabs">
                    <summary>Mở rộng ▾</summary>
                    <div class="more-menu">
                        @foreach ($extraTabs as $k => $c)
                            <a href="{{ route('inventory.reports.show', array_merge(['report' => $k], request()->query())) }}" title="{{ $c['title'] }}" class="{{ $k === $data['key'] ? 'on' : '' }}">{{ $c['short'] }}</a>
                        @endforeach
                    </div>
                </details>
            @endif
        </nav>

        <form method="GET" class="filters no-print">
            <label><span class="eyebrow">Chi nhánh</span>
                <select name="branch_id">
                    <option value="">Tất cả chi nhánh</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" @selected((int) $f['branch_id'] === $b->id)>{{ $b->name }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="eyebrow">Kho</span>
                <select name="warehouse_id">
                    <option value="">Tất cả kho</option>
                    @foreach ($warehouses as $w)
                        <option value="{{ $w->id }}" @selected((int) $f['warehouse_id'] === $w->id)>{{ $w->branch?->name ? '[' . $w->branch->name . '] ' : '' }}{{ $w->name }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="eyebrow">Từ ngày</span><input type="date" name="from" value="{{ $f['from'] }}"></label>
            <label><span class="eyebrow">Đến ngày</span><input type="date" name="to" value="{{ $f['to'] }}"></label>
            <button type="submit">Xem báo cáo</button>
        </form>

        @if ($data['kpis'])
            <section class="band" aria-label="Chỉ số chính">
                @foreach ($data['kpis'] as $k)
                    <div class="k {{ $k['tone'] }}">
                        @if ($toneWord[$k['tone']])<span class="tag">{{ $toneWord[$k['tone']] }}</span>@endif
                        <div class="eyebrow" style="padding-right:56px">{{ $k['label'] }}</div>
                        <div class="v">{{ $k['value'] }}</div>
                        @if ($k['sub'])<div class="s">{{ $k['sub'] }}</div>@endif
                    </div>
                @endforeach
            </section>
        @endif

        @if (!empty($data['note']))
            <div style="margin-top:16px; border-left:3px solid var(--accent); background:#f4f8f6; padding:10px 16px; color:var(--ink-2); font-size:12.5px;">
                {{ $data['note'] }}
            </div>
        @endif

        @if ($data['actions'])
            <section class="todo">
                <div class="eyebrow" style="color:var(--warn)">Việc cần làm</div>
                <ol>@foreach ($data['actions'] as $a)<li>{{ $a }}</li>@endforeach</ol>
            </section>
        @endif

        @if ($data['charts'])
            @php
                $hasThirds = collect($data['charts'])->contains(fn ($c) => !empty($c['opts']['third']));
            @endphp
            <section class="grid2 {{ $hasThirds ? 'cols3' : '' }}">
                @foreach ($data['charts'] as $i => $c)
                    <figure class="fig {{ ($c['opts']['span'] ?? 1) === 2 ? 'wide' : '' }}" style="margin:0">
                        <h3><em>H{{ $i + 1 }}</em>{{ $c['title'] }}</h3>
                        <div style="position:relative; height:{{ ($c['opts']['span'] ?? 1) === 2 ? 300 : 270 }}px">
                            <canvas id="chart-{{ $c['id'] }}" role="img" aria-label="{{ $c['title'] }}"></canvas>
                        </div>
                    </figure>
                @endforeach
            </section>
        @endif

        @if ($data['columns'])
            <section class="sheet">
                <div class="sheet-top">
                    <h2>{{ $data['table_title'] ?? 'Chi tiết' }}<small id="row-count"></small></h2>
                    <div class="tools no-print">
                        <label class="chk"><input type="checkbox" id="only-alert"> Chỉ dòng cần chú ý</label>
                        <input type="search" id="tbl-search" placeholder="Tìm trong bảng" aria-label="Tìm trong bảng">
                    </div>
                </div>
                <div class="scroll">
                    <table class="tbl" id="report-table">
                        <thead><tr id="tbl-head"></tr></thead>
                        <tbody id="tbl-body"></tbody>
                    </table>
                </div>
                <div id="tbl-empty" class="empty" hidden>Không có dòng nào khớp bộ lọc hiện tại.</div>
            </section>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    @php
        $payload = ['charts' => $data['charts'], 'columns' => $data['columns'], 'rows' => $data['rows'], 'key' => $data['key']];
    @endphp
    <script>
        (function () {
            var REPORT = @json($payload);

            var nf = function (v, d) { return Number(v).toLocaleString('vi-VN', { minimumFractionDigits: d, maximumFractionDigits: d }); };
            var fmt = {
                vnd: function (v) { return nf(Math.round(v), 0) + ' ₫'; },
                pct: function (v) { return nf(v, 1) + '%'; },
                num: function (v) { return nf(v, v % 1 === 0 ? 0 : 2); }
            };
            // Bảng màu hạn chế: ardoise + xanh kho + hổ phách + đỏ gạch
            var COLORS = { indigo: '#334155', emerald: '#059669', rose: '#b91c1c', amber: '#d97706', orange: '#c2410c', sky: '#0e7490', slate: '#94a3b8', violet: '#6d5ba3', teal: '#0f766e' };
            var PALETTE = ['#334155', '#059669', '#d97706', '#b91c1c', '#0e7490', '#6d5ba3', '#c2410c', '#0f766e', '#94a3b8'];
            var col = function (c) { return COLORS[c] || c; };

            if (window.Chart) {
                Chart.defaults.font.family = "'Fira Sans', system-ui, sans-serif";
                Chart.defaults.font.size = 11;
                Chart.defaults.color = '#475569';
                Chart.defaults.borderColor = '#e5e8ec';
                REPORT.charts.forEach(function (c) {
                    var el = document.getElementById('chart-' + c.id);
                    if (!el) return;
                    var unit = fmt[c.opts.unit || 'num'];
                    var isPie = c.type === 'doughnut', isScatter = c.type === 'scatter', isRadar = c.type === 'radar';

                    var datasets = c.datasets.map(function (d, i) {
                        var base = d.color || PALETTE[i % PALETTE.length];
                        var colour = Array.isArray(base) ? base.map(col) : (isPie ? PALETTE : col(base));
                        var one = Array.isArray(colour) ? colour[0] : colour;
                        var ds = { label: d.label, data: d.data };
                        if (d.type) ds.type = d.type;
                        if (d.yAxisID) ds.yAxisID = d.yAxisID;
                        if (isPie) { ds.backgroundColor = colour; ds.borderWidth = 2; ds.borderColor = '#fff'; }
                        else if (c.type === 'line' || d.type === 'line') { ds.borderColor = one; ds.backgroundColor = one + '1a'; ds.tension = .25; ds.borderWidth = 2; ds.fill = d.type !== 'line'; ds.pointRadius = 2; }
                        else if (isRadar) { ds.borderColor = colour; ds.backgroundColor = colour + '22'; }
                        else if (isScatter) { ds.backgroundColor = colour; ds.pointRadius = 5; }
                        else { ds.backgroundColor = colour; ds.borderRadius = 1; ds.maxBarThickness = 38; }
                        return ds;
                    });

                    var horizontal = !!c.opts.horizontal;
                    var scales = {};
                    if (!isPie && !isRadar) {
                        var valAxis = { beginAtZero: true, grid: { color: '#edf0f3' }, ticks: { callback: function (v) { return unit(v); } } };
                        if (isScatter) {
                            scales = { x: { title: { display: true, text: c.opts.xlabel || '' } }, y: { title: { display: true, text: c.opts.ylabel || '' }, ticks: { callback: function (v) { return unit(v); } } } };
                        } else if (horizontal) {
                            scales = { x: valAxis, y: { grid: { display: false }, ticks: { autoSkip: false } } };
                        } else {
                            scales = { y: valAxis, x: { grid: { display: false }, ticks: { autoSkip: false, maxRotation: 50 } } };
                            if (c.opts.secondary) scales.y1 = { position: 'right', min: 0, max: 100, grid: { drawOnChartArea: false }, ticks: { callback: function (v) { return v + '%'; } } };
                        }
                    }

                    new Chart(el, {
                        type: c.type,
                        data: { labels: c.labels, datasets: datasets },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            indexAxis: horizontal ? 'y' : 'x',
                            scales: scales,
                            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 350 },
                            plugins: {
                                legend: { display: datasets.length > 1 || isPie || isRadar, position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: false } },
                                tooltip: { backgroundColor: '#0f172a', cornerRadius: 2, padding: 10, callbacks: {
                                    label: function (ctx) {
                                        var raw = ctx.raw, name = ctx.dataset.label || '';
                                        if (isScatter) return (raw.name || name) + ': ' + fmt.num(raw.x) + ' · ' + fmt.pct(raw.y);
                                        if (Array.isArray(raw)) return name + ': ' + unit(raw[1] - raw[0]) + '  (' + unit(raw[0]) + ' → ' + unit(raw[1]) + ')';
                                        var v = horizontal ? ctx.parsed.x : (isPie || isRadar ? (ctx.parsed.r !== undefined ? ctx.parsed.r : ctx.parsed) : ctx.parsed.y);
                                        var u = (ctx.dataset.yAxisID === 'y1') ? fmt.pct : unit;
                                        return name + ': ' + u(v);
                                    }
                                } }
                            },
                            onClick: function (e, els, chart) {
                                if (!els.length || isScatter) return;
                                var label = chart.data.labels[els[0].index];
                                var s = document.getElementById('tbl-search');
                                if (s && label) { s.value = label; s.dispatchEvent(new Event('input')); s.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
                            }
                        }
                    });
                });
            }

            var head = document.getElementById('tbl-head');
            if (!head) return;
            var body = document.getElementById('tbl-body');
            var cols = REPORT.columns, rows = REPORT.rows.slice();
            var sortKey = null, sortDir = 1;
            var esc = function (s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;'); };
            var isNum = function (c) { return ['num', 'money', 'pct'].indexOf(c.type) !== -1; };

            var cell = function (c, r) {
                var v = r[c.key];
                if (v === null || v === undefined || v === '') return '<span class="dash">—</span>';
                switch (c.type) {
                    case 'money': return nf(Math.round(v), 0) + ' ₫';
                    case 'pct': return nf(v, 1) + '%';
                    case 'num': return nf(v, c.dec === undefined ? 2 : c.dec);
                    case 'date': var d = String(v).slice(0, 10).split('-'); return d.length === 3 ? d[2] + '/' + d[1] + '/' + d[0] : esc(v);
                    case 'badge': return '<span class="st st-' + (r[c.key + '_tone'] || 'info') + '"><i></i>' + esc(v) + '</span>';
                    default: return esc(v);
                }
            };
            var rowTone = function (r) { var t = null; cols.forEach(function (c) { if (c.type === 'badge') t = r[c.key + '_tone']; }); return t; };

            head.innerHTML = cols.map(function (c, i) {
                return '<th data-i="' + i + '" class="' + (isNum(c) ? 'r' : '') + '" scope="col" tabindex="0">' + esc(c.label) + '<span class="ar">↕</span></th>';
            }).join('');

            var render = function () {
                var q = (document.getElementById('tbl-search').value || '').toLowerCase().trim();
                var only = document.getElementById('only-alert').checked;
                var list = rows.filter(function (r) {
                    if (only && ['bad', 'warn'].indexOf(rowTone(r)) === -1) return false;
                    if (!q) return true;
                    return cols.some(function (c) { return String(r[c.key] == null ? '' : r[c.key]).toLowerCase().indexOf(q) !== -1; });
                });
                if (sortKey) list.sort(function (a, b) {
                    var x = a[sortKey], y = b[sortKey];
                    if (typeof x === 'number' && typeof y === 'number') return (x - y) * sortDir;
                    return String(x == null ? '' : x).localeCompare(String(y == null ? '' : y), 'vi') * sortDir;
                });
                body.innerHTML = list.map(function (r) {
                    return '<tr class="r-' + (rowTone(r) || 'ok') + '">' + cols.map(function (c) {
                        return '<td class="' + (isNum(c) ? 'r n' : '') + '">' + cell(c, r) + '</td>';
                    }).join('') + '</tr>';
                }).join('');
                document.getElementById('tbl-empty').hidden = list.length > 0;
                document.getElementById('row-count').textContent = list.length + ' / ' + rows.length + ' dòng';
                Array.prototype.forEach.call(head.children, function (th, i) {
                    var on = cols[i].key === sortKey;
                    th.classList.toggle('sorted', on);
                    th.setAttribute('aria-sort', on ? (sortDir === 1 ? 'ascending' : 'descending') : 'none');
                    th.querySelector('.ar').textContent = on ? (sortDir === 1 ? '▲' : '▼') : '↕';
                });
            };

            var sortBy = function (th) {
                var k = cols[th.dataset.i].key;
                sortDir = (sortKey === k) ? -sortDir : 1; sortKey = k; render();
            };
            head.addEventListener('click', function (e) { var th = e.target.closest('th'); if (th) sortBy(th); });
            head.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.closest('th')) { e.preventDefault(); sortBy(e.target.closest('th')); } });
            document.getElementById('tbl-search').addEventListener('input', render);
            document.getElementById('only-alert').addEventListener('change', render);

            document.getElementById('btn-csv').addEventListener('click', function () {
                var q = function (s) { s = String(s == null ? '' : s); return /[",\n;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
                var lines = [cols.map(function (c) { return q(c.label); }).join(',')];
                rows.forEach(function (r) { lines.push(cols.map(function (c) { return q(r[c.key]); }).join(',')); });
                var blob = new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
                var a = document.createElement('a'); a.href = URL.createObjectURL(blob);
                a.download = 'bao-cao-kho-' + REPORT.key + '-' + new Date().toISOString().slice(0, 10) + '.csv'; a.click();
            });

            render();
        })();
    </script>
@endpush
