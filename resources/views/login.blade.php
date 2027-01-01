<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.brand-icons')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - VeriFaceX</title>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    @vite(['resources/css/password-fields.css', 'resources/js/password-fields.js'])
    <style>
        :root{--deep:#05271e;--green:#007a52;--mint:#dff8eb;--gold:#f3c94f;--ink:#12231d;--muted:#687a72;--line:#dce8e2}
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Manrope', sans-serif; min-height: 100vh; color:var(--ink); background:#edf5f1; }

        .login-container {
            display: flex;
            min-height: 100vh;
        }

        .left-panel {
            flex: 1;
            background: radial-gradient(circle at 25% 28%,rgba(0,175,117,.22),transparent 28%),linear-gradient(135deg, rgba(4, 43, 32, .98), rgba(5, 38, 42, .94)), url("{{ asset('images/bg-building.webp') }}");
            background-size: cover;
            background-position: center;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
            padding: 96px clamp(40px,7vw,110px) 54px;
            color: white;
            text-align: left;
            position: relative;
        }

        .back-btn {
            position: absolute;
            top: 28px;
            left: clamp(28px,4vw,58px);
            display: flex;
            align-items: center;
            gap: 8px;
            color: white;
            text-decoration: none;
            font-size: 1rem;
            font-weight: 500;
            z-index: 2;
            padding: 8px 16px;
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 999px;
            transition: all 0.2s;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.1);
            border-color: rgba(255,255,255,0.5);
        }

        .logo {
            width: 62px;
            height: 62px;
            background: rgba(255,255,255,.1);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 18px;
            margin-left: 0;
            border: 1px solid rgba(255,255,255,0.2);
        }

        .logo img {
            width: 54px;
            height: 54px;
        }

        .system-name {
            font-size: clamp(2.7rem,5vw,5.2rem);
            font-weight: 800;
            letter-spacing:-.06em;
            line-height:1;
            margin-bottom: 5px;
            margin-left: 0;
        }

        .tagline {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 30px;
            margin-left: 0;
            color:#9aebc4;
        }

        .description {
            max-width: 400px;
            font-size: 1rem;
            line-height: 1.6;
            opacity: 0.85;
            margin-bottom: 40px;
            margin-left: 0;
        }

        .features {
            text-align: left;
            max-width: 350px;
            margin-left: 0;
        }

        .features li {
            list-style: none;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1rem;
        }

        .features li i {
            color: #75efb5;
        }

        .vsu-note {
            margin-top: 40px;
            font-size: 0.95rem;
            opacity: 0.7;
            margin-left: 0;
        }

        .right-panel {
            flex: 1;
            display: grid;
            grid-template-rows: minmax(0, 1fr) auto;
            justify-items: center;
            align-items: center;
            position:relative;
            padding: 48px 48px 18px;
            background:linear-gradient(rgba(0,122,82,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(0,122,82,.035) 1px,transparent 1px),#f7fbf9;
            background-size:32px 32px;
        }

        .login-card {
            width: 100%;
            max-width: 460px;
            background: white;
            border:1px solid var(--line);
            border-radius: 4px 26px 26px;
            padding: 44px;
            box-shadow: 0 30px 80px rgba(5,39,30,.12);
        }

        .card-title {
            font-size: 2.3rem;
            font-weight: 800;
            color: var(--ink);
            letter-spacing:-.045em;
            margin-bottom: 5px;
        }

        .card-subtitle {
            color: var(--muted);
            margin-bottom: 25px;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #334155;
            font-size: 1rem;
        }

        .form-input {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: border-color 0.2s;
        }

        .form-input:focus {
            outline: none;
            border-color: var(--green);
            box-shadow:0 0 0 4px rgba(0,122,82,.1);
        }

        .login-btn {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #006341 0%, #008f4c 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .login-btn:hover {
            background: linear-gradient(135deg, #005233 0%, #006341 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 99, 65, 0.3);
        }

        .login-btn:disabled {
            background: #94a3b8;
            cursor: not-allowed;
        }

        .forgot-link {
            display: block;
            text-align: center;
            margin-top: 15px;
            color: #64748b;
            font-size: 1rem;
            text-decoration: none;
        }

        .forgot-link:hover {
            color: #006341;
        }

        .info-text {
            text-align: center;
            margin-top: 20px;
            font-size: 0.9rem;
            color: #94a3b8;
        }

        .error-message {
            background: #fee2e2;
            color: #dc2626;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.875rem;
            display: none;
        }

        .error-message.show {
            display: block;
        }

        .portal-kicker{display:flex;align-items:center;gap:8px;margin-bottom:12px;color:var(--green);font-size:.68rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase}.portal-kicker:before{content:"";width:26px;height:2px;background:var(--gold)}
        .secure-note{display:flex;align-items:center;gap:10px;margin-top:22px;padding:12px 14px;border-radius:12px;color:#486158;background:#f0f8f4;font-size:.76rem}.secure-note i{color:var(--green);font-size:1.1rem}
        .left-panel:after{content:"VF/X";position:absolute;right:5%;bottom:1%;color:rgba(255,255,255,.035);font-size:10rem;font-weight:800;line-height:1}.system-mark{display:flex;gap:8px;margin-top:34px}.system-mark span{width:34px;height:4px;border-radius:99px;background:rgba(255,255,255,.18)}.system-mark span:first-child{width:72px;background:var(--gold)}
        .login-footer {width:100%;padding-top:18px;text-align:center;color:#71827a;font-size:.72rem;line-height:1.5}

        .login-footer a {
            color: #006341;
            text-decoration: none;
        }

        @media (max-width: 768px) {
            .login-container {
                flex-direction: column;
            }

            .left-panel {
                min-height:310px;
                padding: 82px 28px 34px;
            }

            .system-name {
                font-size: 1.75rem;
            }

            .description {
                display: none;
            }

            .features {
                display: none;
            }

            .right-panel {
                padding: 30px 20px 18px;
            }

            .login-card {
                padding: 30px 24px;
            }
            .login-footer{padding-top:16px}.left-panel:after{font-size:6rem}
        }
    </style>
    @vite('resources/css/design-system.css')
    <style>
        .left-panel{overflow:hidden;isolation:isolate}
        .left-panel:before{content:'';position:absolute;width:390px;height:390px;border:1px solid rgba(142,231,189,.12);border-radius:50%;top:-180px;right:-100px;box-shadow:0 0 0 55px rgba(142,231,189,.025),0 0 0 110px rgba(142,231,189,.02);z-index:-1;pointer-events:none}
        .login-brand{display:flex;align-items:center;gap:14px;margin-bottom:18px}
        .login-brand .logo{width:86px;height:86px;flex:0 0 86px;border:0;background:transparent;border-radius:0;margin:0}
        .login-brand .logo img{width:86px!important;height:86px!important;max-width:none;object-fit:contain;filter:drop-shadow(0 4px 16px rgba(52,220,151,.18))}
        .login-brand .system-name{font-size:clamp(2.6rem,4.3vw,4.6rem);margin:0;letter-spacing:-.055em}
        .brand-eyebrow{display:block;margin-bottom:7px;color:#9aebc4;font-size:.65rem;letter-spacing:.17em;font-weight:700;text-transform:uppercase}
        .left-panel .tagline{max-width:470px;font-size:1rem;line-height:1.6;margin-bottom:22px}
        .left-panel .description{font-size:.88rem;line-height:1.8;max-width:440px}
        .left-panel .features{padding:18px 0;margin:18px 0;border-top:1px solid rgba(154,235,196,.16);border-bottom:1px solid rgba(154,235,196,.16)}
        .left-panel .features li{font-size:.82rem;margin-bottom:12px;line-height:1.55}
        .left-panel .features li:last-child{margin-bottom:0}
        .right-panel{background:radial-gradient(ellipse at 85% 12%,rgba(19,145,98,.07),transparent 42%),var(--vx-surface);position:relative}
        .login-card{position:relative;border-radius:22px!important;border-top:3px solid var(--vx-brand)!important;box-shadow:0 18px 65px rgba(14,62,43,.09)!important}
        .signin-symbol{display:grid;place-items:center;width:48px;height:48px;margin-bottom:20px;border:1px solid var(--vx-border);border-radius:14px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:1.45rem}
        .login-card .card-title{font-size:1.8rem!important;font-weight:800;letter-spacing:-.035em;line-height:1.2;margin:10px 0}
        .login-card .card-subtitle{font-size:.88rem!important;line-height:1.65}
        .login-card .form-input{min-height:48px;border-radius:10px!important}
        .login-card .login-btn{min-height:48px;border-radius:10px;display:flex;justify-content:center;align-items:center;gap:10px}
        .login-card .login-btn:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(8,122,85,.2)}
        .login-card .info-text{font-size:.75rem;line-height:1.6}
        .right-panel>.vx-system-footer{background:transparent;width:100%;padding:14px 0;gap:8px 14px;justify-content:center;text-align:center}
        .right-panel>.vx-system-footer .vx-footer-institution{width:100%}
        @media(max-width:1100px){.login-brand{gap:8px}.login-brand .logo{width:66px;height:66px;flex-basis:66px}.login-brand .logo img{width:66px!important;height:66px!important}}
        @media(max-width:768px){.login-brand{justify-content:center}.login-brand .system-name{font-size:2.7rem}.brand-eyebrow{text-align:left}.left-panel .tagline{margin-inline:auto}.signin-symbol{width:42px;height:42px;margin-bottom:14px}.login-card .card-title{font-size:1.55rem!important}}
        @media(prefers-reduced-motion:reduce){.login-card .login-btn{transition:none}.login-card .login-btn:hover{transform:none}}
    </style>
</head>
<body>
    <div class="login-container">
        <div class="left-panel">
            <a href="{{ route('landing') }}" class="back-btn">
                <i class="ri-arrow-left-line"></i> Back
            </a>
            <div class="login-brand"><div class="logo">
                <img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo">
            </div><div><span class="brand-eyebrow">Connected campus attendance</span>
            <div class="system-name">VeriFace<span style="color:#8ee7bd">X</span></div></div></div>
            <div class="tagline">Intelligent Attendance and Facial Entry Tracking System</div>
            <p class="description">A multi-layered verification system combining barcode identification, target-only facial verification, and local facial visibility guidance.</p>
            <ul class="features">
                <li><i class="ri-check-line"></i> Barcode scanning for rapid identification</li>
                <li><i class="ri-check-line"></i> Facial verification with capture-quality guidance</li>
                <li><i class="ri-check-line"></i> Real-time occupancy monitoring</li>
                <li><i class="ri-check-line"></i> Occupancy mismatch and possible entry anomaly monitoring</li>
                <li><i class="ri-check-line"></i> Consent-based biometric enrollment</li>
            </ul>
            <div class="system-mark" aria-hidden="true"><span></span><span></span><span></span></div>
            <div class="vsu-note">Visayas State University - Alangalang</div>
        </div>

        <div class="right-panel">
            <div class="login-card">
                <div class="signin-symbol" aria-hidden="true"><svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M12 3 4 6v6c0 4 4 7 8 9 4-2 8-5 8-9V6l-8-3Z"/><path d="m8.5 12 2.3 2.3 4.7-4.6"/></svg></div>
                <p class="portal-kicker">Secure portal access</p>
                <h1 class="card-title">Welcome Back</h1>
                <p class="card-subtitle">Use your university credentials to continue.</p>

                @if(session('error') || $errors->any())
                <div class="error-message show" role="alert">{{ session('error') ?? $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('login') }}" id="loginForm">
                    @csrf

                    <div class="form-group">
                        <label class="form-label" for="login">University ID or Email</label>
                        <input type="text" id="login" name="login" class="form-input" value="{{ old('login') }}" autocomplete="username" maxlength="255" spellcheck="false" placeholder="A20-01-00000 or you@vsu.edu.ph" title="Enter your student ID in the Axx-xx-xxxxx format, or your email address." required autofocus>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" class="form-input" autocomplete="current-password" placeholder="Enter your password" required>
                        </div>
                    </div>

                    <button type="submit" class="login-btn" id="loginButton">Sign In</button>
                </form>
                <div class="secure-note"><i class="ri-shield-check-line"></i><span>Your access is protected by role-based authentication.</span></div>
                <p class="info-text">Need account assistance? Contact an authorized VeriFaceX administrator.</p>
            </div>
            <x-system-footer />
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', function () {
            const button = document.getElementById('loginButton');
            button.disabled = true;
            button.textContent = 'Signing in…';
        });
    </script>
</body>
</html>
