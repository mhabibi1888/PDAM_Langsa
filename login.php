<?php
/**
 * Halaman Login
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect(BASE_URL . '/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Permintaan tidak valid. Silakan coba lagi.';
    } else {
        $result = doLogin(
            trim($_POST['username'] ?? ''),
            $_POST['password']     ?? ''
        );

        if ($result === true) {
            $ref = $_GET['ref'] ?? (BASE_URL . '/dashboard.php');
            // Pastikan ref adalah URL internal
            if (strpos($ref, BASE_URL) !== 0) {
                $ref = BASE_URL . '/dashboard.php';
            }
            redirect($ref);
        } else {
            $error = $result;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — PERUMDA Air Minum Tirta Keumueneng Kota Langsa</title>
    <!-- Favicon -->
    <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/img/logo.jpg">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        /* ===== ROOT & RESET ===== */
        :root {
            --ocean-dark: #0a1628;
            --ocean-deep: #0d2137;
            --ocean-mid: #0f3460;
            --ocean-light: #16538d;
            --ocean-bright: #1a6fb5;
            --ocean-glow: #3da5d9;
            --ocean-surface: #7ec8e3;
            --foam-white: #e8f4f8;
            --accent-cyan: #00e5ff;
            --accent-teal: #00bfa5;
            --glass-white: rgba(255,255,255,0.08);
            --glass-border: rgba(255,255,255,0.12);
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {
            height: 100%;
            overflow: hidden;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        body {
            background: var(--ocean-dark);
            color: #f0f6fa;
        }

        /* ===== MAIN LAYOUT ===== */
        .login-wrapper {
            display: flex;
            height: 100vh;
            width: 100vw;
        }

        /* ===== LEFT PANEL — VISUAL ===== */
        .visual-panel {
            position: relative;
            width: 60%;
            background: linear-gradient(165deg, var(--ocean-dark) 0%, var(--ocean-deep) 25%, var(--ocean-mid) 55%, var(--ocean-light) 100%);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        /* Subtle radial glow */
        .visual-panel::before {
            content: '';
            position: absolute;
            width: 800px; height: 800px;
            background: radial-gradient(circle, rgba(0,229,255,0.08) 0%, transparent 70%);
            top: 10%; left: 20%;
            pointer-events: none;
        }

        /* Grid pattern overlay */
        .grid-overlay {
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
            background-size: 60px 60px;
            pointer-events: none;
        }

        /* ===== WATER DROP HERO ===== */
        .water-drop-hero {
            position: relative;
            z-index: 2;
            text-align: center;
            margin-bottom: 2rem;
            animation: heroFloat 6s ease-in-out infinite;
        }

        @keyframes heroFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-15px); }
        }

        .drop-container {
            position: relative;
            width: 160px; height: 160px;
            margin: 0 auto 1.5rem;
        }

        .drop-icon {
            font-size: 7rem;
            background: linear-gradient(135deg, var(--accent-cyan), var(--ocean-glow), var(--accent-teal));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            filter: drop-shadow(0 0 40px rgba(0,229,255,0.3));
            position: relative;
            z-index: 1;
        }

        /* Ripple rings around drop */
        .drop-ring {
            position: absolute;
            border: 2px solid rgba(0,229,255,0.15);
            border-radius: 50%;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            animation: ringPulse 4s ease-out infinite;
        }
        .drop-ring:nth-child(2) { width: 120px; height: 120px; animation-delay: 0s; }
        .drop-ring:nth-child(3) { width: 170px; height: 170px; animation-delay: 1s; }
        .drop-ring:nth-child(4) { width: 220px; height: 220px; animation-delay: 2s; }

        @keyframes ringPulse {
            0% { opacity: 0.6; transform: translate(-50%, -50%) scale(0.8); }
            100% { opacity: 0; transform: translate(-50%, -50%) scale(1.4); }
        }

        /* ===== COMPANY BRANDING ===== */
        .brand-text {
            position: relative;
            z-index: 2;
            text-align: center;
        }

        .brand-text h1 {
            font-family: 'Playfair Display', serif;
            font-size: 2.6rem;
            font-weight: 800;
            letter-spacing: 1px;
            background: linear-gradient(135deg, #ffffff 0%, var(--ocean-surface) 50%, var(--accent-cyan) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.4rem;
            line-height: 1.2;
        }

        .brand-text .subtitle {
            font-size: 1.05rem;
            font-weight: 300;
            color: var(--ocean-surface);
            letter-spacing: 6px;
            text-transform: uppercase;
            opacity: 0.85;
        }

        /* ===== STATS ROW ===== */
        .stats-row {
            display: flex;
            gap: 2rem;
            margin-top: 3rem;
            position: relative;
            z-index: 2;
        }

        .stat-card {
            background: var(--glass-white);
            border: 1px solid var(--glass-border);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 1.2rem 1.5rem;
            text-align: center;
            min-width: 130px;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 30px rgba(0,229,255,0.12);
        }

        .stat-card .stat-icon {
            font-size: 1.5rem;
            color: var(--accent-cyan);
            margin-bottom: 0.4rem;
        }

        .stat-card .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #fff;
        }

        .stat-card .stat-label {
            font-size: 0.72rem;
            color: var(--ocean-surface);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 2px;
        }

        /* ===== FLOATING BUBBLES ===== */
        .bubbles-container {
            position: absolute;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
            z-index: 1;
        }

        .bubble {
            position: absolute;
            bottom: -20%;
            border-radius: 50%;
            background: radial-gradient(circle at 30% 30%, rgba(255,255,255,0.12), rgba(0,229,255,0.06));
            border: 1px solid rgba(255,255,255,0.08);
            animation: bubbleRise linear infinite;
        }

        .bubble:nth-child(1)  { width:18px; height:18px; left:8%;  animation-duration:12s; animation-delay:0s; }
        .bubble:nth-child(2)  { width:12px; height:12px; left:15%; animation-duration:14s; animation-delay:2s; }
        .bubble:nth-child(3)  { width:24px; height:24px; left:25%; animation-duration:11s; animation-delay:1s; }
        .bubble:nth-child(4)  { width:10px; height:10px; left:35%; animation-duration:16s; animation-delay:3s; }
        .bubble:nth-child(5)  { width:20px; height:20px; left:45%; animation-duration:13s; animation-delay:0.5s; }
        .bubble:nth-child(6)  { width:14px; height:14px; left:55%; animation-duration:15s; animation-delay:4s; }
        .bubble:nth-child(7)  { width:22px; height:22px; left:65%; animation-duration:10s; animation-delay:1.5s; }
        .bubble:nth-child(8)  { width:8px;  height:8px;  left:72%; animation-duration:17s; animation-delay:2.5s; }
        .bubble:nth-child(9)  { width:16px; height:16px; left:80%; animation-duration:12s; animation-delay:3.5s; }
        .bubble:nth-child(10) { width:26px; height:26px; left:90%; animation-duration:14s; animation-delay:0.8s; }
        .bubble:nth-child(11) { width:11px; height:11px; left:20%; animation-duration:18s; animation-delay:5s; }
        .bubble:nth-child(12) { width:15px; height:15px; left:50%; animation-duration:11s; animation-delay:6s; }

        @keyframes bubbleRise {
            0%   { transform: translateY(0) scale(1); opacity: 0; }
            10%  { opacity: 0.7; }
            90%  { opacity: 0.3; }
            100% { transform: translateY(-120vh) scale(0.4); opacity: 0; }
        }

        /* ===== CSS WAVES ===== */
        .wave-container {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 180px;
            z-index: 3;
            overflow: hidden;
        }

        .wave {
            position: absolute;
            bottom: 0;
            left: -5%;
            width: 110%;
            height: 100%;
            animation: waveMove linear infinite;
        }

        .wave svg { width: 100%; height: 100%; }

        .wave:nth-child(1) { animation-duration: 8s; opacity: 0.25; }
        .wave:nth-child(2) { animation-duration: 12s; animation-direction: reverse; opacity: 0.15; bottom: -10px; }
        .wave:nth-child(3) { animation-duration: 16s; opacity: 0.1; bottom: -20px; }

        @keyframes waveMove {
            0%   { transform: translateX(0); }
            50%  { transform: translateX(-20%); }
            100% { transform: translateX(0); }
        }

        /* ===== RIGHT PANEL — FORM ===== */
        .form-panel {
            width: 40%;
            background: linear-gradient(180deg, #fafcff 0%, #f0f5fa 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 3rem;
            position: relative;
            overflow-y: auto;
        }

        .form-panel::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -30%;
            width: 500px; height: 500px;
            background: radial-gradient(circle, rgba(61,165,217,0.06) 0%, transparent 70%);
            pointer-events: none;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
        }

        .welcome-section {
            margin-bottom: 2.2rem;
        }

        .welcome-section .welcome-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, rgba(26,111,181,0.08), rgba(0,229,255,0.08));
            color: var(--ocean-bright);
            font-size: 0.78rem;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 100px;
            margin-bottom: 1rem;
            letter-spacing: 0.5px;
        }

        .welcome-section h2 {
            font-family: 'Inter', sans-serif;
            font-size: 1.85rem;
            font-weight: 800;
            color: var(--ocean-dark);
            margin-bottom: 0.4rem;
        }

        .welcome-section p {
            color: #6b7b8d;
            font-size: 0.92rem;
            font-weight: 400;
        }

        /* ===== ERROR ALERT ===== */
        .alert-error {
            background: linear-gradient(135deg, #fff5f5, #ffe8e8);
            border: 1px solid #fecaca;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            border-radius: 12px;
            padding: 0.85rem 1rem;
            font-size: 0.85rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 1.5rem;
            animation: shakeX 0.5s ease;
        }
        .alert-error i { font-size: 1.1rem; color: #ef4444; }

        @keyframes shakeX {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-6px); }
            40%, 80% { transform: translateX(6px); }
        }

        /* ===== FLOATING LABEL INPUTS ===== */
        .input-group-custom {
            position: relative;
            margin-bottom: 1.4rem;
        }

        .input-group-custom .input-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.15rem;
            color: #94a3b8;
            z-index: 4;
            transition: color 0.3s ease;
            pointer-events: none;
        }

        .input-group-custom input {
            width: 100%;
            padding: 1rem 3rem 1rem 3rem;
            font-size: 0.95rem;
            font-weight: 400;
            color: var(--ocean-dark);
            background: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 14px;
            outline: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-family: 'Inter', sans-serif;
        }

        .input-group-custom input:hover {
            border-color: #cbd5e1;
        }

        .input-group-custom input:focus {
            border-color: var(--ocean-bright);
            box-shadow: 0 0 0 4px rgba(26,111,181,0.1);
        }

        .input-group-custom input:focus ~ .input-icon {
            color: var(--ocean-bright);
        }

        .input-group-custom label {
            position: absolute;
            left: 3rem;
            top: 50%;
            transform: translateY(-50%);
            font-size: 0.92rem;
            color: #94a3b8;
            pointer-events: none;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            background: transparent;
            padding: 0 4px;
            z-index: 3;
        }

        .input-group-custom input:focus ~ label,
        .input-group-custom input:not(:placeholder-shown) ~ label {
            top: 0;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--ocean-bright);
            background: #ffffff;
            transform: translateY(-50%);
        }

        /* Password toggle */
        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            font-size: 1.15rem;
            z-index: 4;
            padding: 4px;
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .toggle-password:hover { color: var(--ocean-bright); background: rgba(26,111,181,0.06); }

        /* ===== REMEMBER ME ===== */
        .form-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 1.8rem;
        }

        .custom-check {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            user-select: none;
        }

        .custom-check input[type="checkbox"] {
            display: none;
        }

        .checkmark {
            width: 20px; height: 20px;
            border: 2px solid #cbd5e1;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s ease;
            flex-shrink: 0;
        }

        .checkmark i {
            font-size: 0.75rem;
            color: transparent;
            transition: color 0.2s ease;
        }

        .custom-check input:checked ~ .checkmark {
            background: linear-gradient(135deg, var(--ocean-bright), var(--ocean-glow));
            border-color: var(--ocean-bright);
        }

        .custom-check input:checked ~ .checkmark i {
            color: #ffffff;
        }

        .custom-check .check-label {
            font-size: 0.85rem;
            color: #64748b;
            font-weight: 450;
        }

        /* ===== LOGIN BUTTON ===== */
        .btn-login {
            width: 100%;
            padding: 0.95rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            color: #ffffff;
            background: linear-gradient(135deg, var(--ocean-mid) 0%, var(--ocean-bright) 50%, var(--ocean-glow) 100%);
            background-size: 200% 200%;
            border: none;
            border-radius: 14px;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            font-family: 'Inter', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-login:hover {
            background-position: 100% 0;
            transform: translateY(-2px);
            box-shadow: 0 12px 35px rgba(26,111,181,0.35);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .btn-login:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
        }

        /* Ripple effect */
        .btn-login .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(255,255,255,0.35);
            transform: scale(0);
            animation: rippleAnim 0.6s ease-out;
            pointer-events: none;
        }

        @keyframes rippleAnim {
            to { transform: scale(4); opacity: 0; }
        }

        .btn-login .spinner-border {
            width: 1.1rem; height: 1.1rem;
            border-width: 2px;
        }

        /* ===== DIVIDER ===== */
        .divider-line {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 1.8rem 0;
            color: #94a3b8;
            font-size: 0.78rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .divider-line::before, .divider-line::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, transparent, #e2e8f0, transparent);
        }

        /* ===== REGISTER LINK ===== */
        .register-link {
            text-align: center;
        }

        .register-link p {
            color: #64748b;
            font-size: 0.88rem;
        }

        .register-link a {
            color: var(--ocean-bright);
            font-weight: 600;
            text-decoration: none;
            position: relative;
            transition: color 0.3s ease;
        }

        .register-link a::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 2px;
            background: linear-gradient(90deg, var(--ocean-bright), var(--accent-cyan));
            border-radius: 2px;
            transition: width 0.3s ease;
        }

        .register-link a:hover { color: var(--ocean-glow); }
        .register-link a:hover::after { width: 100%; }

        /* ===== FOOTER ===== */
        .login-footer {
            position: absolute;
            bottom: 1.5rem;
            left: 0;
            width: 100%;
            text-align: center;
            color: #94a3b8;
            font-size: 0.75rem;
        }

        .login-footer .version {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: rgba(148,163,184,0.1);
            padding: 3px 10px;
            border-radius: 100px;
            margin-top: 4px;
            font-size: 0.7rem;
            font-weight: 500;
        }

        /* ===== ENTRANCE ANIMATIONS ===== */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeInLeft {
            from { opacity: 0; transform: translateX(-40px); }
            to   { opacity: 1; transform: translateX(0); }
        }

        .animate-in {
            animation: fadeInUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .animate-in-left {
            animation: fadeInLeft 0.8s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }
        .delay-4 { animation-delay: 0.4s; }
        .delay-5 { animation-delay: 0.5s; }
        .delay-6 { animation-delay: 0.6s; }

        /* ===== MOBILE HEADER (hidden on desktop) ===== */
        .mobile-header {
            display: none;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 991.98px) {
            .login-wrapper {
                flex-direction: column;
                overflow-y: auto;
            }

            .visual-panel {
                display: none;
            }

            .mobile-header {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                background: linear-gradient(165deg, var(--ocean-dark), var(--ocean-mid), var(--ocean-light));
                padding: 2.5rem 1.5rem 3.5rem;
                position: relative;
                overflow: hidden;
                min-height: 220px;
            }

            .mobile-header .bubbles-container { z-index: 0; }
            .mobile-header .grid-overlay { z-index: 0; }

            .mobile-header .mobile-drop {
                font-size: 3.5rem;
                background: linear-gradient(135deg, var(--accent-cyan), var(--ocean-glow));
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                filter: drop-shadow(0 0 20px rgba(0,229,255,0.3));
                margin-bottom: 0.6rem;
                position: relative;
                z-index: 2;
                animation: heroFloat 6s ease-in-out infinite;
            }

            .mobile-header h1 {
                font-family: 'Playfair Display', serif;
                font-size: 1.4rem;
                font-weight: 800;
                color: #ffffff;
                text-align: center;
                position: relative;
                z-index: 2;
            }

            .mobile-header .subtitle {
                font-size: 0.72rem;
                letter-spacing: 4px;
                color: var(--ocean-surface);
                text-transform: uppercase;
                opacity: 0.8;
                margin-top: 0.3rem;
                position: relative;
                z-index: 2;
            }

            /* Mobile wave */
            .mobile-header .wave-container {
                height: 60px;
            }

            .form-panel {
                width: 100%;
                flex: 1;
                padding: 2rem 1.5rem 4rem;
                border-radius: 0;
                min-height: auto;
            }

            .login-card {
                max-width: 100%;
            }

            .welcome-section {
                margin-bottom: 1.5rem;
            }

            .welcome-section h2 {
                font-size: 1.5rem;
            }

            .login-footer {
                position: relative;
                bottom: auto;
                margin-top: 2rem;
            }
        }

        @media (max-width: 575.98px) {
            .form-panel {
                padding: 1.5rem 1.2rem 3.5rem;
            }
        }

        /* ===== SCROLLBAR ===== */
        .form-panel::-webkit-scrollbar { width: 4px; }
        .form-panel::-webkit-scrollbar-track { background: transparent; }
        .form-panel::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="login-wrapper">

        <!-- ===== MOBILE HEADER ===== -->
        <div class="mobile-header">
            <div class="grid-overlay"></div>
            <div class="bubbles-container">
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
            </div>
            <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo" class="rounded-circle shadow-sm" style="width: 68px; height: 68px; object-fit: contain; background: #fff; padding: 4px; margin-bottom: 10px; z-index: 2; position: relative;">
            <h1>PERUMDA Air Minum Kota Langsa</h1>
            <span class="subtitle">Tirta Keumueneng</span>
            <div class="wave-container">
                <div class="wave">
                    <svg viewBox="0 0 1440 120" preserveAspectRatio="none">
                        <path d="M0,60 C360,120 720,0 1080,60 C1260,90 1380,50 1440,60 L1440,120 L0,120Z" fill="rgba(250,252,255,0.95)"/>
                    </svg>
                </div>
            </div>
        </div>

        <!-- ===== LEFT VISUAL PANEL (Desktop) ===== -->
        <div class="visual-panel">
            <div class="grid-overlay"></div>

            <!-- Floating Bubbles -->
            <div class="bubbles-container">
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
                <div class="bubble"></div><div class="bubble"></div><div class="bubble"></div>
            </div>

            <!-- Water Drop Hero / Logo -->
            <div class="water-drop-hero animate-in-left delay-1">
                <div class="drop-container" style="background: #fff; border-radius: 50%; padding: 10px; width: 90px; height: 90px; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 25px rgba(0,0,0,0.15);">
                    <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo PERUMDA AM" style="width: 100%; height: 100%; object-fit: contain; border-radius: 50%;">
                    <div class="drop-ring"></div>
                    <div class="drop-ring"></div>
                    <div class="drop-ring"></div>
                </div>
            </div>

            <!-- Company Branding -->
            <div class="brand-text animate-in-left delay-2">
                <h1>PERUMDA Air Minum<br>Kota Langsa</h1>
                <div class="subtitle">Tirta Keumueneng</div>
            </div>

            <!-- Stats Row -->
            <div class="stats-row animate-in-left delay-4">
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
                    <div class="stat-value">24rb+</div>
                    <div class="stat-label">Pelanggan</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-water"></i></div>
                    <div class="stat-value">99.8%</div>
                    <div class="stat-label">Air Bersih</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
                    <div class="stat-value">24/7</div>
                    <div class="stat-label">Layanan</div>
                </div>
            </div>

            <!-- Animated Waves -->
            <div class="wave-container">
                <div class="wave">
                    <svg viewBox="0 0 1440 180" preserveAspectRatio="none">
                        <path d="M0,100 C240,160 480,40 720,100 C960,160 1200,40 1440,100 L1440,180 L0,180Z" fill="rgba(0,229,255,0.15)"/>
                    </svg>
                </div>
                <div class="wave">
                    <svg viewBox="0 0 1440 180" preserveAspectRatio="none">
                        <path d="M0,120 C320,50 640,150 960,80 C1120,50 1300,130 1440,90 L1440,180 L0,180Z" fill="rgba(126,200,227,0.1)"/>
                    </svg>
                </div>
                <div class="wave">
                    <svg viewBox="0 0 1440 180" preserveAspectRatio="none">
                        <path d="M0,80 C200,140 500,60 750,110 C1000,160 1250,50 1440,110 L1440,180 L0,180Z" fill="rgba(255,255,255,0.04)"/>
                    </svg>
                </div>
            </div>
        </div>

        <!-- ===== RIGHT FORM PANEL ===== -->
        <div class="form-panel">
            <div class="login-card">

                <!-- Welcome -->
                <div class="welcome-section animate-in delay-1">
                    <div class="welcome-badge">
                        <i class="bi bi-shield-lock-fill"></i>
                        Sistem Monitoring PDAM
                    </div>
                    <h2>Selamat Datang! 👋</h2>
                    <p>Masuk ke akun Anda untuk melanjutkan</p>
                </div>

                <!-- Error -->
                <?php if ($error): ?>
                    <div class="alert-error animate-in delay-2">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="" id="loginForm" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRF() ?>">

                    <!-- Username -->
                    <div class="input-group-custom animate-in delay-2">
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder=" "
                            required
                            autocomplete="username"
                            value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                        >
                        <label for="username">Nama Pengguna</label>
                        <i class="bi bi-person input-icon"></i>
                    </div>

                    <!-- Password -->
                    <div class="input-group-custom animate-in delay-3">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder=" "
                            required
                            autocomplete="current-password"
                        >
                        <label for="password">Kata Sandi</label>
                        <i class="bi bi-lock input-icon"></i>
                        <button type="button" class="toggle-password" tabindex="-1" aria-label="Tampilkan kata sandi">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>

                    <!-- Remember + Forgot -->
                    <div class="form-options animate-in delay-4">
                        <label class="custom-check">
                            <input type="checkbox" name="remember" value="1">
                            <span class="checkmark"><i class="bi bi-check-lg"></i></span>
                            <span class="check-label">Ingat saya</span>
                        </label>
                    </div>

                    <!-- Login Button -->
                    <div class="animate-in delay-5">
                        <button type="submit" class="btn-login" id="btnLogin">
                            <i class="bi bi-box-arrow-in-right"></i>
                            <span class="btn-text">Masuk</span>
                        </button>
                    </div>
                </form>

                <!-- Divider -->
                <div class="divider-line animate-in delay-5">atau</div>

                <!-- Register Link -->
                <div class="register-link animate-in delay-6">
                    <p>Belum punya akun? <a href="<?= BASE_URL ?>/register.php">Daftar Sekarang</a></p>
                </div>
            </div>

            <!-- Footer -->
            <div class="login-footer">
                <div>&copy; <?= date('Y') ?> PDAM Tirta Keumueneng Kota Langsa</div>
                <div class="version">
                    <i class="bi bi-code-slash"></i> v2.0.0
                </div>
            </div>
        </div>
    </div>

    <!-- ===== JavaScript ===== -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {

        // --- Toggle Password Visibility ---
        const toggleBtn = document.querySelector('.toggle-password');
        const passwordInput = document.getElementById('password');

        if (toggleBtn && passwordInput) {
            toggleBtn.addEventListener('click', function() {
                const icon = this.querySelector('i');
                if (passwordInput.type === 'password') {
                    passwordInput.type = 'text';
                    icon.classList.replace('bi-eye', 'bi-eye-slash');
                } else {
                    passwordInput.type = 'password';
                    icon.classList.replace('bi-eye-slash', 'bi-eye');
                }
                passwordInput.focus();
            });
        }

        // --- Prevent Double Submit ---
        const loginForm = document.getElementById('loginForm');
        const btnLogin  = document.getElementById('btnLogin');

        if (loginForm && btnLogin) {
            loginForm.addEventListener('submit', function(e) {
                if (btnLogin.disabled) {
                    e.preventDefault();
                    return;
                }
                btnLogin.disabled = true;
                btnLogin.querySelector('.btn-text').textContent = 'Memproses...';

                // Add a small spinner
                const spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm';
                spinner.setAttribute('role', 'status');
                btnLogin.prepend(spinner);

                // Remove icon
                const icon = btnLogin.querySelector('.bi-box-arrow-in-right');
                if (icon) icon.style.display = 'none';
            });
        }

        // --- Ripple Effect on Login Button ---
        if (btnLogin) {
            btnLogin.addEventListener('mousedown', function(e) {
                // Remove any existing ripple
                const existingRipple = this.querySelector('.ripple');
                if (existingRipple) existingRipple.remove();

                const ripple = document.createElement('span');
                ripple.className = 'ripple';

                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;

                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = x + 'px';
                ripple.style.top  = y + 'px';

                this.appendChild(ripple);

                ripple.addEventListener('animationend', function() {
                    ripple.remove();
                });
            });
        }

        // --- Auto-focus first empty input ---
        const usernameInput = document.getElementById('username');
        if (usernameInput && !usernameInput.value) {
            usernameInput.focus();
        } else if (passwordInput && !passwordInput.value) {
            passwordInput.focus();
        }
    });
    </script>
</body>
</html>
