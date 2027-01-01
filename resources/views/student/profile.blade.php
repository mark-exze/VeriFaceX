@extends('layouts.student')

@section('page-title', 'Profile - VeriFaceX')
@section('header-icon', 'ri-user-settings-line')
@section('header-section', 'Account')
@section('header-page', 'My Profile')

@section('content')
<x-page-hero kicker="Account" title="My Profile" summary="Review your identity, academic assignment, and account email." id="profilePageTitle" />
@php($passwordRequest = $user->passwordChangeRequests()->latest('requested_at')->first())
<div class="student-profile-actions">
    <button type="button" class="btn btn-secondary" data-profile-dialog="studentBarcode" aria-haspopup="dialog" aria-controls="studentBarcode"><i class="ri-barcode-line" aria-hidden="true"></i> <span>My Barcode</span></button>
    <button type="button" class="btn btn-secondary" data-profile-dialog="passwordSecurity" aria-haspopup="dialog" aria-controls="passwordSecurity"><i class="ri-key-2-line" aria-hidden="true"></i> <span>Change Password</span></button>
    <a class="btn btn-secondary" href="{{ route('student.face-enrollment.show') }}"><i class="ri-user-smile-line" aria-hidden="true"></i> <span>Face Enrollment</span></a>
</div>
<div class="card profile-card">
    <div class="card-header"><h3 class="card-title">Personal and Academic Information</h3></div>
    <div class="card-body">
            <div class="form-grid">
                <label>Student ID<input class="form-input" value="{{ $user->university_id }}" disabled></label>
                <label>Full Name<input class="form-input" value="{{ $user->full_name }}" disabled></label>
                <label>Program<input class="form-input" value="{{ $user->academicSection?->program ?? 'Not assigned' }}" disabled></label>
                <label>Year Level<input class="form-input" value="{{ $user->academicSection?->year_level ?? 'Not assigned' }}" disabled></label>
                <label>Section<input class="form-input" value="{{ $user->academicSection?->section ?? 'Not assigned' }}" disabled></label>
                <label>Role<input class="form-input" value="{{ $user->role }}" disabled></label>
                <label>Account Status<input class="form-input" value="{{ $user->status }}" disabled></label>
                <label>Email<input type="email" class="form-input" value="{{ $user->email }}" disabled></label>
            </div>
            <p class="table-secondary">Your student information is managed by the Administrator. Contact them to request a correction.</p>
    </div>
</div>
<dialog id="studentBarcode" class="table-detail-dialog barcode-card" aria-labelledby="studentBarcodeTitle">
    <header class="table-detail-dialog-header"><h2 id="studentBarcodeTitle">My Student Barcode</h2><button class="btn btn-secondary" type="button" data-close-profile-dialog autofocus>Close</button></header>
    <div class="card-header">
        <div><p>Present this PDF417 barcode to Camera A when recording attendance. It is assigned only to your account.</p></div>
        <a class="btn btn-secondary" href="{{ route('student.barcode.download') }}"><i class="ri-download-line"></i> Download PDF</a>
    </div>
    <div class="card-body">
        <div class="student-barcode-frame">
            <img src="{{ route('student.barcode.image') }}" alt="PDF417 attendance barcode" loading="lazy">
        </div>
        <p class="barcode-guidance"><i class="ri-shield-check-line"></i> Keep this barcode private and do not share screenshots or copies with other students.</p>
    </div>
