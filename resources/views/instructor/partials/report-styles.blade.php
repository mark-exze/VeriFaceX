<style>
.report-page{display:flex;flex-direction:column;gap:16px}.report-heading{align-items:flex-start;margin-bottom:0!important}.report-kicker,.filter-title span,.section-heading span{display:block;margin-bottom:5px;color:var(--vx-brand);font-size:.7rem;font-weight:800;letter-spacing:.11em;text-transform:uppercase}.report-actions{display:flex;flex-wrap:wrap;gap:8px}.activity-metrics{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:11px}.activity-metric{display:flex;min-height:116px;flex-direction:column;justify-content:center;padding:15px;border:1px solid var(--vx-border);border-top:4px solid;border-radius:14px;background:var(--vx-surface);box-shadow:var(--vx-shadow-sm)}.activity-metric span{color:var(--vx-text-muted);font-size:.67rem;font-weight:780;letter-spacing:.05em;text-transform:uppercase}.activity-metric strong{margin:5px 0;color:var(--vx-text);font-size:1.75rem;line-height:1}.activity-metric small{color:var(--vx-text-muted);font-size:.65rem;line-height:1.3}.metric-total{border-top-color:var(--vx-brand-border-strong)}.metric-barcode{border-top-color:var(--vx-brand)}.metric-face{border-top-color:#4f77d4}.metric-attendance{border-top-color:#2aa177}.metric-entry{border-top-color:#20a4a8}.metric-alert{border-top-color:#e25555}.metric-alert strong{color:var(--vx-danger-strong)}.activity-chart,.activity-log{margin:0!important;padding:0!important;overflow:hidden}.section-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:17px 20px;border-bottom:1px solid #e1ebe6}.section-heading h2{margin:0;font-size:1.02rem}.section-heading>strong{padding:7px 11px;border-radius:999px;background:#eaf7f1;color:var(--vx-brand);font-size:.72rem}.chart-wrapper{height:300px;padding:18px 20px}.activity-table{min-width:1120px}.activity-table th{padding:13px 16px;color:#53665d;font-size:.68rem;letter-spacing:.04em;text-transform:uppercase}.activity-table td{padding:13px 16px;vertical-align:middle}.activity-table td>strong,.activity-table td>small{display:block}.activity-table td>small{margin-top:3px;color:#72827a;font-size:.69rem}.event-alert-row{background:var(--vx-surface)afa}.activity-kind,.event-result{display:inline-flex;align-items:center;gap:6px;padding:7px 10px;border-radius:999px;font-size:.72rem;font-weight:780;white-space:nowrap}.activity-kind{background:#edf5f1;color:#31594a}.activity-kind-barcode{background:#e5f7ef;color:var(--vx-brand)}.activity-kind-face{background:#eaf0ff;color:#315fae}.activity-kind-entry,.activity-kind-exit{background:#e6f8f8;color:#117579}.activity-kind-alert{background:#feeaea;color:#c53232}.event-result i{font-size:.48rem}.event-result-success{background:#e5f7ef;color:var(--vx-brand)}.event-result-info{background:#e9f5fb;color:#246b8a}.event-result-warning{background:var(--vx-surface)4dc;color:#9b6200}.event-result-alert{background:#feeaea;color:#c53232}.event-result-alert i{font-size:.8rem}.system-subject{color:#788880;font-style:italic}.report-empty{display:flex;height:220px;align-items:center;justify-content:center;flex-direction:column;color:#778880;text-align:center}.report-empty i{margin-bottom:8px;color:#8da79d;font-size:2rem}.report-empty strong{color:#42554c}.report-empty span{margin-top:5px;font-size:.78rem}@media(max-width:1250px){.activity-metrics{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:780px){.report-heading,.filter-submit{align-items:stretch;flex-direction:column}.report-actions{width:100%}.report-actions .btn{flex:1}.activity-metrics{grid-template-columns:1fr 1fr}}@media(max-width:520px){.activity-metrics{grid-template-columns:1fr}.activity-metric{min-height:94px}}@media print{.sidebar,.top-bar,.footer,.no-print{display:none!important}.main-content{margin:0!important}.page-content{padding:0!important}.activity-chart,.activity-log,.activity-metric{box-shadow:none!important;break-inside:avoid}.activity-metrics{grid-template-columns:repeat(3,1fr)}body{background:var(--vx-surface)!important}}
.activity-table{min-width:860px}
.report-page > .report-retention { margin:-8px 0; padding:8px 12px; border:1px solid var(--vx-border); border-radius:8px; background:var(--vx-surface-muted); color:var(--vx-text-muted); font-size:.82rem; line-height:1.45; overflow-wrap:anywhere; }
.activity-table .report-empty{display:table-cell;vertical-align:middle}
.report-empty>i,.report-empty>strong,.report-empty>span{display:block}
@media print{.activity-table{min-width:0;table-layout:fixed}.activity-table th,.activity-table td{overflow-wrap:anywhere}.activity-table .activity-kind,.activity-table .event-result{white-space:normal}.activity-log{break-inside:auto}}

.schedule-report-hero { flex-wrap:wrap; row-gap:16px; }
.schedule-report-hero .vx-page-hero-main { flex:1 1 420px; }
.schedule-report-hero .vx-page-hero-aside { flex:1 1 460px; max-width:100%; }
.schedule-report-hero .report-actions { width:100%; justify-content:flex-end; align-items:center; gap:10px; }
.schedule-report-hero .report-actions { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); }
.semester-attendance-summary { margin:20px 0; }
.semester-attendance-summary .section-heading { padding:18px 20px; }
.semester-attendance-summary .section-heading p { margin:6px 0 0; font-size:.82rem; color:var(--vx-text-muted); }
.semester-attendance-summary .activity-table { min-width:760px; }
.schedule-report-hero .report-actions .btn { min-height:42px; padding:11px 16px; white-space:normal; text-align:center; }
.report-search-toolbar { padding:16px 20px; border:1px solid var(--vx-border); border-radius:12px; background:var(--vx-surface); }
.report-search-toolbar .vx-filter-search { max-width:760px; }
.report-search-toolbar .report-search input { min-height:44px; }
.report-search-toolbar .report-search button { min-height:44px; flex:none; }
.report-search-toolbar .filter-search-field { display:grid; gap:6px; font-size:.78rem; font-weight:650; }
@media(max-width:640px) { .schedule-report-hero .report-actions { justify-content:flex-start; } .schedule-report-hero .report-actions .btn { flex:1 1 160px; } .report-search-toolbar { padding:14px; } }
.report-search { display:flex; align-items:end; gap:8px; }
.report-search label { flex:1; min-width:0; }
.report-page .report-filter-grid { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); align-items:start; gap:12px; }
.report-filter-grid .form-input { display:block; width:100%; height:42px; margin-top:6px; }
.report-filter-grid :is(.offering-filter,.report-choice) { min-width:0; margin:0; padding:0; border:0; }
.report-filter-grid legend { padding:0; color:var(--vx-text); font-size:.78rem; font-weight:600; }
.report-offering-picker { margin-top:6px; border:1px solid var(--vx-border); border-radius:8px; background:var(--vx-surface); }
.report-offering-picker summary { box-sizing:border-box; height:40px; padding:0 12px; line-height:40px; font-size:.82rem; cursor:pointer; }
.report-offering-options { display:grid; gap:4px; max-height:180px; overflow:auto; padding:6px 12px; border-top:1px solid var(--vx-border); }
.report-offering-options label { display:flex; align-items:center; gap:8px; padding:5px 0; }
.report-filter-grid .report-filter-actions { grid-column:1/-1; justify-content:flex-end; }
@media(max-width:1050px) { .report-page .report-filter-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .offering-filter { grid-column:1/-1; } }
@media(max-width:480px) { .report-page .report-filter-grid { grid-template-columns:minmax(0,1fr); } }
.report-page .vx-filter-content { background:var(--vx-surface); }
.report-offering-options fieldset { min-width:0; margin:0; padding:6px 8px; border:1px solid var(--vx-border); border-radius:8px; }
.report-offering-options legend { padding-inline:4px; }
.report-offering-options label[hidden] { display:none; }
.offering-filter > small { display:block; margin-top:6px; color:var(--vx-text-muted); }
.report-event-detail h3 { margin:0 0 6px; color:var(--vx-text); font-size:1.1rem; }
.report-event-detail p { margin:0 0 16px; color:var(--vx-text-muted); }
.report-event-detail dl { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; margin:0; }
.report-event-detail dl > div { padding:10px 12px; border:1px solid var(--vx-border); border-radius:8px; background:var(--vx-surface-muted); }
.report-event-detail .report-detail-student { grid-column:1/-1; }
.report-event-detail .event-result { padding:4px 8px; white-space:normal; }
.report-event-detail dt { color:var(--vx-text-muted); font-size:.75rem; }
.report-event-detail dd { margin:4px 0 0; color:var(--vx-text); font-weight:600; }
@media(max-width:480px) { .report-event-detail dl { grid-template-columns:minmax(0,1fr); } }

