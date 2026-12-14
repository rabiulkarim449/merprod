{{-- opCard(row, opts): one operator's card (photo, ID, name, position, target / achievement / %, zone bar).
     opts: big (slideshow), title (card header, modal only), targetLabel, rank. --}}
<script>
    window.opCard = function (r, o) {
        o = o || {};
        var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
        var num = function (v) { return v == null ? '—' : Number(v).toLocaleString('en-US'); };
        var pct = r.pct == null ? '—' : (Math.round(r.pct) === r.pct ? r.pct : r.pct.toFixed(1)) + '%';
        var zones = { green: 'Green Zone', yellow: 'Yellow Zone', red: 'Red Zone' };
        var initial = '<span class="op-card-initial">' + esc((r.name || '?').charAt(0)) + '</span>';
        // A photo that does not load (file missing) shows the first letter instead.
        var photo = r.photo ? '<img src="' + esc(r.photo) + '" alt="" onerror="this.outerHTML=this.dataset.alt" data-alt="' + esc(initial) + '">' : initial;
        return '<div class="op-card' + (o.big ? ' op-card-big' : '') + ' op-card-' + (r.zone || 'none') + '">'
            + (o.title ? '<div class="op-card-head"><div class="op-card-company">' + esc(@json(general()->title ?? '')) + '</div><div class="op-card-title">' + esc(o.title) + '</div></div>' : '')
            + '<div class="op-card-top"><div class="op-card-photo">' + photo + (o.rank ? '<span class="op-card-rank">#' + o.rank + '</span>' : '') + '</div>'
            + '<div class="op-card-info">'
            + '<div class="op-k">ID</div><div class="op-v op-v-id">' + esc(r.code) + '</div>'
            + '<div class="op-k">Name</div><div class="op-v op-v-name">' + esc(r.name) + '</div>'
            + '<div class="op-k">Position</div><div class="op-v">' + esc(r.position || '—') + '</div>'
            + (r.line ? '<div class="op-k">Line</div><div class="op-v">' + esc(r.line) + '</div>' : '')
            + '</div></div>'
            + '<div class="op-boxes">'
            + '<div class="op-box"><div class="op-box-k">' + esc(o.targetLabel || 'Target') + '</div><div class="op-box-v">' + num(r.target) + '</div></div>'
            + '<div class="op-box"><div class="op-box-k">Achievement</div><div class="op-box-v">' + num(r.output) + '</div></div>'
            + '<div class="op-box"><div class="op-box-k">Achievement %</div><div class="op-box-v">' + pct + '</div></div>'
            + '</div>'
            + '<div class="op-remark"><div class="op-k">Remark</div><div class="op-remark-v">' + (r.zone ? zones[r.zone] : 'No target') + '</div>'
            + '<div class="op-bar op-bar-' + (r.zone || 'none') + '"></div></div>'
            + '</div>';
    };
</script>
