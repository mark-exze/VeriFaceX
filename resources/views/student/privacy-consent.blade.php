<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.brand-icons')
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Consent - VeriFaceX</title>
    @vite('resources/css/design-system.css')
</head>
<body class="consent-page">
<main class="consent-shell">
    <section class="card consent-panel">
        @include('student.partials.privacy-consent')
    </section>
</main>

</body></html>
