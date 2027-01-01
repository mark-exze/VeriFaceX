<style>
#studentEvaluationModal{width:min(840px,calc(100% - 24px))}
.evaluation-instructions{padding:14px 16px;border:1px solid var(--vx-border);border-radius:12px;background:var(--vx-brand-faint);color:var(--vx-text)}
.evaluation-instructions>strong{font-size:.86rem;color:var(--vx-brand-strong)}
.evaluation-instructions p{margin:8px 0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.6}
.evaluation-question-group{margin-top:24px}
.evaluation-question-group>h3{margin:0 0 12px;padding:0 0 10px;border-bottom:2px solid var(--vx-brand-soft);font-size:1rem;color:var(--vx-brand-strong)}
#studentEvaluationForm .evaluation-question,.evaluation-form .evaluation-question{display:block;margin:14px 0;padding:12px 14px 14px;border:1px solid var(--vx-border);border-radius:12px;min-width:0}
#studentEvaluationForm .evaluation-question legend,.evaluation-form .evaluation-question legend{display:block;width:auto;max-width:100%;padding:0 6px;font-size:.86rem;font-weight:650;line-height:1.6;color:var(--vx-text)}
.evaluation-subcharacteristic{margin:0 0 10px!important;font-size:.72rem!important;color:var(--vx-text-muted)}
.evaluation-ratings{display:flex;gap:8px;margin-top:10px}
.evaluation-ratings label{position:relative;flex:1;min-width:0;cursor:pointer}
.evaluation-ratings input{position:absolute;opacity:0}
.evaluation-ratings span{display:grid;place-items:center;min-height:44px;border:1px solid var(--vx-border-strong);border-radius:9px;font-size:.85rem;font-weight:700;background:var(--vx-surface);color:var(--vx-text)}
.evaluation-ratings input:checked+span{background:var(--vx-brand);border-color:var(--vx-brand);color:var(--vx-surface)}
.evaluation-ratings input:focus-visible+span{outline:3px solid var(--vx-brand);outline-offset:2px}
.evaluation-ratings .evaluation-not-observed{flex:1.8}
.evaluation-not-observed span{padding:4px 6px;font-size:.7rem;text-align:center}
@media(max-width:480px){.evaluation-ratings{gap:5px}.evaluation-ratings span{min-height:44px}.evaluation-question-group{margin-top:20px}.evaluation-instructions{padding:12px}.evaluation-question legend{font-size:.82rem}}
</style>
