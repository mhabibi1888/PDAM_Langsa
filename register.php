<?php
/**
 * Halaman Registrasi Publik
 * Sistem Monitoring PDAM Tirta Keumueneng Kota Langsa
 * 
 * SECURITY: Pendaftaran publik HANYA bisa mendaftar sebagai "masyarakat".
 * Akun admin dan petugas harus dibuat oleh administrator melalui panel admin.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// Jika sudah login, redirect ke dashboard
if (isLoggedIn()) {
    redirect(BASE_URL . '/dashboard.php');
}

$errors = [];
$pdo = getDB();
$input = [
    'nama_lengkap' => '',
    'username'     => '',
    'no_telepon'   => '',
    'password'     => '',
    'confirm'      => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.';
    }

    // Sanitize input
    $input['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $input['username']     = trim($_POST['username'] ?? '');
    $input['no_telepon']   = trim($_POST['no_telepon'] ?? '');
    $input['password']     = $_POST['password'] ?? '';
    $input['confirm']      = $_POST['confirm'] ?? '';

    // SECURITY: Peran SELALU masyarakat untuk pendaftaran publik
    $peran = 'masyarakat';

    // Validation rules
    if (empty($input['nama_lengkap'])) {
        $errors['nama_lengkap'] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($input['nama_lengkap']) > 100) {
        $errors['nama_lengkap'] = 'Nama lengkap maksimal 100 karakter.';
    }

    if (empty($input['username'])) {
        $errors['username'] = 'Username wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $input['username'])) {
        $errors['username'] = 'Username hanya boleh 3‑30 karakter huruf, angka, atau underscore.';
    } else {
        // Check uniqueness
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$input['username']]);
        if ($stmt->fetch()) {
            $errors['username'] = 'Username sudah digunakan, pilih yang lain.';
        }
    }

    if (strlen($input['password']) < 6) {
        $errors['password'] = 'Password minimal 6 karakter.';
    }

    if ($input['password'] !== $input['confirm']) {
        $errors['confirm'] = 'Konfirmasi password tidak cocok.';
    }

    // If no errors, insert new user
    if (empty($errors)) {
        $hash = password_hash($input['password'], PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            "INSERT INTO users (nama_lengkap, username, password, peran, status) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $input['nama_lengkap'],
            $input['username'],
            $hash,
            $peran,
            'aktif'
        ]);
        logActivity($pdo, 'Registrasi Akun', "Akun masyarakat baru: {$input['username']}");
        setFlash('success', 'Akun berhasil dibuat! Silakan login dengan username dan password Anda.');
        redirect(BASE_URL . '/login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — PERUMDA Air Minum Tirta Keumueneng Kota Langsa</title>
    <!-- Favicon -->
    <link rel="icon" type="image/jpeg" href="<?= BASE_URL ?>/assets/img/logo.jpg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --ocean-dark: #0a1628;
            --ocean-deep: #0d2137;
            --ocean-mid: #0f3460;
            --ocean-light: #16538d;
            --ocean-bright: #1a6fb5;
            --ocean-glow: #3da5d9;
            --ocean-surface: #7ec8e3;
            --accent-cyan: #00e5ff;
            --accent-teal: #00bfa5;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        html, body {
            height: 100%;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        body {
            background: var(--ocean-dark);
            color: #f0f6fa;
        }

        .register-wrapper {
            display: flex;
            min-height: 100vh;
            width: 100vw;
        }

        /* ── Left Visual Panel ─── */
        .visual-panel {
            position: relative;
            width: 45%;
            background: linear-gradient(165deg, var(--ocean-dark) 0%, var(--ocean-deep) 25%, var(--ocean-mid) 55%, var(--ocean-light) 100%);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .visual-panel::before {
            content: '';
            position: absolute;
            width: 600px; height: 600px;
            background: radial-gradient(circle, rgba(0,229,255,0.08) 0%, transparent 70%);
            top: 10%; left: 20%;
            pointer-events: none;
        }

        .grid-overlay {
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.015) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.015) 1px, transparent 1px);
            background-size: 60px 60px;
            pointer-events: none;
        }

        .visual-content {
            position: relative;
            z-index: 2;
            text-align: center;
            padding: 2rem;
        }

        .drop-icon {
            font-size: 5rem;
            background: linear-gradient(135deg, var(--accent-cyan), var(--ocean-glow), var(--accent-teal));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            filter: drop-shadow(0 0 40px rgba(0,229,255,0.3));
            animation: heroFloat 6s ease-in-out infinite;
            display: block;
            margin-bottom: 1.5rem;
        }

        @keyframes heroFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-15px); }
        }

        .visual-content h1 {
            font-family: 'Playfair Display', serif;
            font-size: 2rem;
            font-weight: 800;
            background: linear-gradient(135deg, #ffffff 0%, var(--ocean-surface) 50%, var(--accent-cyan) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: .4rem;
        }

        .visual-content .subtitle {
            font-size: .85rem;
            font-weight: 300;
            color: var(--ocean-surface);
            letter-spacing: 4px;
            text-transform: uppercase;
            opacity: .85;
        }

        .benefits-list {
            margin-top: 2.5rem;
            text-align: left;
            display: inline-block;
        }

        .benefit-item {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .6rem 0;
            font-size: .85rem;
            color: var(--ocean-surface);
        }

        .benefit-item .benefit-icon {
            width: 32px; height: 32px;
            border-radius: 8px;
            background: rgba(0,229,255,0.1);
            display: flex; align-items: center; justify-content: center;
            color: var(--accent-cyan);
            font-size: .9rem;
            flex-shrink: 0;
        }

        /* Bubbles */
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
            background: radial-gradient(circle at 30% 30%, rgba(255,255,255,0.1), rgba(0,229,255,0.05));
            border: 1px solid rgba(255,255,255,0.06);
            animation: bubbleRise linear infinite;
        }

        .bubble:nth-child(1) { width:16px; height:16px; left:10%; animation-duration:13s; }
        .bubble:nth-child(2) { width:10px; height:10px; left:25%; animation-duration:16s; animation-delay:2s; }
        .bubble:nth-child(3) { width:20px; height:20px; left:40%; animation-duration:11s; animation-delay:1s; }
        .bubble:nth-child(4) { width:12px; height:12px; left:60%; animation-duration:18s; animation-delay:3s; }
        .bubble:nth-child(5) { width:14px; height:14px; left:75%; animation-duration:14s; animation-delay:0.5s; }
        .bubble:nth-child(6) { width:8px;  height:8px;  left:88%; animation-duration:17s; animation-delay:4s; }

        @keyframes bubbleRise {
            0%   { transform: translateY(0) scale(1); opacity: 0; }
            10%  { opacity: .6; }
            90%  { opacity: .2; }
            100% { transform: translateY(-120vh) scale(.4); opacity: 0; }
        }

        /* ── Right Form Panel ─── */
        .form-panel {
            width: 55%;
            background: linear-gradient(180deg, #fafcff 0%, #f0f5fa 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 2rem 3rem;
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

        .register-card {
            width: 100%;
            max-width: 480px;
            position: relative;
            z-index: 1;
        }

        .welcome-section {
            margin-bottom: 1.5rem;
        }

        .welcome-section .welcome-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, rgba(26,111,181,0.08), rgba(0,229,255,0.08));
            color: var(--ocean-bright);
            font-size: .75rem;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 100px;
            margin-bottom: .75rem;
            letter-spacing: 0.5px;
        }

        .welcome-section h2 {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--ocean-dark);
            margin-bottom: .3rem;
        }

        .welcome-section p {
            color: #6b7b8d;
            font-size: .85rem;
        }

        /* Alert Error */
        .alert-error {
            background: linear-gradient(135deg, #fff5f5, #ffe8e8);
            border: 1px solid #fecaca;
            border-left: 4px solid #ef4444;
            color: #991b1b;
            border-radius: 12px;
            padding: .75rem 1rem;
            font-size: .82rem;
            margin-bottom: 1.25rem;
        }

        .alert-error ul { margin: .25rem 0 0; padding-left: 1.25rem; }
        .alert-error li { margin-bottom: .15rem; }

        /* Input Groups */
        .input-group-custom {
            position: relative;
            margin-bottom: 1.1rem;
        }

        .input-group-custom .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.05rem;
            color: #94a3b8;
            z-index: 4;
            pointer-events: none;
            transition: color .3s ease;
        }

        .input-group-custom input,
        .input-group-custom select {
            width: 100%;
            padding: .85rem 1rem .85rem 2.75rem;
            font-size: .88rem;
            color: var(--ocean-dark);
            background: #ffffff;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            outline: none;
            transition: all .3s cubic-bezier(.4, 0, .2, 1);
            font-family: 'Inter', sans-serif;
        }

        .input-group-custom input:hover,
        .input-group-custom select:hover {
            border-color: #cbd5e1;
        }

        .input-group-custom input:focus,
        .input-group-custom select:focus {
            border-color: var(--ocean-bright);
            box-shadow: 0 0 0 4px rgba(26,111,181,0.1);
        }

        .input-group-custom input:focus ~ .input-icon {
            color: var(--ocean-bright);
        }

        .input-group-custom label {
            position: absolute;
            left: 2.75rem;
            top: 50%;
            transform: translateY(-50%);
            font-size: .85rem;
            color: #94a3b8;
            pointer-events: none;
            transition: all .25s cubic-bezier(.4, 0, .2, 1);
            background: transparent;
            padding: 0 4px;
            z-index: 3;
        }

        .input-group-custom input:focus ~ label,
        .input-group-custom input:not(:placeholder-shown) ~ label {
            top: 0;
            font-size: .72rem;
            font-weight: 600;
            color: var(--ocean-bright);
            background: #ffffff;
            transform: translateY(-50%);
        }

        .input-group-custom .form-text {
            display: block;
            margin-top: .3rem;
            font-size: .72rem;
            color: #94a3b8;
            padding-left: .25rem;
        }

        .input-group-custom .invalid-feedback {
            display: block;
            margin-top: .3rem;
            font-size: .75rem;
            color: #ef4444;
            padding-left: .25rem;
        }

        .is-invalid {
            border-color: #ef4444 !important;
        }

        /* Password row */
        .password-row {
            display: flex;
            gap: .75rem;
        }

        .password-row .input-group-custom {
            flex: 1;
        }

        /* Toggle password */
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            font-size: 1rem;
            z-index: 4;
            padding: 4px;
            border-radius: 6px;
            transition: all .2s ease;
        }
        .toggle-password:hover { color: var(--ocean-bright); background: rgba(26,111,181,0.06); }

        /* Info badge */
        .role-info {
            background: linear-gradient(135deg, #e0f2fe, #dbeafe);
            border: 1px solid #bfdbfe;
            border-radius: 10px;
            padding: .75rem 1rem;
            margin-bottom: 1.25rem;
            display: flex;
            align-items: flex-start;
            gap: .6rem;
            font-size: .78rem;
            color: #1e3a5f;
        }

        .role-info i {
            color: #1a6fb5;
            font-size: 1rem;
            margin-top: .1rem;
            flex-shrink: 0;
        }

        /* Submit button */
        .btn-register {
            width: 100%;
            padding: .85rem 1.5rem;
            font-size: .95rem;
            font-weight: 600;
            color: #ffffff;
            background: linear-gradient(135deg, var(--ocean-mid) 0%, var(--ocean-bright) 50%, var(--ocean-glow) 100%);
            background-size: 200% 200%;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            transition: all .4s cubic-bezier(.4, 0, .2, 1);
            font-family: 'Inter', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-register:hover {
            background-position: 100% 0;
            transform: translateY(-2px);
            box-shadow: 0 12px 35px rgba(26,111,181,0.35);
        }

        /* Divider & login link */
        .divider-line {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 1.5rem 0;
            color: #94a3b8;
            font-size: .75rem;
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

        .login-link {
            text-align: center;
        }

        .login-link p {
            color: #64748b;
            font-size: .85rem;
            margin: 0;
        }

        .login-link a {
            color: var(--ocean-bright);
            font-weight: 600;
            text-decoration: none;
            transition: color .3s ease;
        }

        .login-link a:hover { color: var(--ocean-glow); }

        /* Footer */
        .register-footer {
            position: absolute;
            bottom: 1rem;
            left: 0;
            width: 100%;
            text-align: center;
            color: #94a3b8;
            font-size: .72rem;
        }

        /* Animation */
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .animate-in {
            animation: fadeInUp .6s cubic-bezier(.16, 1, .3, 1) both;
        }

        .delay-1 { animation-delay: .1s; }
        .delay-2 { animation-delay: .15s; }
        .delay-3 { animation-delay: .2s; }
        .delay-4 { animation-delay: .25s; }
        .delay-5 { animation-delay: .3s; }
        .delay-6 { animation-delay: .35s; }
        .delay-7 { animation-delay: .4s; }

        /* Responsive */
        @media (max-width: 991.98px) {
            .register-wrapper { flex-direction: column; }
            .visual-panel { display: none; }
            .form-panel {
                width: 100%;
                padding: 2rem 1.5rem;
                min-height: 100vh;
            }
            .register-card { max-width: 100%; }
        }

        @media (max-width: 575.98px) {
            .form-panel { padding: 1.5rem 1.2rem; }
            .password-row { flex-direction: column; gap: 0; }
        }
    </style>
</head>
<body>
    <div class="register-wrapper">

        <!-- Left Visual Panel -->
        <div class="visual-panel">
            <div class="grid-overlay"></div>
            <div class="bubbles-container">
                <div class="bubble"></div>
                <div class="bubble"></div>
                <div class="bubble"></div>
                <div class="bubble"></div>
                <div class="bubble"></div>
                <div class="bubble"></div>
            </div>

            <div class="visual-content">
                <div style="background: #fff; width: 80px; height: 80px; border-radius: 50%; padding: 8px; margin: 0 auto 1.5rem auto; display: flex; align-items: center; justify-content: center; box-shadow: 0 8px 24px rgba(0,0,0,0.2);">
                    <img src="<?= BASE_URL ?>/assets/img/logo.jpg" alt="Logo" style="width: 100%; height: 100%; object-fit: contain; border-radius: 50%;">
                </div>
                <h1>PERUMDA Air Minum Kota Langsa</h1>
                <div class="subtitle">Tirta Keumueneng</div>

                <div class="benefits-list">
                    <div class="benefit-item">
                        <span class="benefit-icon"><i class="bi bi-receipt-cutoff"></i></span>
                        <span>Cek tagihan air secara online kapan saja</span>
                    </div>
                    <div class="benefit-item">
                        <span class="benefit-icon"><i class="bi bi-graph-up"></i></span>
                        <span>Pantau riwayat pemakaian air bulanan</span>
                    </div>
                    <div class="benefit-item">
                        <span class="benefit-icon"><i class="bi bi-bell"></i></span>
                        <span>Dapatkan notifikasi tagihan terbaru</span>
                    </div>
                    <div class="benefit-item">
                        <span class="benefit-icon"><i class="bi bi-shield-check"></i></span>
                        <span>Data aman dan terlindungi</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Form Panel -->
        <div class="form-panel">
            <div class="register-card">

                <!-- Welcome Section -->
                <div class="welcome-section animate-in delay-1">
                    <span class="welcome-badge">
                        <i class="bi bi-person-plus-fill"></i> REGISTRASI
                    </span>
                    <h2>Buat Akun Baru</h2>
                    <p>Daftar untuk mengakses layanan monitoring air PDAM</p>
                </div>

                <!-- Error Alert -->
                <?php if (!empty($errors)): ?>
                <div class="alert-error animate-in">
                    <strong><i class="bi bi-exclamation-triangle-fill me-1"></i> Perhatian:</strong>
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <!-- Info tentang peran -->
                <div class="role-info animate-in delay-2">
                    <i class="bi bi-info-circle-fill"></i>
                    <div>
                        Pendaftaran ini untuk akun <strong>Masyarakat</strong>.
                        Akun admin dan petugas dibuat oleh administrator sistem.
                    </div>
                </div>

                <!-- Form -->
                <form method="POST" action="" novalidate>
                    <?= csrfField() ?>

                    <!-- Nama Lengkap -->
                    <div class="input-group-custom animate-in delay-3">
                        <i class="bi bi-person input-icon"></i>
                        <input type="text" id="nama_lengkap" name="nama_lengkap"
                               maxlength="100" placeholder=" "
                               class="<?= isset($errors['nama_lengkap']) ? 'is-invalid' : '' ?>"
                               value="<?= e($input['nama_lengkap']) ?>" required>
                        <label for="nama_lengkap">Nama Lengkap</label>
                        <?php if (isset($errors['nama_lengkap'])): ?>
                            <div class="invalid-feedback"><?= e($errors['nama_lengkap']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Username -->
                    <div class="input-group-custom animate-in delay-4">
                        <i class="bi bi-at input-icon"></i>
                        <input type="text" id="username" name="username"
                               maxlength="30" placeholder=" "
                               class="<?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                               value="<?= e($input['username']) ?>" required>
                        <label for="username">Username</label>
                        <span class="form-text">3–30 karakter, huruf, angka, atau underscore</span>
                        <?php if (isset($errors['username'])): ?>
                            <div class="invalid-feedback"><?= e($errors['username']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- No Telepon -->
                    <div class="input-group-custom animate-in delay-5">
                        <i class="bi bi-telephone input-icon"></i>
                        <input type="tel" id="no_telepon" name="no_telepon"
                               maxlength="15" placeholder=" "
                               value="<?= e($input['no_telepon']) ?>">
                        <label for="no_telepon">No. Telepon (opsional)</label>
                    </div>

                    <!-- Password Row -->
                    <div class="password-row animate-in delay-6">
                        <div class="input-group-custom">
                            <i class="bi bi-lock input-icon"></i>
                            <input type="password" id="password" name="password"
                                   minlength="6" placeholder=" "
                                   class="<?= isset($errors['password']) ? 'is-invalid' : '' ?>" required>
                            <label for="password">Password</label>
                            <button type="button" class="toggle-password" onclick="togglePass('password', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="input-group-custom">
                            <i class="bi bi-lock-fill input-icon"></i>
                            <input type="password" id="confirm" name="confirm"
                                   minlength="6" placeholder=" "
                                   class="<?= isset($errors['confirm']) ? 'is-invalid' : '' ?>" required>
                            <label for="confirm">Konfirmasi</label>
                            <button type="button" class="toggle-password" onclick="togglePass('confirm', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                            <?php if (isset($errors['confirm'])): ?>
                                <div class="invalid-feedback"><?= e($errors['confirm']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="btn-register animate-in delay-7">
                        <i class="bi bi-person-plus-fill"></i> Daftar Akun
                    </button>
                </form>

                <!-- Divider -->
                <div class="divider-line animate-in delay-7">Sudah punya akun?</div>

                <!-- Login Link -->
                <div class="login-link animate-in delay-7">
                    <p>
                        <a href="<?= BASE_URL ?>/login.php">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke akun Anda
                        </a>
                    </p>
                </div>

                <!-- Footer -->
                <div class="register-footer">
                    &copy; <?= date('Y') ?> PDAM Tirta Keumueneng · Kota Langsa
                </div>
            </div>
        </div>

    </div>

    <script>
    function togglePass(fieldId, btn) {
        var field = document.getElementById(fieldId);
        var icon = btn.querySelector('i');
        if (field.type === 'password') {
            field.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            field.type = 'password';
            icon.className = 'bi bi-eye';
        }
    }
    </script>
</body>
</html>
