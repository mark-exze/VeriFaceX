    <div id="logoutModal" class="modal-overlay student-logout-overlay" style="display: none;">
        <section class="student-logout-dialog" role="dialog" aria-modal="true" aria-labelledby="studentLogoutTitle" aria-describedby="studentLogoutDescription">
            <div class="student-logout-symbol" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 4H4v16h6M9 12h11m-4-4 4 4-4 4" /></svg></div>
            <h2 id="studentLogoutTitle">Log out of VeriFaceX?</h2>
            <p id="studentLogoutDescription">You will need to sign in again to access your portal.</p>
            <div class="student-logout-actions">
                <button type="button" id="cancelStudentLogout" class="btn btn-secondary" onclick="hideLogoutModal()">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="confirmLogout()">Log out</button>
            </div>
        </section>
    </div>
    <style>
        #logoutModal.student-logout-overlay { z-index: 1400; padding: 20px; backdrop-filter: blur(3px); }
        #logoutModal .student-logout-dialog { width: min(100%, 400px); max-height: calc(100dvh - 40px); overflow-y: auto; padding: 28px; border: 1px solid var(--vx-border); border-radius: 18px; background: var(--vx-surface); color: var(--vx-text); box-shadow: 0 24px 70px rgba(0,0,0,.22); text-align: center; }
        #logoutModal .student-logout-symbol { display: grid; place-items: center; width: 52px; height: 52px; margin: 0 auto 18px; border-radius: 16px; background: var(--vx-danger-soft, #fee2e2); color: var(--vx-danger-strong); font-size: 1.55rem; }
        #studentLogoutTitle { margin: 0; font-size: 1.2rem; line-height: 1.35; font-weight: 700; letter-spacing: -.02em; }
        #studentLogoutDescription { margin: 10px 0 24px; color: var(--vx-text-muted); font-size: .88rem; line-height: 1.6; }
        #logoutModal .student-logout-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        #logoutModal .student-logout-actions .btn { min-height: 42px; justify-content: center; font-size: .84rem !important; }
        #logoutModal .btn:focus-visible { outline: 3px solid var(--vx-brand); outline-offset: 3px; }
        @media(max-width: 480px) { #logoutModal .student-logout-dialog { padding: 24px 20px; } }
    </style>
<script>
        document.addEventListener('keydown', function(event) {
            const modal = document.getElementById('logoutModal');
            if (modal.style.display !== 'flex') return;
            if (event.key === 'Escape') {
                event.preventDefault();
                hideLogoutModal();
            }
            if (event.key === 'Tab') {
                const buttons = [...modal.querySelectorAll('button')];
                const first = buttons[0], last = buttons[buttons.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault(); last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault(); first.focus();
                }
            }
        });

</script>
