<?php
session_start();

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if (!empty($_SESSION['logged_in'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');

    if ($user === 'dafa' && $pass === 'dafa') {
        $_SESSION['logged_in'] = true;
        $_SESSION['username']  = 'dafa';
        header('Location: index.php');
        exit;
    }
    $error = 'ID atau Password salah!';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f1424">
    <title>Login — Latihan SKD & Skripsi</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: time() ?>">
</head>
<body style="display:flex; align-items:center; justify-content:center; min-height:100vh; padding:20px;">
    <div class="bg-orb orb-1"></div>
    <div class="bg-orb orb-2"></div>

    <div class="card" style="width:100%; max-width:400px; position:relative; z-index:2;">
        <div style="display:flex; align-items:center; gap:12px; margin-bottom:18px;">
            <div class="brand-icon">⚡</div>
            <div>
                <h1 style="font-size:1.3rem;">Latihan SKD</h1>
                <p class="brand-sub">Silakan login untuk masuk</p>
            </div>
        </div>

        <?php if ($error !== ''): ?>
            <div class="setup-alert" style="margin-bottom:14px;">⚠️ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="setup-form">
            <div class="form-group">
                <label for="username">ID</label>
                <input type="text" id="username" name="username" placeholder="Masukkan ID..." required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan Password..." required>
            </div>
            <button type="submit" class="btn-primary btn-glow" style="width:100%; margin-top:6px;">
                🔐 MASUK
            </button>
        </form>
    </div>
</body>
</html>
