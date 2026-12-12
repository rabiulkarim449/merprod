<style>
    .hb-sheet-title { text-align: center; color: #0066ff; font-weight: 700; font-size: 1.15rem; margin: .25rem 0 .5rem; }
    .hb-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 1.25rem; font-family: Arial, sans-serif; font-size: 12px; color: #000; }
    .hb-table th, .hb-table td { border: 1px solid #333; padding: 3px 4px; vertical-align: middle; overflow: hidden; }
    .hb-table .hb-info th { background: #fff; font-size: 13px; text-align: left; white-space: nowrap; }
    .hb-table .hb-info td.hb-val { background: #fff5dc; font-weight: 600; font-size: 13px; }
    .hb-table .hb-head th { background: #173449; color: #fff; text-align: center; font-size: 11px; line-height: 1.15; }
    .hb-table td.hb-in { background: #fff5dc; }
    .hb-table td.hb-calc { background: #eaf2f6; }
    .hb-table .hb-total th, .hb-table .hb-total td { background: #eaf2f6; font-weight: 700; }
    .hb-table .hb-big { font-size: 13px; }
    .hb-table .hb-neg { color: #b91c1c; font-weight: 700; }
    .hb-table .hb-pos { color: #15803d; font-weight: 700; }
    .hb-table .hb-low { color: #b91c1c; font-weight: 700; }
    .hb-table .hb-ot-tag { font-size: 9px; background: #6c757d; color: #fff; border-radius: 3px; padding: 0 3px; margin-left: 4px; }
    .hb-table .hb-input { width: 100%; border: 0; background: transparent; padding: 0 2px; font-size: 12px; height: 20px; }
    .hb-table .hb-input:focus { outline: 1px solid #0066ff; background: #fff; }
    .hb-table input[type=number]::-webkit-inner-spin-button { opacity: .4; }
    /* Full screen */
    .hb-fs-bar { display: none; }
    #hbFull.hb-fs-on { position: fixed; inset: 0; z-index: 2000; background: #fff; overflow: hidden; display: flex; flex-direction: column; }
    #hbFull.hb-fs-on .hb-fs-bar { display: flex; flex: 0 0 auto; justify-content: space-between; align-items: center; background: #173449; color: #fff; padding: 6px 16px; }
    #hbFull.hb-fs-on .hb-fit-box { flex: 1 1 auto; overflow: hidden; padding: 6px 10px; min-height: 0; }
    #hbFull.hb-fs-on #hbFit { transform-origin: top left; }
    #hbFull.hb-fs-on .hb-table { margin-bottom: 8px; }
    #hbFull .hb-fs-company { font-weight: 700; font-size: 1.1rem; }
    #hbFull .hb-fs-right { display: flex; align-items: center; gap: 14px; }
    #hbFull .hb-fs-date { font-weight: 600; }
    #hbFull .hb-fs-clock { font-family: monospace; font-size: 1.15rem; font-weight: 700; color: #ffd166; }
    #hbFull.hb-fs-on .hb-sheet-title { font-size: 1.5rem; }
    #hbFull.hb-fs-on .hb-table { font-size: 14px; }
    #hbFull.hb-fs-on .hb-table .hb-info th, #hbFull.hb-fs-on .hb-table .hb-info td.hb-val { font-size: 15px; }
    #hbFull.hb-fs-on .hb-table .hb-head th { font-size: 13px; }
    #hbFull.hb-fs-on .hb-table .hb-input { font-size: 14px; height: 22px; }
    #hbFull.hb-fs-on .table-responsive { overflow: visible; }
    body.hb-fs-body { overflow: hidden; }
    #hbFull.hb-fs-on .hb-save-bar { display: none !important; }
    @media print {
        .hb-table { font-size: 9px; page-break-inside: avoid; margin-bottom: 6px; }
        .hb-table .hb-info th, .hb-table .hb-info td.hb-val { font-size: 10px; }
        .hb-table .hb-head th { font-size: 8.5px; }
        .hb-table th, .hb-table td { padding: 1px 3px; }
        .hb-table * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
