<style>
dialog.offering-dialog{width:min(960px,calc(100% - 24px));padding:0;margin:auto;overscroll-behavior:contain}
.offering-dialog .table-detail-dialog-content{padding:clamp(16px,3vw,24px)}
.offering-dialog .offering-form{gap:14px}
.offering-dialog .offering-form .form-group{gap:6px}
.offering-dialog .offering-form .form-input{margin:0}
.offering-dialog-footer{grid-column:1/-1;display:flex;justify-content:flex-end;border-top:1px solid var(--vx-border);padding-top:14px}
.offering-form .meeting-delete{align-self:end;justify-self:end;min-width:80px;min-height:40px}
@media(min-width:901px){.offering-dialog .meeting-row{grid-template-columns:minmax(0,1.3fr) repeat(4,minmax(0,1fr)) auto}}
.offering-dialog-title{display:flex;align-items:center;gap:10px}
.offering-dialog-title i{display:grid;place-items:center;width:34px;height:34px;border-radius:9px;background:var(--vx-brand-soft);color:var(--vx-brand)}
.offering-form .form-group:has(#edit-course_id),.offering-form .form-group:has(select[name="course_id"]){grid-column:1/-1}
.offering-form #meetingRows{display:grid;gap:10px}
.offering-form .meeting-row{border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface);padding:12px}
.offering-form .remove-meeting{align-self:end}
.offering-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;align-items:start}
.offering-form .form-group{display:grid;gap:7px;margin:0;min-width:0}
.offering-form label{text-align:left;font-weight:600}
.offering-form .field-error{color:var(--vx-danger-strong);font-size:.78rem}
.meeting-section{grid-column:1/-1;padding:16px;border:1px solid var(--vx-border);border-radius:14px;background:var(--vx-surface-muted)}
.meeting-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
.meeting-heading p{margin:3px 0 0;color:var(--vx-text-muted);font-size:.8rem}
.meeting-row{display:grid;grid-template-columns:1.3fr repeat(4,minmax(0,1fr)) auto;gap:10px;align-items:start;padding:14px 0;border-top:1px solid var(--vx-border)}
.meeting-row:first-child{border-top:0}.meeting-row .form-group{margin:0!important}
.submit-offering{grid-column:1/-1;justify-self:end}
.schedule-control-row{border-color:var(--vx-border)!important}.schedule-control-row span,.schedule-availability .card-header p{color:var(--vx-text-muted)!important}
@media(max-width:1100px){.meeting-row{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:900px){.offering-form,.meeting-row{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.offering-form,.meeting-row{grid-template-columns:1fr}.meeting-heading{align-items:flex-start;flex-direction:column}.submit-offering{width:100%}}
</style>
