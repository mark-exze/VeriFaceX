<!DOCTYPE html>
<html lang="en"><head>
@include('layouts.partials.brand-icons')
@include('layouts.partials.theme-init')
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('policy-title') - VeriFaceX</title>
@vite(['resources/css/design-system.css', 'resources/css/themes.css'])
</head><body class="vx-policy-page">
<main class="vx-policy-shell"><a class="vx-policy-back" href="{{ route('landing') }}">&larr; Back to VeriFaceX</a>
<article class="vx-policy-document"><header><span>VeriFaceX · Policies</span><h1>@yield('policy-title')</h1><p>Last updated: November 8, 2026</p></header><div class="vx-policy-content">@yield('policy-content')</div></article></main>
<x-system-footer />
</body></html>
