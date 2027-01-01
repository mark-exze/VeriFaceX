<style>
.table-detail-dialog:has(.course-schedule-details) { width:min(820px, calc(100% - 24px)); }
.table-detail-dialog-content.course-schedule-details { padding:clamp(16px, 4vw, 26px); }
.course-schedule-details h3 { margin:0 0 6px; font-size:1.2rem; color:var(--vx-text); }
.course-schedule-details > p { margin:0 0 18px; font-size:.9rem; }
.course-schedule-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,350px),1fr)); gap:12px; }
.course-schedule-grid .course-meeting { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px 16px; margin:0; padding:14px 16px; border:1px solid var(--vx-border); border-radius:10px; background:var(--vx-surface-muted); }
.course-meeting-info { display:grid; gap:4px; min-width:0; }
.course-schedule-grid form { flex:none; margin:0; }
.course-schedule-grid form .btn { min-height:36px; }
.course-schedule-grid .course-meeting strong { font-size:1rem; }
.course-schedule-grid .course-meeting small { font-size:.88rem; color:var(--vx-text-muted); }
</style>
