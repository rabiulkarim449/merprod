<style>
    .lp-title { text-align: center; color: #0066ff; font-weight: 700; font-size: 1.3rem; margin: .25rem 0 .5rem; }
    .lp-meta { display: flex; justify-content: space-between; font-weight: 700; font-style: italic; font-size: 14px; padding: 0 4px 2px; }
    .lp-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-family: Arial, sans-serif; color: #000; }
    .lp-table th, .lp-table td { border: 1.5px solid #222; padding: 4px 6px; vertical-align: middle; }
    .lp-table thead th { background: #d9e1f2; text-align: center; font-size: 14px; line-height: 1.15; }
    .lp-table .lp-line { font-size: 16px; font-weight: 700; background: #fff; white-space: nowrap; }
    .lp-table .lp-name { font-size: 16px; font-weight: 700; line-height: 1.2; }
    .lp-table .lp-name small { display: block; font-size: 11px; font-weight: 600; color: #6b7280; }
    .lp-table .lp-photo { text-align: center; padding: 3px; height: 112px; }
    .lp-table .lp-photo img { max-width: 100%; height: 104px; object-fit: cover; border-radius: 2px; }
    .lp-table .lp-nophoto { display: inline-flex; align-items: center; justify-content: center; width: 70px; height: 86px; background: #eef1f4; color: #b0b8c1; font-size: 40px; border-radius: 2px; }
    .lp-table .lp-num { text-align: right; font-size: 24px; font-weight: 800; white-space: nowrap; }
    .lp-table .lp-perf { text-align: center; font-size: 15px; font-weight: 700; line-height: 1.2; }
    .lp-table .lp-zone { text-align: center; font-size: 18px; font-weight: 800; letter-spacing: .5px; }
    .lp-table .lp-zone-green { background: #22a34a; color: #fff; }
    .lp-table .lp-zone-yellow { background: #facc15; color: #111; }
    .lp-table .lp-zone-red { background: #f26464; color: #fff; }
    .lp-table tfoot th, .lp-table tfoot td { background: #fff; font-weight: 800; }
    .lp-table tfoot .lp-num { font-size: 20px; }
    .lp-table tr.lp-idle td, .lp-table tr.lp-idle th { color: #8a939c; }
    .lp-table .lp-line small { display: block; font-size: 11px; font-weight: 600; color: #6b7280; }
    .lp-table .lp-remarks { font-size: 13px; }
    .lp-table .lp-remark-day { font-size: 12px; line-height: 1.25; }
    .lp-meta small { font-weight: 600; color: #52606d; }
    /* Day-wise (a date range): rows = days, columns = lines; each cell output / target and % in its zone colour. */
    .lp-days-title { font-weight: 800; font-size: 15px; margin: 18px 0 4px; color: #173449; }
    .lp-days { width: 100%; border-collapse: collapse; font-family: Arial, sans-serif; font-size: 12px; }
    .lp-days th, .lp-days td { border: 1px solid #444; padding: 3px 5px; text-align: center; white-space: nowrap; }
    .lp-days thead th { background: #d9e1f2; font-size: 12.5px; }
    .lp-days tbody th { text-align: left; background: #f6f8fa; }
    .lp-days td .lp-q { display: block; font-size: 11px; color: #333; }
    .lp-days td .lp-p { font-weight: 800; font-size: 13px; }
    .lp-days td.lp-zone-green { background: #dcfce7; } .lp-days td.lp-zone-green .lp-p { color: #15803d; }
    .lp-days td.lp-zone-yellow { background: #fef9c3; } .lp-days td.lp-zone-yellow .lp-p { color: #854d0e; }
    .lp-days td.lp-zone-red { background: #fee2e2; } .lp-days td.lp-zone-red .lp-p { color: #b91c1c; }
    .lp-days tfoot th, .lp-days tfoot td { font-weight: 800; background: #eef2f6; }
    #lpFull.lp-fs-on .lp-days-wrap { display: none; }
    .lp-table .lp-input { width: 100%; border: 1px dashed #c3ccd5; background: #fffdf5; font-size: 13px; resize: vertical; padding: 2px 4px; }
    .lp-table .lp-input:focus { outline: 1px solid #0066ff; background: #fff; }
    .lp-table .lp-remarks-text { display: none; }
    .lp-sign { display: flex; justify-content: space-between; margin-top: 60px; gap: 40px; }
    .lp-sign div { flex: 0 0 22%; border-top: 1px solid #333; text-align: center; padding-top: 3px; font-weight: 700; font-size: 13px; }

    /* Full screen (floor monitor) */
    .lp-fs-bar, .lp-fs-exit { display: none; }
    body.lp-fs-body { overflow: hidden; }
    #lpFull.lp-fs-on { position: fixed; inset: 0; z-index: 2147483000; background: #fff; display: flex; flex-direction: column; overflow: hidden; }
    #lpFull.lp-fs-on .lp-fs-bar { display: flex; justify-content: space-between; align-items: center; gap: 24px; padding: 8px 28px; border-bottom: 4px solid #173449; }
    #lpFull .lp-fs-brand { display: flex; align-items: center; gap: 14px; }
    #lpFull .lp-fs-brand img { max-height: 60px; max-width: 200px; object-fit: contain; }
    #lpFull .lp-fs-company { font-size: 30px; font-weight: 800; color: #173449; line-height: 1.1; }
    #lpFull .lp-fs-address { font-size: 14px; color: #52606d; }
    #lpFull .lp-fs-head { font-size: 30px; font-weight: 800; color: #0066ff; }
    #lpFull .lp-fs-clock { font-family: 'Courier New', monospace; font-size: 34px; font-weight: 700; color: #173449; }
    #lpFull.lp-fs-on .lp-fit-box { flex: 1 1 auto; overflow: hidden; padding: 10px 24px; min-height: 0; }
    #lpFull.lp-fs-on #lpFit { transform-origin: top left; }
    #lpFull.lp-fs-on .lp-title, #lpFull.lp-fs-on .lp-save-bar { display: none; }
    #lpFull.lp-fs-on .lp-input { display: none; }
    #lpFull.lp-fs-on .lp-remarks-text { display: inline; font-size: 16px; }
    #lpFull.lp-fs-on .lp-fs-exit { display: inline-flex; align-items: center; gap: 8px; position: absolute; right: 24px; bottom: 20px; z-index: 10; font-size: 18px; font-weight: 700;
        color: #fff; background: rgba(23, 52, 73, .92); border: 0; border-radius: 999px; padding: 10px 20px; cursor: pointer; opacity: 0; pointer-events: none; transition: opacity .3s; }
    #lpFull.lp-fs-on.lp-fs-awake .lp-fs-exit { opacity: 1; pointer-events: auto; }
    #lpFull.lp-fs-on:not(.lp-fs-awake) { cursor: none; }

    @media print {
        .lp-table * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lp-table thead th { font-size: 11px; }
        .lp-table .lp-line, .lp-table .lp-name { font-size: 12px; }
        .lp-table .lp-num { font-size: 16px; }
        .lp-table .lp-perf { font-size: 11px; }
        .lp-table .lp-zone { font-size: 13px; }
        .lp-table .lp-photo { height: 86px; }
        .lp-table .lp-photo img { height: 80px; }
        .lp-table tr, .lp-days tr { page-break-inside: avoid; }
        .lp-days, .lp-days * { -webkit-print-color-adjust: exact; print-color-adjust: exact; font-size: 9.5px; }
    }
</style>