</dialog>
<dialog class="table-detail-dialog password-card" id="passwordSecurity" aria-labelledby="passwordSecurityTitle">
    <header class="table-detail-dialog-header"><h2 id="passwordSecurityTitle">Password Security</h2><button class="btn btn-secondary" type="button" data-close-profile-dialog autofocus>Close</button></header>
    <div class="profile-dialog-intro"><div><p>{{ $user->canChangePasswordWithoutApproval() ? 'Your first password change does not require Administrator approval.' : 'Password changes after the first replacement require Administrator approval.' }}</p></div></div>
    <div class="table-detail-dialog-content">
        @if(session('password_change_success'))
            <div class="password-outcome password-outcome--success" role="status"><i class="ri-checkbox-circle-line" aria-hidden="true"></i><div><strong>Password changed successfully</strong><p>{{ session('password_change_success') }}</p></div></div>
        @elseif(session('password_change_error') || $errors->hasAny(['current_password', 'password', 'password_confirmation']))
            <div class="password-outcome password-outcome--error" role="alert"><i class="ri-error-warning-line" aria-hidden="true"></i><div><strong>{{ session('password_change_error') ? 'Password change could not be confirmed' : 'Password was not changed' }}</strong><p>{{ session('password_change_error') ?? 'Your current password is still active. Correct the fields below and try again.' }}</p></div></div>
        @endif
        @if($user->canChangePasswordWithoutApproval() || $passwordRequest?->status === 'approved')
            <form method="POST" action="{{ route('student.profile.change-password') }}" id="studentPasswordForm" data-common-passwords="{{ json_encode(\App\Rules\SecurePassword::COMMON_PASSWORDS) }}">@csrf
                <div class="form-grid password-grid">
                    <label for="studentCurrentPassword">Current Password<input id="studentCurrentPassword" type="password" name="current_password" class="form-input" autocomplete="current-password" aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}" aria-describedby="currentPasswordError" required><span class="password-field-error" id="currentPasswordError">@error('current_password'){{ $message }}@enderror</span></label>
                    <label for="studentNewPassword">New Password<input id="studentNewPassword" type="password" name="password" class="form-input" minlength="8" autocomplete="new-password" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="passwordRequirements newPasswordError" required><span class="password-field-error" id="newPasswordError">@error('password'){{ $message }}@enderror</span></label>
                    <label for="studentPasswordConfirmation">Confirm New Password<input id="studentPasswordConfirmation" type="password" name="password_confirmation" class="form-input" minlength="8" autocomplete="new-password" aria-describedby="passwordMatch passwordConfirmationError" required><span id="passwordMatch" class="password-match" aria-live="polite">Re-enter your new password.</span><span id="passwordConfirmationError" class="password-field-error">@error('password_confirmation'){{ $message }}@enderror</span></label>
                </div>
                <div class="password-checklist" id="passwordRequirements"><strong>Your new password must include:</strong><ul>
                    @foreach(['length' => 'At least 8 characters', 'uppercase' => 'An uppercase letter (A–Z)', 'number' => 'A number (0–9)', 'symbol' => 'A symbol, such as ! @ #', 'uncommon' => 'A password that is not commonly used'] as $key => $label)
                    <li data-password-rule="{{ $key }}"><span data-rule-state aria-hidden="true">○</span><span>{{ $label }}</span><span class="password-rule-status">Not checked</span></li>
                    @endforeach
                </ul></div>
                <p id="passwordFormStatus" class="password-form-status" role="status" aria-live="polite">Enter your new password to check its requirements.</p>
                <button class="btn btn-primary" type="submit" id="studentPasswordSubmit">Change Password</button>
            </form>
        @elseif($passwordRequest?->status === 'pending')
            <div class="request-state"><i class="ri-time-line"></i><div><strong>Request pending</strong><p>An Administrator must approve your request before the password form becomes available.</p></div></div>
        @else
            <form method="POST" action="{{ route('student.profile.password-change-request') }}">@csrf
                <p class="password-guidance">For security, request permission before changing your password again. Your current password remains active while waiting.</p>
                <button class="btn btn-secondary"><i class="ri-key-2-line"></i> Request Password Change</button>
            </form>
        @endif
    </div>
</dialog>
<script>
(() => {
    const dialogs = ['studentBarcode', 'passwordSecurity'].map(id => document.getElementById(id));
    const openFromHash = () => {
        const selected = dialogs.find(dialog => '#' + dialog.id === location.hash);
        if (!selected || selected.open) return;
        dialogs.filter(dialog => dialog.open).forEach(dialog => dialog.close());
        selected.showModal();
    };
    document.querySelectorAll('[data-profile-dialog]').forEach(button => {
        button.addEventListener('click', () => document.getElementById(button.dataset.profileDialog).showModal());
    });
    dialogs.forEach(dialog => {
        dialog.querySelector('[data-close-profile-dialog]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (location.hash === '#' + dialog.id) history.replaceState(history.state, '', location.pathname + location.search);
        });
    });
    window.addEventListener('hashchange', openFromHash);
    @if(session('password_change_success') || session('password_change_error') || $errors->hasAny(['current_password', 'password', 'password_confirmation']))
        document.getElementById('passwordSecurity').showModal();
    @else
        openFromHash();
    @endif
})();
</script>
@endsection