.report-overview { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,3fr); gap:14px; }
.report-page .activity-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }
.report-overview .activity-chart { min-width:0; }
.report-activity-plot { margin:0; padding:14px 20px; }
.report-activity-plot figcaption { color:var(--vx-text-muted); font-size:.8rem; margin-bottom:10px; }
.report-plot { display:grid; grid-template-columns:auto minmax(0,1fr); gap:8px; }
.report-plot-scale { height:168px; display:flex; flex-direction:column; justify-content:space-between; text-align:right; font-size:.72rem; color:var(--vx-text-muted); }
.report-plot-scroll { overflow-x:auto; }
.report-plot-days { display:flex; min-width:100%; width:max-content; }
.report-plot-day { flex:1 0 58px; min-width:58px; text-align:center; font-size:.72rem; }
.report-plot-stack { height:160px; display:flex; flex-direction:column-reverse; align-items:center; border-bottom:1px solid var(--vx-border); background:repeating-linear-gradient(to top,var(--vx-border) 0 1px,transparent 1px 25%); }
.report-plot-stack > span { width:min(60%,64px); flex-shrink:0; }
.report-plot-day time { display:block; margin-top:6px; }
.report-plot-legend { display:flex; flex-wrap:wrap; gap:6px 14px; margin:10px 0 0; padding:0; list-style:none; font-size:.75rem; }
.report-plot-legend li { display:flex; align-items:center; gap:5px; }
.report-plot-legend li span { width:10px; height:10px; border-radius:2px; }
.activity-metric h2 { margin:0; color:var(--vx-text); font-size:.9rem; }
.report-pagination { display:flex; justify-content:flex-end; align-items:center; gap:12px; padding:14px 18px; border-top:1px solid var(--vx-border); }
.report-page .activity-table { min-width:680px; }
.report-page .activity-table td { padding:10px 12px; }
.report-page .activity-table td > small { color:var(--vx-text-muted); }
.report-page .section-heading { border-color:var(--vx-border); }
.report-page .section-heading > strong { background:var(--vx-brand-soft); }
.report-page .report-empty { height:auto; padding:24px; color:var(--vx-text-muted); }
.report-page .report-empty strong { color:var(--vx-text); }
.event-result-warning { background:var(--vx-warning-soft); color:var(--vx-warning-strong); }
.event-alert-row { background:var(--vx-danger-soft); }
@media(max-width:1050px) { .report-overview { grid-template-columns:minmax(0,1fr); } }
@media print { .report-overview { display:block; } .report-page .activity-table { min-width:0; } }
</style>
