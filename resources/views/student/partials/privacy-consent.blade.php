<header class="privacy-consent-header">
    <span class="privacy-consent-symbol" aria-hidden="true">✓</span>
    <div><span class="consent-kicker">Your information, your choice</span><h1 id="privacyConsentTitle">Data Privacy and Biometric Consent</h1><p id="privacyConsentDescription">Review how VeriFaceX uses your information before continuing.</p></div>
</header>
<div class="privacy-consent-body">
    <div class="consent-summary">
        <article><strong>Attendance and identity</strong><span>Your university ID, account details, barcode credential and face templates support class verification and attendance records.</span></article>
        <article><strong>Camera and room activity</strong><span>Face enrollment uses your camera with permission. Room entry and exit counts support occupancy review; anonymous crossings do not identify a student.</span></article>
        <article><strong>Protected review</strong><span>Authorized staff access records for their roles. Re-enrollment photos are encrypted while awaiting review and deleted after approval or rejection.</span></article>
    </div>
    <details class="consent-read-more"><summary>Data handling and your choices</summary><div class="consent-expanded-terms">
        <p>Approved numerical face templates are used for verification. Where online and laboratory synchronization is enabled, approved templates may be stored in both installations and transferred through the authorized encrypted connection.</p>
        <p>Attendance and audit records follow institutional retention requirements. Private backups have separate retention, so deletion from the application does not immediately remove backup copies.</p>
        <p>You may request access, correction, consent withdrawal or deletion through the campus administrator, subject to applicable retention requirements. Contact your instructor or administrator about an alternative attendance arrangement before declining biometric processing.</p>
        <p>Declining signs you out. You can return later to review this notice. Camera permission is requested separately when you start enrollment.</p>
    </div></details>
    <form method="POST" action="{{ route('student.consent.store') }}" data-privacy-consent>@csrf
        <fieldset><legend>Please confirm each statement</legend>
            <label><input type="checkbox" name="privacy_consent" value="1" required><span>I have read and understood the Privacy Policy and Terms of Use provided below.</span></label>
            <label><input type="checkbox" name="biometric_consent" value="1" required><span>I explicitly consent to authorized facial-template and reference-image processing for attendance verification.</span></label>
            <label><input type="checkbox" name="monitoring_consent" value="1" required><span>I understand that room entry and exit events may be recorded during scheduled classes.</span></label>
        </fieldset>
        <details class="consent-read-more"><summary>Privacy Policy</summary>@include('shared.policies.privacy')</details>
        <details class="consent-read-more"><summary>Terms of Use</summary>@include('shared.policies.terms')</details>
        <p class="privacy-consent-progress" data-consent-progress role="status" aria-live="polite">Check all three statements to continue.</p>
        <div class="privacy-consent-actions"><button class="btn btn-secondary" type="submit" form="privacyDeclineForm" formnovalidate>Decline and Sign Out</button><button class="btn btn-primary" type="submit" data-consent-confirm>Confirm and Continue</button></div>
    </form>
    <form id="privacyDeclineForm" method="POST" action="{{ route('logout') }}">@csrf</form>
</div>
@vite(['resources/css/privacy-consent.css', 'resources/js/privacy-consent.js'])
