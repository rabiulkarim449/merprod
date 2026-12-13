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
    /* Full screen = TV layout (55" TV, 1920 × 1080): branded bar + the line panels side by side, read-only. */
    .hb-fs-bar, .hb-tv { display: none; }
    body.hb-fs-body { overflow: hidden; }
    #hbFull.hb-fs-on { position: fixed; inset: 0; z-index: 2000; background: #eef2f6; overflow: hidden; display: flex; flex-direction: column; font-family: Arial, Helvetica, sans-serif; }
    #hbFull.hb-fs-on .hb-sheet-title, #hbFull.hb-fs-on #hbForm { display: none; }
    #hbFull.hb-fs-on .hb-fs-bar { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 24px; flex: 0 0 auto;
        background: #173449; color: #fff; padding: 8px 32px; box-shadow: 0 2px 6px rgba(0, 0, 0, .25); }
    #hbFull .hb-fs-brand { display: flex; align-items: center; gap: 16px; min-width: 0; }
    #hbFull .hb-fs-logo { flex: 0 0 auto; background: #fff; border-radius: 8px; padding: 4px 10px; display: flex; align-items: center; height: 76px; }
    #hbFull .hb-fs-logo img { max-height: 68px; max-width: 230px; object-fit: contain; }
    #hbFull .hb-fs-brand > div { min-width: 0; overflow: hidden; }
    #hbFull .hb-fs-company { font-size: 36px; font-weight: 800; line-height: 1.1; white-space: nowrap; }
    #hbFull .hb-fs-address { max-width: 400px; font-size: 18px; color: #c9d6e2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #hbFull .hb-fs-title { min-width: 0; overflow: hidden; text-overflow: ellipsis; font-size: 32px; font-weight: 800; color: #ffd166; text-align: center; white-space: nowrap; }
    #hbFull .hb-fs-right { display: flex; align-items: center; justify-content: flex-end; gap: 20px; }
    #hbFull .hb-fs-when { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1; }
    #hbFull .hb-fs-clock { font-family: 'Courier New', monospace; font-size: 36px; font-weight: 700; color: #ffd166; }
    #hbFull .hb-fs-date { font-size: 20px; font-weight: 600; }
    #hbFull .hb-fs-exit { font-size: 16px; }
    #hbFull.hb-fs-on .hb-fit-box { flex: 1 1 auto; overflow: hidden; padding: 12px 28px 16px; min-height: 0; }
    #hbFull.hb-fs-on #hbFit { transform-origin: top left; }
    #hbFull.hb-fs-on .hb-tv { display: grid; grid-template-columns: repeat(var(--tv-cols), minmax(0, 1fr)); gap: 20px; align-items: start; }

    .hb-tv .tv-panel { background: #fff; border: 2px solid #173449; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 8px rgba(23, 52, 73, .15); }
    .hb-tv .tv-head { display: flex; justify-content: space-between; align-items: center; background: #173449; color: #fff; padding: 4px 16px; }
    .hb-tv .tv-line { font-size: 44px; font-weight: 800; letter-spacing: .5px; }
    .hb-tv .tv-ach { display: flex; flex-direction: column; align-items: flex-end; line-height: 1; padding: 4px 14px; border-radius: 8px; background: #2c4a60; }
    .hb-tv .tv-ach-label { font-size: 14px; text-transform: uppercase; letter-spacing: 1px; opacity: .85; }
    .hb-tv .tv-ach-value { font-size: 40px; font-weight: 800; }
    .hb-tv .tv-ach-good { background: #15803d; }
    .hb-tv .tv-ach-mid { background: #b45309; }
    .hb-tv .tv-ach-bad { background: #b91c1c; }
    .hb-tv .tv-info { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; margin: 0; padding: 5px 16px; background: #fff5dc; border-bottom: 2px solid #173449; }
    .hb-tv .tv-info > div { display: flex; gap: 6px; align-items: baseline; min-width: 0; padding: 1px 0; }
    .hb-tv .tv-info dt { flex: 0 0 auto; font-size: 17px; font-weight: 600; color: #52606d; margin: 0; }
    .hb-tv .tv-info dt::after { content: ':'; }
    .hb-tv .tv-info dd { flex: 1 1 auto; min-width: 0; font-size: 22px; font-weight: 700; color: #111; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb-tv .tv-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .hb-tv .tv-table th, .hb-tv .tv-table td { border: 1px solid #b8c4ce; text-align: center; vertical-align: middle; padding: 0 1px; white-space: nowrap; overflow: hidden; }
    .hb-tv .tv-table thead th { background: #173449; color: #fff; font-size: 19px; font-weight: 700; line-height: 1.05; padding: 4px 0; }
    .hb-tv .tv-table tbody tr { height: 62px; }
    .hb-tv .tv-table tbody tr.tv-idle { height: 34px; }
    .hb-tv .tv-table tbody tr.tv-idle .tv-slot { font-size: 17px; }
    .hb-tv .tv-table tbody tr.tv-idle .tv-slot small { display: inline; margin-left: 4px; }
    .hb-tv .tv-table tbody td { font-size: 31px; font-weight: 700; color: #111; letter-spacing: -.5px; }
    .hb-tv .tv-table tbody tr:nth-child(even) td { background: #fbfcfd; }
    .hb-tv .tv-table td.tv-calc { background: #eaf2f6 !important; }
    .hb-tv .tv-table td.tv-out { font-weight: 800; }
    .hb-tv .tv-table .tv-slot { background: #fff5dc; font-size: 24px; font-weight: 700; color: #173449; }
    .hb-tv .tv-table .tv-slot small { display: block; font-size: 12px; line-height: 1; font-weight: 700; color: #6c757d; }
    .hb-tv .tv-table tr.tv-ot .tv-slot { background: #f1f3f5; }
    .hb-tv .tv-table tr.tv-now td, .hb-tv .tv-table tr.tv-now th { box-shadow: inset 0 3px 0 #f59e0b, inset 0 -3px 0 #f59e0b; }
    .hb-tv .tv-table tr.tv-now .tv-slot { background: #f59e0b; color: #fff; }
    .hb-tv .tv-table tfoot th, .hb-tv .tv-table tfoot td { background: #173449; color: #fff; font-size: 31px; font-weight: 800; height: 58px; }
    .hb-tv .tv-table tfoot th { font-size: 18px; text-transform: uppercase; padding: 0 2px; }
    .hb-tv .tv-table tfoot .tv-target { text-align: right; padding-right: 14px; font-size: 22px; font-weight: 600; }
    .hb-tv .tv-table tfoot .tv-target strong { font-size: 32px; color: #ffd166; }
    .hb-tv .tv-table tfoot .tv-neg { color: #fca5a5; }
    .hb-tv .tv-table tfoot .tv-pos { color: #86efac; }
    .hb-tv .tv-table tbody td.tv-neg { color: #c81e1e; font-weight: 800; }
    .hb-tv .tv-table tbody td.tv-pos { color: #15803d; font-weight: 800; }
    .hb-tv .tv-info > div.tv-wide { grid-column: 1 / -1; }
    .hb-tv .tv-notes { list-style: none; margin: 0; padding: 6px 18px 8px; font-size: 18px; line-height: 1.35; background: #fffdf5; border-top: 1px solid #b8c4ce; }
    .hb-tv .tv-notes strong { color: #173449; margin-right: 6px; }
    .hb-tv .tv-notes .tv-owner { color: #52606d; }
    .hb-tv .tv-empty { font-size: 28px; color: #52606d; text-align: center; padding: 60px 0; grid-column: 1 / -1; }
    /* Smaller screens (desktop monitors): the bar shrinks; the panels are scaled to fit by fitSheet(). */
    @media (max-width: 1700px) {
        #hbFull .hb-fs-company { font-size: 24px; }
        #hbFull .hb-fs-address { font-size: 14px; }
        #hbFull .hb-fs-title { font-size: 26px; }
        #hbFull .hb-fs-clock { font-size: 28px; }
        #hbFull .hb-fs-date { font-size: 16px; }
        #hbFull .hb-fs-logo { height: 52px; }
        #hbFull .hb-fs-logo img { max-height: 44px; max-width: 130px; }
        #hbFull.hb-fs-on .hb-fs-bar { padding: 8px 20px; gap: 16px; }
        #hbFull.hb-fs-on .hb-fit-box { padding: 12px 20px 14px; }
    }
    @media (max-width: 1400px) {
        #hbFull .hb-fs-company { font-size: 20px; }
        #hbFull .hb-fs-address { display: none; }
        #hbFull .hb-fs-title { font-size: 22px; }
        #hbFull .hb-fs-clock { font-size: 24px; }
    }
    @media print {
        .hb-table { font-size: 9px; page-break-inside: avoid; margin-bottom: 6px; }
        .hb-table .hb-info th, .hb-table .hb-info td.hb-val { font-size: 10px; }
        .hb-table .hb-head th { font-size: 8.5px; }
        .hb-table th, .hb-table td { padding: 1px 3px; }
        .hb-table * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
