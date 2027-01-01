@props(['landing' => false])
@if($landing)
<footer {{ $attributes->class(['vx-landing-footer']) }}>
    <div class="container footer-main">
        <div class="footer-overview"><div class="footer-brand"><img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo"><span>VeriFaceX</span></div><p class="footer-copy">Intelligent attendance and facial entry monitoring for Visayas State University Alangalang.</p></div>
        <div class="footer-col"><h3>Explore</h3><div class="footer-links"><a href="#features">Features</a><a href="#how-it-works">How It Works</a><a href="#about">About</a><a href="#team">Team</a><a href="{{ route('login') }}">Login</a></div></div>
        <div class="footer-col"><h3>Contact &amp; Policies</h3><div class="contact"><i class="ri-map-pin-line" aria-hidden="true"></i><span>Visayas State University Alangalang, Leyte</span></div><div class="contact"><i class="ri-customer-service-2-line" aria-hidden="true"></i><span>Contact an authorized VeriFaceX administrator for account, attendance, or privacy concerns.</span></div><div class="footer-links"><a href="{{ route('privacy') }}" data-policy-dialog="privacy">Privacy Policy</a><a href="{{ route('terms') }}" data-policy-dialog="terms">Terms of Use</a></div></div>
    </div>
    <div class="container footer-bottom"><span>&copy; {{ date('Y') }} VeriFaceX. All rights reserved.</span><span>BS Information Technology Capstone Project</span></div>
</footer>
@else
<footer {{ $attributes->class(['vx-system-footer']) }}>
    <span class="vx-footer-institution">Visayas State University Alangalang</span>
    <nav aria-label="Policies" class="vx-footer-policies"><a href="{{ route('privacy') }}" data-policy-dialog="privacy">Privacy Policy</a><a href="{{ route('terms') }}" data-policy-dialog="terms">Terms of Use</a></nav>
    <small>&copy; {{ date('Y') }} VeriFaceX. All rights reserved.</small>
</footer>
@endif
@once
@foreach(['privacy' => 'Privacy Policy', 'terms' => 'Terms of Use'] as $policy => $title)
<dialog class="vx-policy-dialog" id="vx-policy-{{ $policy }}" aria-labelledby="vx-policy-title-{{ $policy }}">
    <div class="vx-policy-dialog-heading"><div><span>VeriFaceX · Policies</span><h2 id="vx-policy-title-{{ $policy }}">{{ $title }}</h2><p>Last updated: November 8, 2026</p></div></div>
    <div class="vx-policy-dialog-body">@include('shared.policies.'.$policy)</div>
    <div class="vx-policy-dialog-actions"><button type="button" data-policy-close>Close</button></div>
</dialog>
@endforeach
<script>
(() => {
    let trigger = null;
    let previousOverflow = '';
    document.querySelectorAll('[data-policy-dialog]').forEach(link => link.addEventListener('click', event => {
        const dialog = document.getElementById('vx-policy-' + link.dataset.policyDialog);
        if (!dialog?.showModal) return;
        event.preventDefault();
        if (document.querySelector('.vx-policy-dialog[open]')) return;
        trigger = link;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        dialog.showModal();
        dialog.querySelector('[data-policy-close]').focus();
    }));
    document.querySelectorAll('.vx-policy-dialog').forEach(dialog => {
        dialog.querySelectorAll('[data-policy-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => {
            document.body.style.overflow = previousOverflow;
            trigger?.focus();
            trigger = null;
        });
    });
})();
</script>
@endonce