@section('extra-styles')
<style>
#passwordSecurity{scroll-margin-top:24px}.password-outcome{display:flex;align-items:flex-start;gap:12px;padding:16px;border:1px solid;border-radius:10px;margin-bottom:20px}.password-outcome i{font-size:1.5rem}.password-outcome strong{display:block}.password-outcome p{margin-top:4px;font-size:.85rem;line-height:1.5}.password-outcome--success{background:var(--vx-brand-soft);border-color:var(--vx-brand-border);color:var(--vx-success-strong)}.password-outcome--error{background:var(--vx-danger-soft);border-color:var(--vx-danger-border);color:var(--vx-danger-strong)}
.password-field-error,.password-match{font-size:.76rem;font-weight:400;line-height:1.5}.password-field-error,.password-match[data-state=unmet]{color:var(--vx-danger-strong)}.password-field-error:empty{display:none}.password-match[data-state=met]{color:var(--vx-success-strong)}.password-match{color:var(--vx-text-muted)}.password-card input[aria-invalid=true]{border-color:var(--vx-danger-strong)}
.password-checklist{padding:16px;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface-muted);font-size:.83rem}.password-checklist ul{list-style:none;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;padding:0;margin:12px 0 0}.password-checklist li{display:flex;align-items:baseline;gap:8px;color:var(--vx-text-muted)}.password-checklist li[data-state=met]{color:var(--vx-success-strong)}.password-checklist li[data-state=unmet]{color:var(--vx-danger-strong)}.password-rule-status{margin-left:auto;white-space:nowrap;font-size:.7rem}.password-form-status{margin:12px 0 16px;color:var(--vx-text-muted);font-size:.82rem;line-height:1.5}@media(max-width:700px){.password-checklist ul{grid-template-columns:1fr}}
</style>
<style>.student-profile-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;max-width:920px;margin:16px 0}.student-profile-actions > .btn{min-width:0;justify-content:center;text-align:center;white-space:normal}.profile-card{max-width:920px;border:1px solid var(--vx-border);box-shadow:0 4px 18px rgba(15,23,42,.04)}.profile-card+.profile-card{margin-top:18px}.card-body{padding:20px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-bottom:20px}.form-grid label{display:flex;flex-direction:column;gap:6px;color:var(--vx-text);font-size:.85rem;font-weight:600}.barcode-card .card-header{align-items:center;display:flex;justify-content:space-between;gap:16px}.barcode-card .card-header p,.password-card .card-header p,.password-guidance,.request-state p{margin:5px 0 0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.55}.student-barcode-frame{padding:14px;border:1px solid var(--vx-border);border-radius:14px;background:var(--vx-surface-muted)}.barcode-guidance{display:flex;align-items:flex-start;gap:8px;margin:13px 0 0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.5}.barcode-guidance i{color:var(--vx-brand);font-size:1rem}.password-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.password-guidance{margin:-5px 0 16px;padding:11px 13px;border:1px solid var(--vx-brand-border);border-radius:10px;background:var(--vx-brand-soft)}.request-state{display:flex;gap:12px;align-items:flex-start;padding:15px;border:1px solid var(--vx-warning-border);border-radius:11px;background:var(--vx-warning-soft);color:var(--vx-warning-strong)}.request-state i{font-size:1.3rem}.request-state p{color:var(--vx-warning-strong)}.form-input:disabled{background:var(--vx-surface-muted)}.alert-error{background:var(--vx-danger-soft);color:var(--vx-danger-strong)}@media(max-width:800px){.password-grid{grid-template-columns:1fr}}@media(max-width:700px){.form-grid{grid-template-columns:1fr}.barcode-card .card-header{align-items:flex-start;flex-direction:column}.student-barcode-frame{padding:7px}}
.table-detail-dialog .profile-dialog-intro{padding:14px 18px;border-bottom:1px solid var(--vx-border);display:grid;gap:10px;color:var(--vx-text-muted);font-size:.85rem}
.profile-dialog-intro p{margin:0}
.profile-dialog-intro .btn{justify-self:start}
.table-detail-dialog > .card-body{padding:16px 18px}
.student-barcode-frame{padding:clamp(12px,3vw,28px);background:#fff}
.student-barcode-frame img{display:block;width:100%;height:auto}
.password-card .password-guidance{margin:0 0 14px}
@media(max-width:480px){.barcode-card > .card-body{padding-inline:10px}.student-barcode-frame{padding:12px}.student-profile-actions{gap:6px}.student-profile-actions > .btn{min-height:52px;flex-direction:column;gap:4px;padding-inline:4px;font-size:.75rem;overflow-wrap:anywhere}}
</style>
@endsection
