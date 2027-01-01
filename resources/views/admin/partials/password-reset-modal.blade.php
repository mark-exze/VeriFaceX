<div id="passwordResetModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="passwordResetTitle" aria-describedby="passwordResetDescription">
    <div class="modal-content password-reset-dialog">
        <div class="modal-header">
            <div class="password-reset-heading"><span class="password-reset-icon" aria-hidden="true"><i class="ri-lock-password-line"></i></span><div><span class="modal-kicker">Account security</span><h3 id="passwordResetTitle">Reset {{ $accountType }} Password</h3><p id="passwordResetDescription">Set a temporary password for this account.</p></div></div>
        </div>
        <form method="POST" id="passwordResetForm">@csrf @method('PUT')
            <input type="hidden" name="form_context" value="reset">
            <input type="hidden" id="passwordResetUserId" name="managed_user_id">
            <div class="modal-body">
                <div class="password-reset-account"><span>Reset password for</span><strong id="passwordResetName"></strong><p>The current password will stop working. Attendance and account records are preserved.</p></div>
                <div class="form-group"><label class="form-label" for="resetTemporaryPassword">New temporary password</label><input id="resetTemporaryPassword" type="password" name="temporary_password" class="form-input" minlength="8" autocomplete="new-password" aria-describedby="resetPasswordPolicy" required></div>
                <div class="form-group"><label class="form-label" for="resetConfirmPassword">Confirm temporary password</label><input id="resetConfirmPassword" type="password" name="temporary_password_confirmation" class="form-input" minlength="8" autocomplete="new-password" required></div>
                <p id="resetPasswordPolicy" class="password-reset-policy"><i class="ri-shield-check-line" aria-hidden="true"></i><span>At least 8 characters, including an uppercase letter, a number, and a symbol. Avoid common passwords.</span></p>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" type="button" onclick="closeManagedModal('passwordResetModal')">Cancel</button><button type="submit" class="btn btn-primary">Save New Password</button></div>
        </form>
    </div>
</div>
<style>
.portal-ui #passwordResetModal{z-index:20000!important}
.portal-ui #passwordResetModal .password-reset-dialog{width:min(500px,calc(100vw - 28px));max-width:500px;padding:0;max-height:calc(100dvh - 32px);overflow:auto;background:var(--vx-surface);border:1px solid var(--vx-border);border-radius:18px;color:var(--vx-text)}
.portal-ui #passwordResetModal .modal-header{padding:22px;display:flex;align-items:flex-start;gap:12px;background:var(--vx-brand-faint);border-bottom:1px solid var(--vx-border);border-left:4px solid var(--vx-brand);text-align:left}
.portal-ui #passwordResetModal .modal-header{display:flex;justify-content:flex-start;text-align:left}.portal-ui .password-reset-heading{display:flex;align-items:center;gap:12px;min-width:0}.portal-ui .password-reset-icon{display:grid;place-items:center;width:42px;height:42px;flex-shrink:0;border-radius:12px;background:var(--vx-brand-soft);color:var(--vx-brand-strong);font-size:1.3rem}
.portal-ui #passwordResetModal h3{margin:4px 0;font-size:1.15rem;color:var(--vx-text)}.portal-ui #passwordResetModal .modal-header p{margin:0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.5}
.portal-ui #passwordResetModal .modal-body{padding:22px;text-align:left}.portal-ui .password-reset-account{padding:13px 15px;background:var(--vx-surface-muted);border:1px solid var(--vx-border);border-radius:12px;margin-bottom:20px}.portal-ui .password-reset-account>span{display:block;font-size:.72rem;color:var(--vx-text-muted)}.portal-ui .password-reset-account strong{display:block;margin:4px 0;color:var(--vx-text);overflow-wrap:anywhere}.portal-ui .password-reset-account p{margin:0;font-size:.78rem;line-height:1.5;color:var(--vx-text-muted)}
.portal-ui #passwordResetModal .form-group{margin:0 0 16px}.portal-ui #passwordResetModal .form-label{display:block;text-align:left;margin-bottom:7px;font-size:.82rem;font-weight:600;color:var(--vx-text)}
.portal-ui .password-reset-policy{display:flex;gap:9px;margin:0;font-size:.76rem;line-height:1.6;color:var(--vx-text-muted)}.portal-ui .password-reset-policy i{color:var(--vx-brand-strong);flex-shrink:0}
.portal-ui #passwordResetModal .modal-footer{display:flex;gap:10px;justify-content:flex-end;padding:16px 22px;border-top:1px solid var(--vx-border);background:var(--vx-surface-muted)}
@media(max-width:540px){.portal-ui #passwordResetModal .modal-header,.portal-ui #passwordResetModal .modal-body{padding:18px}.portal-ui #passwordResetModal .modal-footer{padding:14px 18px}.portal-ui #passwordResetModal .modal-footer .btn{flex:1}.portal-ui .password-reset-icon{display:none}}
</style>
<script>
(()=>{const modal=document.getElementById('passwordResetModal');const form=document.getElementById('passwordResetForm');const clear=()=>{form.querySelectorAll('.vx-password-field input,input[type="password"]').forEach(input=>{input.value='';input.dispatchEvent(new Event('password-visibility-reset'));});};new MutationObserver(()=>{if(!modal.classList.contains('show'))clear();}).observe(modal,{attributes:true,attributeFilter:['class']});})();
</script>
