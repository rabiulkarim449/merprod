<style>
    .op-table .op-row { cursor: pointer; }
    .op-table .op-row:hover td { background: #f1f6fb; }
    .op-table td { vertical-align: middle; }
    .op-thumb { width: 36px; height: 42px; object-fit: cover; border-radius: 4px; border: 1px solid #d5dee6; display: inline-block; }
    .op-thumb-none { display: inline-flex; align-items: center; justify-content: center; background: #e8edf2; color: #52606d; font-weight: 800; }
    .op-total th { background: #eaf2f6; }
    .op-zone { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; color: #fff; white-space: nowrap; }
    .op-zone-green { background: #16a34a; } .op-zone-yellow { background: #eab308; color: #1f2937; } .op-zone-red { background: #dc2626; }
    .op-z-green { color: #15803d; } .op-z-yellow { color: #a16207; } .op-z-red { color: #b91c1c; }
    .op-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .op-chip { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 999px; padding: 2px 10px; font-size: 13px; }
    .op-chip-green { border-color: #86efac; background: #f0fdf4; } .op-chip-yellow { border-color: #fde047; background: #fefce8; } .op-chip-red { border-color: #fca5a5; background: #fef2f2; }
    .op-print-head { display: none; }

    /* Operator card (modal + slideshow) */
    .op-card { background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 6px 24px rgba(15, 23, 42, .18); font-family: 'Segoe UI', Arial, sans-serif; color: #1e293b; }
    .op-card-head { background: #1e2a44; color: #fff; text-align: center; padding: 14px 10px 12px; }
    .op-card-company { font-size: 26px; font-weight: 800; line-height: 1.15; }
    .op-card-title { font-size: 17px; font-weight: 700; margin-top: 4px; }
    .op-card-top { display: flex; gap: 22px; padding: 20px 22px 16px; border-bottom: 1px solid #e2e8f0; }
    .op-card-photo { position: relative; flex: 0 0 auto; width: 150px; height: 180px; border: 1px solid #d5dee6; border-radius: 10px; padding: 6px; background: #fff; box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
    .op-card-photo img { width: 100%; height: 100%; object-fit: cover; border-radius: 6px; }
    .op-card-initial { display: flex; width: 100%; height: 100%; align-items: center; justify-content: center; background: #e8edf2; color: #52606d; font-size: 64px; font-weight: 800; border-radius: 6px; }
    .op-card-rank { position: absolute; top: -10px; left: -10px; background: #1e2a44; color: #fff; font-weight: 800; font-size: 15px; border-radius: 999px; padding: 2px 10px; }
    .op-card-info { min-width: 0; }
    .op-k { font-size: 13px; color: #64748b; margin-top: 4px; }
    .op-v { font-size: 17px; font-weight: 700; line-height: 1.2; overflow-wrap: anywhere; }
    .op-v-id, .op-v-name { font-size: 22px; font-weight: 800; }
    .op-boxes { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; padding: 16px 22px 6px; }
    .op-box { background: #f1f4f9; border: 1px solid #dfe5ee; border-radius: 10px; text-align: center; padding: 10px 4px 8px; }
    .op-box-k { font-size: 13px; color: #475569; }
    .op-box-v { font-size: 34px; font-weight: 800; line-height: 1.15; }
    .op-remark { padding: 6px 22px 20px; }
    .op-remark-v { font-size: 30px; font-weight: 800; line-height: 1.1; margin: 2px 0 8px; }
    .op-bar { height: 22px; border-radius: 8px; background: #cbd5e1; }
    .op-bar-green { background: #16a34a; } .op-bar-yellow { background: #eab308; } .op-bar-red { background: #dc2626; }

    /* Full screen slideshow (TV) */
    #opFull { display: none; }
    body.op-fs-body { overflow: hidden; }
    #opFull.op-fs-on { display: flex; flex-direction: column; position: fixed; inset: 0; z-index: 2147483000; background: #e9eef4; overflow: hidden; }
    #opFull.op-fs-on:not(.op-fs-awake) { cursor: none; }
    .op-fs-bar { position: relative; display: flex; justify-content: space-between; align-items: center; gap: 24px; background: #fff; padding: 8px 32px; border-bottom: 4px solid #1e2a44; box-shadow: 0 2px 8px rgba(23, 52, 73, .18); flex: 0 0 auto; }
    .op-fs-brand { display: flex; align-items: center; gap: 16px; min-width: 0; }
    .op-fs-logo img { max-height: 64px; max-width: 220px; object-fit: contain; }
    .op-fs-company { font-size: 32px; font-weight: 800; color: #1e2a44; line-height: 1.1; white-space: nowrap; }
    .op-fs-address { font-size: 14px; color: #52606d; white-space: nowrap; }
    .op-fs-title { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); font-size: 28px; font-weight: 800; color: #1e2a44; white-space: nowrap; pointer-events: none; }
    .op-fs-when { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1; }
    .op-fs-clock { font-family: 'Courier New', monospace; font-size: 34px; font-weight: 700; color: #1e2a44; }
    .op-fs-count { font-size: 18px; font-weight: 700; color: #52606d; }
    .op-stage { position: relative; flex: 1 1 auto; overflow: hidden; }
    .op-slide { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; padding: 20px; transition: transform .85s ease, opacity .85s ease; transform: translateX(0); }
    .op-slide.op-in { transform: translateX(100%); opacity: 0; transition: none; }
    .op-slide.op-out { transform: translateX(-100%); opacity: 0; }
    /* Slideshow card: sizes follow --s (1 card per slide = 1; 2 / 3 / 4 cards side by side = smaller). */
    .op-slide { gap: calc(28px * var(--s)); }
    .op-per-1 { --s: 1; } .op-per-2 { --s: .72; } .op-per-3 { --s: .56; } .op-per-4 { --s: .46; }
    .op-card-big { flex: 0 1 auto; width: min(1100px, 92vw); border-radius: 18px; }
    .op-per-2 .op-card-big, .op-per-3 .op-card-big, .op-per-4 .op-card-big { width: calc((100% - (var(--n) - 1) * 28px * var(--s)) / var(--n)); }
    .op-per-2 { --n: 2; } .op-per-3 { --n: 3; } .op-per-4 { --n: 4; }
    .op-card-big .op-card-top { gap: calc(44px * var(--s)); padding: calc(36px * var(--s)) calc(44px * var(--s)) calc(28px * var(--s)); }
    .op-card-big .op-card-photo { width: calc(min(300px, 22vh) * var(--s) + 40px * (1 - var(--s))); height: calc(min(360px, 27vh) * var(--s) + 48px * (1 - var(--s))); }
    .op-card-big .op-k { font-size: calc(22px * var(--s) + 3px); margin-top: calc(8px * var(--s)); }
    .op-card-big .op-v { font-size: calc(34px * var(--s) + 2px); }
    .op-card-big .op-v-id, .op-card-big .op-v-name { font-size: calc(48px * var(--s) + 2px); }
    .op-card-big .op-boxes { gap: calc(22px * var(--s)); padding: calc(28px * var(--s)) calc(44px * var(--s)) calc(10px * var(--s)); }
    .op-card-big .op-box { padding: calc(18px * var(--s)) 6px calc(14px * var(--s)); border-radius: 14px; }
    .op-card-big .op-box-k { font-size: calc(24px * var(--s) + 2px); }
    .op-card-big .op-box-v { font-size: calc(80px * var(--s)); }
    .op-card-big .op-remark { padding: calc(10px * var(--s)) calc(44px * var(--s)) calc(34px * var(--s)); }
    .op-card-big .op-remark-v { font-size: calc(56px * var(--s)); }
    .op-card-big .op-bar { height: calc(40px * var(--s)); border-radius: 12px; }
    .op-card-big .op-card-initial { font-size: calc(120px * var(--s)); }
    .op-card-big .op-card-rank { font-size: calc(24px * var(--s)); padding: 4px 16px; }
    .op-empty { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 32px; color: #52606d; }
    .op-progress { flex: 0 0 6px; background: #d5dee6; }
    .op-progress > div { height: 100%; width: 0; background: #1e2a44; }
    .op-fs-exit { display: none; }
    #opFull.op-fs-on .op-fs-exit { display: inline-flex; align-items: center; gap: 8px; position: absolute; right: 24px; bottom: 24px; z-index: 10; font-size: 18px; font-weight: 700; color: #fff;
        background: rgba(23, 52, 73, .92); border: 0; border-radius: 999px; padding: 10px 20px; cursor: pointer; opacity: 0; pointer-events: none; transition: opacity .3s; }
    #opFull.op-fs-on.op-fs-awake .op-fs-exit { opacity: 1; pointer-events: auto; }
    @media (max-width: 1400px) { .op-fs-company { font-size: 22px; } .op-fs-address { display: none; } .op-fs-title { font-size: 22px; } .op-fs-clock { font-size: 26px; } }

    @media print {
        .op-no-print, .main-sidebar, .navbar, .page-help, .op-table .op-row:hover td { display: none !important; }
        .op-print-head { display: block; text-align: center; margin-bottom: 8px; }
        .op-print-company { font-size: 18px; font-weight: 800; }
        .op-zone { color: #000 !important; background: none !important; border: 1px solid #000; }
    }
</style>
