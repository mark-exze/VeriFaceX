@once
<dialog id="faceEvidenceDialog" class="face-evidence-dialog" aria-labelledby="faceEvidenceTitle">
    <div class="face-evidence-heading">
        <div><span class="face-evidence-kicker">Private evidence</span><h2 id="faceEvidenceTitle">Captured face</h2></div>
        <button type="button" class="face-evidence-close" data-face-evidence-close aria-label="Close face evidence"><i class="ri-close-line"></i></button>
    </div>
    <div class="face-evidence-frame"><span data-face-evidence-loading>Loading protected image…</span><img data-face-evidence-image alt="Captured face evidence" hidden></div>
    <p>This image is access-controlled, is not loaded until requested, and is automatically removed after its retention period.</p>
</dialog>

<style>
.face-evidence-trigger{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}.face-evidence-dialog{width:min(560px,calc(100vw - 32px));padding:0;border:0;border-radius:18px;box-shadow:0 28px 80px rgba(7,30,23,.35);overflow:hidden}.face-evidence-dialog::backdrop{background:rgba(7,25,20,.7);backdrop-filter:blur(4px)}.face-evidence-heading{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid #dce8e2}.face-evidence-heading h2{margin:2px 0 0;color:#102a22;font-size:1.25rem}.face-evidence-kicker{color:#00875a;font-size:.7rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase}.face-evidence-close{display:grid;width:38px;height:38px;place-items:center;border:1px solid #cfddd6;border-radius:10px;background:#fff;color:#25443a;font-size:1.2rem;cursor:pointer}.face-evidence-frame{display:grid;min-height:260px;place-items:center;margin:20px;border-radius:14px;background:#0c1b16;color:#d9e8e2;overflow:hidden}.face-evidence-frame img{display:block;width:100%;max-height:60vh;object-fit:contain}.face-evidence-dialog>p{margin:0;padding:0 20px 20px;color:#64748b;font-size:.78rem;line-height:1.5}
</style>
<script>
document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-face-evidence-url]');
    const dialog = document.getElementById('faceEvidenceDialog');
    if (trigger && dialog) {
        const image = dialog.querySelector('[data-face-evidence-image]');
        const loading = dialog.querySelector('[data-face-evidence-loading]');
        image.hidden = true;
        loading.textContent = 'Loading protected image…';
        loading.hidden = false;
        image.onload = () => { loading.hidden = true; image.hidden = false; };
        image.onerror = () => { loading.textContent = 'The protected image could not be loaded.'; };
        image.src = trigger.dataset.faceEvidenceUrl;
        dialog.showModal();
    }
    if (event.target.closest('[data-face-evidence-close]')) dialog?.close();
});
document.getElementById('faceEvidenceDialog')?.addEventListener('close', (event) => {
    const image = event.currentTarget.querySelector('[data-face-evidence-image]');
    image.removeAttribute('src');
    image.hidden = true;
});
</script>
@endonce
