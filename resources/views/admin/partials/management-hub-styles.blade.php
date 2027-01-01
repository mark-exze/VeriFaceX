<style>




.hub-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.hub-card{display:grid;grid-template-columns:48px minmax(0,1fr) auto;gap:14px;align-items:center;padding:20px;border:1px solid var(--vx-border);border-radius:15px;background:var(--vx-surface);color:var(--vx-text);text-decoration:none}
.hub-card>i:first-child{display:grid;width:46px;height:46px;place-items:center;border-radius:12px;background:var(--vx-brand-faint);color:var(--vx-brand);font-size:1.35rem}
.hub-card div{display:grid;gap:4px;overflow-wrap:anywhere}
.hub-card span{color:var(--vx-text-muted);font-size:.8rem}
.hub-card:hover{border-color:var(--vx-brand);box-shadow:0 8px 24px rgba(15,70,50,.08)}
.hub-card:focus-visible{outline:3px solid var(--vx-brand);outline-offset:3px}
@media(max-width:720px){.hub-grid{grid-template-columns:1fr}}
</style>
