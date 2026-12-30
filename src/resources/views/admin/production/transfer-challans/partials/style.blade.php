{{-- Transfer Challan paper (screen view and the two-copy print). --}}
<style>
    .tc-copy { font-family: Calibri, 'Segoe UI', Arial, sans-serif; color: #000; font-size: 10.5px; background: #fff; }
    .tc-company { text-align: center; font-family: 'Times New Roman', Times, serif; font-size: 19px; font-weight: 700; text-transform: uppercase; line-height: 1.1; }
    .tc-addr { text-align: center; font-family: 'Times New Roman', Times, serif; font-size: 11.5px; text-transform: uppercase; }
    .tc-head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 1.5px solid #000; padding: 3px 0 2px; margin-bottom: 4px; }
    .tc-date, .tc-no { width: 30%; font-size: 10.5px; }
    .tc-no { text-align: right; }
    .tc-title { display: flex; align-items: center; gap: 4px; }
    .tc-boxes { border-right: 1px solid #000; border-radius: 0 6px 6px 0; padding-right: 5px; font-size: 9.5px; line-height: 1.35; }
    .tc-box { display: inline-block; width: 10px; height: 10px; border: 1px solid #000; font-size: 9px; line-height: 9px; text-align: center; vertical-align: -1px; }
    .tc-brace { font-size: 10px; text-align: center; }
    .tc-out { display: inline-block; border: 1px solid #000; padding: 0 4px; font-weight: 700; letter-spacing: .5px; }
    .tc-info { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .tc-copy .tc-info td { padding: 2px 2px; font-size: 10.5px; border: 0 !important; background: none !important; }
    .tc-info td.k { width: 13%; white-space: nowrap; }
    .tc-copy .tc-info td.v { border-bottom: 1px dashed #777 !important; width: 37%; }
    .tc-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .tc-grid th, .tc-grid td { border: 1px solid #000; text-align: center; padding: 2px 1px; height: 22px; font-size: 10.5px; overflow: hidden; }
    .tc-copy .tc-grid th { font-weight: 700; background: #fff !important; color: #000; }
    .tc-copy .tc-grid th.tc-size { color: #c00; font-size: 9.5px; line-height: 1.1; }
    .tc-grid .tc-first { width: 12%; font-weight: 700; font-size: 9.5px; white-space: nowrap; }
    .tc-grid .tc-total { width: 8%; font-weight: 700; }
    .tc-grid .tc-rem { width: 18%; font-size: 9px; text-align: left; }
    .tc-grid tr.tc-sum td { font-weight: 700; }
    .tc-sign { display: flex; justify-content: space-between; margin-top: 18px; }
    .tc-sign-col { width: 22%; }
    .tc-sign-line { border-top: 1px solid #000; margin-top: 26px; padding-top: 1px; font-size: 10px; white-space: nowrap; }
    .tc-sign-col:nth-child(2) .tc-sign-line { text-align: center; }
    .tc-sign-col:last-child .tc-sign-line { text-align: right; }
</style>
