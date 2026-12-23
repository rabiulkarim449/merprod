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
    #hbFull.hb-fs-on { position: fixed; inset: 0; z-index: 2147483000; background: #eef2f6; overflow: hidden; display: flex; flex-direction: column; font-family: Arial, Helvetica, sans-serif; }
    #hbFull.hb-fs-on .hb-sheet-title, #hbFull.hb-fs-on #hbForm { display: none; }
    #hbFull.hb-fs-on .hb-fs-bar { position: relative; display: flex; justify-content: space-between; align-items: center; gap: 24px; flex: 0 0 auto;
        background: #fff; color: #173449; padding: 8px 32px; border-bottom: 4px solid #173449; box-shadow: 0 2px 8px rgba(23, 52, 73, .18); }
    #hbFull .hb-fs-brand { display: flex; align-items: center; gap: 16px; min-width: 0; }
    #hbFull .hb-fs-logo { flex: 0 0 auto; background: #fff; border-radius: 0; padding: 4px 10px 4px 0; display: flex; align-items: center; height: 76px; }
    #hbFull .hb-fs-logo img { max-height: 68px; max-width: 230px; object-fit: contain; }
    #hbFull .hb-fs-brand > div { min-width: 0; }
    #hbFull .hb-fs-company { font-size: 36px; font-weight: 800; color: #173449; line-height: 1.1; white-space: nowrap; }
    #hbFull .hb-fs-address { font-size: 15px; color: #52606d; white-space: nowrap; }
    #hbFull .hb-fs-title { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); pointer-events: none; font-size: 28px; font-weight: 800; color: #173449; text-align: center; white-space: nowrap; }
    #hbFull .hb-fs-right { display: flex; align-items: center; justify-content: flex-end; gap: 20px; }
    #hbFull .hb-fs-when { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1; }
    #hbFull .hb-fs-clock { font-family: 'Courier New', monospace; font-size: 36px; font-weight: 700; color: #173449; }
    #hbFull .hb-fs-date { font-size: 20px; font-weight: 600; color: #52606d; }
    .hb-fs-exit { display: none; }
    /* Full Screen button's floor menu (only when there is more than one floor). */
    .hb-fs-pick { position: relative; display: inline-block; }
    .hb-fs-menu { display: none; position: absolute; right: 0; top: calc(100% + 4px); z-index: 1050; min-width: 150px; background: #fff;
        border: 1px solid #d0d7de; border-radius: 8px; box-shadow: 0 6px 18px rgba(0, 0, 0, .15); padding: 4px 0; }
    .hb-fs-menu.open { display: block; }
    .hb-fs-menu button { display: block; width: 100%; text-align: left; border: 0; background: none; padding: 7px 14px; font-size: 14px; color: #173449; }
    .hb-fs-menu button:hover { background: #eef3f8; }
    #hbFull.hb-fs-on .hb-fs-exit { display: inline-flex; align-items: center; gap: 8px; position: absolute; right: 24px; bottom: 20px; z-index: 10;
        font-size: 18px; font-weight: 700; color: #fff; background: rgba(23, 52, 73, .92); border: 0; border-radius: 999px; padding: 10px 20px;
        box-shadow: 0 4px 14px rgba(0, 0, 0, .3); cursor: pointer; opacity: 0; pointer-events: none; transition: opacity .3s; }
    #hbFull.hb-fs-on.hb-fs-awake .hb-fs-exit { opacity: 1; pointer-events: auto; }
    #hbFull.hb-fs-on .hb-fs-exit:hover { background: #b91c1c; }
    #hbFull.hb-fs-on:not(.hb-fs-awake) { cursor: none; }
    #hbFull.hb-fs-on .hb-fit-box { flex: 1 1 auto; overflow: hidden; padding: 12px 28px 16px; min-height: 0; }
    #hbFull.hb-fs-on #hbFit { transform-origin: top left; }
    #hbFull.hb-fs-on .hb-tv { display: grid; grid-template-columns: repeat(var(--tv-cols), minmax(0, 1fr)); gap: 20px; align-items: stretch; }

    .hb-tv .tv-panel { display: flex; flex-direction: column; background: #fff; border: 2px solid #173449; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 8px rgba(23, 52, 73, .15); }
    .hb-tv .tv-head { display: flex; justify-content: space-between; align-items: center; background: #173449; color: #fff; padding: 4px 16px; }
    .hb-tv .tv-line { font-size: 44px; font-weight: 800; letter-spacing: .5px; }
    .hb-tv .tv-ach { display: flex; flex-direction: column; align-items: flex-end; line-height: 1; padding: 4px 14px; border-radius: 8px; background: #2c4a60; }
    .hb-tv .tv-ach-label { font-size: 14px; text-transform: uppercase; letter-spacing: 1px; opacity: .85; }
    .hb-tv .tv-ach-value { font-size: 40px; font-weight: 800; }
    .hb-tv .tv-ach { transition: background-color .4s; }
    .hb-tv .tv-ach-good { background: #15803d; }
    .hb-tv .tv-ach-near { background: #65a30d; }
    .hb-tv .tv-ach-mid { background: #d97706; }
    .hb-tv .tv-ach-bad { background: #b91c1c; }
    /* Line info: buyer + PO on top, then a spec grid (label over value) with hairline dividers. */
    .hb-tv .tv-info { padding: 8px 12px 10px; background: #f4f7fa; border-bottom: 2px solid #173449; }
    .hb-tv .tv-k { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: #6b7a89; line-height: 1.25; white-space: nowrap; }
    .hb-tv .tv-info-top { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; padding: 0 4px 7px; }
    .hb-tv .tv-buyer { flex: 1 1 auto; min-width: 0; font-size: 24px; font-weight: 800; color: #173449; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-transform: uppercase; letter-spacing: .4px; }
    .hb-tv .tv-po { flex: 0 1 auto; min-width: 0; text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb-tv .tv-po .tv-k { display: inline; margin-right: 6px; }
    .hb-tv .tv-po strong { font-size: 19px; font-weight: 800; color: #111; }
    .hb-tv .tv-po em { font-style: normal; font-size: 13px; font-weight: 600; color: #6b7a89; margin-left: 6px; }
    .hb-tv .tv-specs { display: grid; grid-template-columns: 1fr 1fr 1fr; background: #fff; border: 1px solid #d5dee6; border-radius: 6px; overflow: hidden; }
    .hb-tv .tv-specs > div { min-width: 0; padding: 4px 10px 5px; border-right: 1px solid #e3e9ef; border-bottom: 1px solid #e3e9ef; }
    .hb-tv .tv-specs > div:nth-child(3n), .hb-tv .tv-specs > div.tv-span-1 { border-right: 0; }
    .hb-tv .tv-specs > div:nth-last-child(-n+2) { border-bottom: 0; }
    .hb-tv .tv-specs > div.tv-span-2 { grid-column: span 2; }
    .hb-tv .tv-specs strong { display: block; font-size: 18px; font-weight: 700; color: #111; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb-tv .tv-specs strong.tv-long { font-size: 14px; line-height: 1.15; white-space: normal; word-break: break-word; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
    .hb-tv .tv-specs strong small { font-size: 14px; font-weight: 600; color: #6b7a89; }
    .hb-tv .tv-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .hb-tv .tv-table th, .hb-tv .tv-table td { border: 1px solid #b8c4ce; text-align: center; vertical-align: middle; padding: 0 1px; white-space: nowrap; overflow: hidden; }
    .hb-tv .tv-table thead th { background: #173449; color: #fff; font-size: 16px; font-weight: 700; line-height: 1.05; padding: 4px 0; }
    .hb-tv .tv-table tbody tr { height: 62px; }
    .hb-tv .tv-table tbody tr.tv-idle { height: 34px; }
    .hb-tv .tv-table tbody tr.tv-idle .tv-slot { font-size: 17px; }
    .hb-tv .tv-table tbody tr.tv-idle .tv-slot small { display: inline; margin-left: 4px; }
    .hb-tv .tv-table tbody td { font-size: 23px; font-weight: 700; color: #111; letter-spacing: -.5px; }
    .hb-tv .tv-table tbody tr:nth-child(even) td { background: #fbfcfd; }
    .hb-tv .tv-table td.tv-calc { background: #eaf2f6 !important; }
    .hb-tv .tv-table td.tv-out { font-weight: 800; }
    .hb-tv .tv-table .tv-slot { background: #fff5dc; font-size: 19px; font-weight: 700; color: #173449; }
    .hb-tv .tv-table .tv-slot small { display: block; font-size: 12px; line-height: 1; font-weight: 700; color: #6c757d; }
    .hb-tv .tv-table tr.tv-ot .tv-slot { background: #f1f3f5; }
    .hb-tv .tv-table tr.tv-now td, .hb-tv .tv-table tr.tv-now th { box-shadow: inset 0 3px 0 #f59e0b, inset 0 -3px 0 #f59e0b; }
    .hb-tv .tv-table tr.tv-now .tv-slot { background: #f59e0b; color: #fff; }
    .hb-tv .tv-table tfoot th, .hb-tv .tv-table tfoot td { background: #173449; color: #fff; font-size: 24px; font-weight: 800; height: 58px; }
    .hb-tv .tv-table tfoot th { font-size: 18px; text-transform: uppercase; padding: 0 2px; }
    .hb-tv .tv-table tfoot .tv-target { text-align: right; padding-right: 14px; font-size: 19px; font-weight: 600; }
    .hb-tv .tv-table tfoot .tv-target strong { font-size: 25px; color: #ffd166; }
    .hb-tv .tv-table tfoot .tv-neg { color: #fca5a5; }
    .hb-tv .tv-table tfoot .tv-pos { color: #86efac; }
    .hb-tv .tv-table tbody td.tv-neg { color: #c81e1e; font-weight: 800; font-size: 21px; }
    /* An hour ticked Layout on the Hourly Output. */
    /* Under the output figure (or alone): small, blue, never red. */
    .hb-tv .tv-table .tv-layout { display: block; color: #3730a3; font-size: .6em; font-weight: 800; line-height: 1.1; white-space: nowrap; }
    /* The style laid out now, in the panel's Style field. */
    .hb-tv .tv-specs strong small.tv-style-layout { color: #3730a3; font-size: 14px; font-weight: 800; white-space: nowrap; }
    .hb-tv .tv-table tbody td.tv-pos { color: #15803d; font-weight: 800; }
    .hb-tv .tv-notes-box { flex: 1 1 auto; background: #fffdf5; }
    /* Recovery actions under the hour table: Hour | Recovery action | Owner / due */
    .hb-tv .tv-notes { width: 100%; border-collapse: collapse; table-layout: fixed; background: #fffdf5; }
    .hb-tv .tv-notes th { background: #e8edf2; color: #52606d; font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px; text-align: left; padding: 3px 10px; border-bottom: 1px solid #d5dee6; }
    .hb-tv .tv-notes td { font-size: 17px; color: #111; padding: 3px 10px; border-bottom: 1px solid #eef1f4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb-tv .tv-notes tr:last-child td { border-bottom: 0; }
    .hb-tv .tv-notes .tv-note-hour { font-weight: 800; color: #173449; }
    .hb-tv .tv-notes .tv-note-owner { color: #52606d; font-weight: 600; }
    .hb-tv .tv-notes tr.tv-note-line td { background: #fff3d6; font-weight: 700; }
    .hb-table .hb-line-note th, .hb-table .hb-line-note td { background: #fff5dc; }
    .hb-tv .tv-empty { font-size: 28px; color: #52606d; text-align: center; padding: 60px 0; grid-column: 1 / -1; }
    /* Smaller screens (desktop monitors): the bar shrinks; the panels are scaled to fit by fitSheet(). */
    @media (max-width: 1700px) {
        #hbFull .hb-fs-company { font-size: 24px; }
        #hbFull .hb-fs-address { font-size: 13px; }
        #hbFull .hb-fs-title { font-size: 24px; }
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
