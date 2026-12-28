<?php
// Deteksi otomatis URL IP Wi-Fi/LAN lokal agar mudah dibuka langsung dari HP
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';
$mobileLanUrl = "{$scheme}://{$host}{$basePath}";
if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $host)) {
    $port = '';
    if (strpos($host, ':') !== false) {
        $port = ':' . explode(':', $host)[1];
    } elseif (!empty($_SERVER['SERVER_PORT']) && !in_array((int)$_SERVER['SERVER_PORT'], [80, 443], true)) {
        $port = ':' . (int)$_SERVER['SERVER_PORT'];
    }
    $lanIp = @gethostbyname(gethostname());
    if ($lanIp && $lanIp !== '127.0.0.1' && filter_var($lanIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $mobileLanUrl = "{$scheme}://{$lanIp}{$port}{$basePath}";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0f1424">
    <meta name="description" content="Latihan SKD TIU & TWK — Lakukan latihan sehari sekali minimal 100 soal.">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Latihan SKD">
    <title>Latihan SKD — Bot & Game Kuis Berbasis PDF</title>
    <link rel="manifest" href="manifest.webmanifest?v=2">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: time() ?>">
</head>
<body>
    <div class="bg-orb orb-1"></div>
    <div class="bg-orb orb-2"></div>

    <div class="app-shell">
        <!-- HEADER NAV -->
        <header class="topbar">
            <div class="brand">
                <div class="brand-icon">⚡</div>
                <div>
                    <h1>Latihan SKD</h1>
                    <p class="brand-sub">Lakukan latihan sehari sekali minimal 100 soal.</p>
                </div>
            </div>

            <nav class="mode-switch" aria-label="Pilih Mode Belajar">
                <button class="mode-btn active" data-tab="quiz" id="tabQuizBtn"><span class="nav-ico">🎮</span><span class="nav-txt">SKD</span></button>
                <button class="mode-btn" data-tab="bot" id="tabBotBtn"><span class="nav-ico">🤖</span><span class="nav-txt">Bot PDF</span></button>
                <button class="mode-btn" data-tab="learn" id="tabLearnBtn"><span class="nav-ico">🎓</span><span class="nav-txt">Mode /learn</span></button>
                <button class="mode-btn" data-tab="skripsi" id="tabSkripsiBtn"><span class="nav-ico">📚</span><span class="nav-txt">Skripsi</span></button>
                <button class="mode-btn" data-tab="leaderboard" id="tabLeaderboardBtn"><span class="nav-ico">🏆</span><span class="nav-txt">Leaderboard</span></button>
            </nav>

            <div class="topbar-actions">
                <div class="theme-switcher" role="group" aria-label="Pilih Tema Warna">
                    <button type="button" class="theme-dot active" data-theme="default" title="Tema Default (Biru/Ungu)" style="background:linear-gradient(135deg,#6c8cff,#a855f7);"></button>
                    <button type="button" class="theme-dot" data-theme="pink" title="Tema Pink" style="background:linear-gradient(135deg,#f472b6,#ec4899);"></button>
                    <button type="button" class="theme-dot" data-theme="green" title="Tema Hijau" style="background:linear-gradient(135deg,#34d399,#10b981);"></button>
                </div>
                <button id="pwaInstallBtn" class="icon-pill pwa-install-pill hidden" title="Install Aplikasi Latihan SKD">📲 Install</button>
                <button id="mobileAccessBtn" class="icon-pill" title="Buka & Install Aplikasi di HP">📱 HP / PWA</button>
                <button id="djPlayingBadge" class="icon-pill" title="Putar / Hentikan Lagu DJ Streak">🎧 Tes DJ</button>
                <button id="soundToggleBtn" class="icon-pill" title="Suara Efek Game">🔊 SFX ON</button>
                <div id="dbStatusBadge" class="status-pill loading">Memeriksa DB...</div>
            </div>
        </header>

        <!-- ALERT BANNER (Jika API Key atau PDF belum siap) -->
        <div id="setupAlert" class="setup-alert hidden"></div>

        <!-- ==================== TAB 1: MODE KUIS GAME ==================== -->
        <main id="quizTab" class="tab-panel active">

            <!-- VIEW A: LOBBY KUIS -->
            <section id="lobbyView" class="grid-lobby">
                <div class="card hero-card">
                    <div class="card-badge">ARENA PERSIAPAN</div>
                    <h2>Ayok belajar SKD love</h2>
                    <p class="muted">
                        Nanti soalnya referensi asli dari to al faiz lohh love.
                    </p>

                    <form id="quizSetupForm" class="setup-form">
                        <div class="form-row">
                            <div class="form-group">
                                <label for="playerName">Nama Pemain (Opsional)</label>
                                <input type="text" id="playerName" placeholder="Kosongkan untuk nama acak..." value="-" maxlength="40">
                            </div>
                            <div class="form-group">
                                <label for="pdfScope">Pilih Materi</label>
                                <select id="pdfScope" required>
                                    <option value="">-- Pilih Materi (TWK / TIU / TKP / Semuanya) --</option>
                                    <option value="all">Semuanya (TWK + TIU + TKP)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="quizTopicSelect">ayok love dipilih latihannya.</label>
                                <select id="quizTopicSelect">
                                    <option value="">jangan males baca love</option>
                                </select>
                                <label for="topicFilter" style="margin-top:0.5rem;">Filter Topik / Bab Manual (Opsional)</label>
                                <input type="text" id="topicFilter" placeholder="kosongkan saja love opsional kok tapi bisa">
                            </div>
                            <div class="form-group">
                                <label>Tingkat Kesulitan</label>
                                <div class="diff-toggle">
                                    <button type="button" class="diff-btn active" data-diff="normal">⭐ Biasa (100 XP)</button>
                                    <button type="button" class="diff-btn" data-diff="hard">🔥 Gacor (150 XP)</button>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="startQuizBtn" class="btn-primary btn-glow">
                            🐉 MULAI SPIN
                        </button>
                    </form>
                </div>

                <!-- SIDEBAR INFO PDF & LEADERBOARD -->
                <div class="side-stack">
                    <div class="card">
                        <h3>📚 Dokumen Terindeks di MySQL</h3>
                        <div id="docList" class="doc-list">
                            <p class="muted small">Memuat daftar PDF...</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- VIEW B: LOADING ARENA -->
            <section id="loadingView" class="card center-card hidden">
                <div class="spinner-ring"></div>
                <h3>Meracik Soal dari Database PDF...</h3>
                <p class="muted" id="loadingSubtext">Mengambil halaman relevan & menyusun pertanyaan + referensi asli.</p>
            </section>

            <!-- VIEW C: ARENA BERMAIN (SOAL SATU PER SATU) -->
            <section id="arenaView" class="arena-wrap hidden">
                <div class="hud-bar">
                    <div class="hud-item">
                        <span class="hud-label">PROGRES</span>
                        <span class="hud-value" id="hudProgress">1 / 5</span>
                    </div>
                    <div class="hud-progress-track">
                        <div class="hud-progress-fill" id="hudProgressBar" style="width: 20%;"></div>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">SKOR</span>
                        <span class="hud-value gold" id="hudScore">0</span>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">STREAK</span>
                        <span class="hud-value fire" id="hudStreak">🔥 0</span>
                    </div>
                    <div class="hud-item">
                        <span class="hud-label">WAKTU</span>
                        <span class="hud-value" id="hudTimer">00:00</span>
                    </div>
                </div>

                <div id="quizStudyNote" class="card quiz-study-note hidden" style="margin-bottom:1rem; border-left:4px solid #38bdf8; background:rgba(15,23,42,0.85);">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.35rem; flex-wrap:wrap;">
                        <div style="font-size:0.8rem; font-weight:700; text-transform:uppercase; color:#38bdf8;">📖 Materi Singkat (Sesuai PDF)</div>
                        <span id="quizStudyPlayerBadge" style="font-size:0.78rem; font-weight:600; color:#e2e8f0; background:rgba(56,189,248,0.16); padding:2px 10px; border-radius:999px;"></span>
                    </div>
                    <p id="quizStudyNoteText" style="margin:0; color:#e2e8f0; line-height:1.6; font-size:0.95rem;"></p>
                </div>

                <div class="card question-card" id="questionCard">
                    <div class="q-meta">
                        <span class="q-badge" id="qBadge">SOAL #1</span>
                        <span class="q-hint">Shortcut keyboard: A / B / C / D / E</span>
                    </div>

                    <div id="questionImageWrap" class="figural-img-wrap hidden">
                        <div class="figural-crop-box">
                            <img id="questionPageImg" src="" alt="Gambar Soal Figural" onerror="document.getElementById('questionImageWrap').classList.add('hidden')">
                        </div>
                    </div>

                    <h2 id="questionText" class="q-text">Memuat soal...</h2>

                    <div class="options-grid" id="optionsGrid">
                        <!-- Diisi JS -->
                    </div>
                    <div style="margin-top:0.75rem; display:flex; justify-content:space-between; align-items:center; gap:0.5rem; flex-wrap:wrap;">
                        <button type="button" id="confirmAnswerBtn" class="btn-primary hidden">✅ Kirim Jawaban</button>
                        <button type="button" id="peekAnswerBtn" class="btn-ghost-sm" style="margin-left:auto;">👁️ Lihat Jawaban</button>
                    </div>

                    <!-- FEEDBACK INSTAN SETELAH MENJAWAB -->
                    <div id="answerFeedback" class="feedback-box hidden">
                        <div class="feedback-head">
                            <span id="feedbackTitle" class="feedback-title"></span>
                            <span id="feedbackPoints" class="feedback-points"></span>
                        </div>
                        <p id="feedbackExplanation" class="feedback-expl"></p>
                        <div id="feedbackImageWrap" class="figural-img-wrap hidden" style="margin:0.75rem 0;">
                            <div class="figural-crop-box">
                                <img id="feedbackPageImg" src="" alt="Gambar Pembahasan Figural" onerror="document.getElementById('feedbackImageWrap').classList.add('hidden')">
                            </div>
                        </div>
                        <div class="source-callout">
                            <div class="source-tag" id="feedbackSourceMeta">📄 Sumber PDF</div>
                            <blockquote id="feedbackQuote"></blockquote>
                        </div>
                        <div class="feedback-actions" style="display:flex; gap:0.75rem; flex-wrap:wrap;">
                            <button id="nextQuestionBtn" class="btn-primary btn-glow">➡️ Lanjut (Soal Baru)</button>
                            <button type="button" id="backFromFeedbackBtn" class="btn-ghost-sm">⬅️ Kembali</button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- VIEW D: LAYAR HASIL AKHIR & REVIEW JAWABAN ASLI -->
            <section id="resultView" class="hidden">
                <div class="card result-hero">
                    <div class="rank-pill" id="resRank">S - Grandmaster</div>
                    <h2 id="resHeadline">Misi Selesai!</h2>

                    <div class="stats-grid">
                        <div class="stat-box">
                            <span class="stat-label">SKOR AKHIR</span>
                            <strong class="stat-val gold" id="resScore">0</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">AKURASI</span>
                            <strong class="stat-val green" id="resAccuracy">0%</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">BENAR / SALAH</span>
                            <strong class="stat-val" id="resCorrectWrong">0 / 0</strong>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">MAX COMBO</span>
                            <strong class="stat-val fire" id="resStreak">🔥 0</strong>
                        </div>
                    </div>

                    <div class="result-actions" style="display:flex; gap:0.75rem; justify-content:center; flex-wrap:wrap;">
                        <button id="continueQuizBtn" class="btn-primary btn-glow">➡️ Lanjut (Soal Baru)</button>
                        <button id="playAgainBtn" class="btn-ghost-sm" style="padding:0.75rem 1.25rem; font-size:0.95rem;">⬅️ Kembali</button>
                    </div>
                </div>

                <div class="card review-section">
                    <h3>📖 Pembahasan & Jawaban Asli Berdasarkan 2 PDF</h3>
                    <div id="reviewList" class="review-list">
                        <!-- Diisi JS -->
                    </div>
                </div>
            </section>

        </main>

        <!-- ==================== TAB 2: BOT TANYA JAWAB ==================== -->
        <main id="botTab" class="tab-panel">
            <section class="card chat-shell">
                <div class="chat-header">
                    <div>
                        <h2>🤖 Bot Referensi 2 PDF</h2>
                        <p class="muted small">Ajukan pertanyaan apa pun — bot mencari halaman relevan di MySQL lalu menjawab disertai sitasi halaman asli.</p>
                    </div>
                    <select id="botPdfScope" class="compact-select">
                        <option value="all">Cari di Semua PDF</option>
                    </select>
                </div>

                <div id="chatMessages" class="chat-messages">
                    <div class="msg bot">
                        <div class="msg-bubble">
                            Halo! Saya siap membantu menjawab pertanyaan berdasarkan 2 file PDF yang sudah diindeks di MySQL. Silakan ketik pertanyaanmu di bawah.
                        </div>
                    </div>
                </div>

                <form id="chatForm" class="chat-input-bar">
                    <input type="text" id="chatInput" placeholder="Tanyakan isi dokumen PDF... (misal: Jelaskan konsep utama pada bab 2)" autocomplete="off" required>
                    <button type="submit" id="chatSendBtn" class="btn-primary">Kirim ➤</button>
                </form>
            </section>
        </main>

        <!-- ==================== TAB 3: MODE /learn ==================== -->
        <main id="learnTab" class="tab-panel">
            <!-- Setup Bar -->
            <section class="card learn-setup-bar">
                <form id="learnSetupForm" class="learn-setup-form">
                    <div class="learn-field learn-field-topic">
                        <label for="learnTopicInput">Topik Belajar</label>
                        <input type="text" id="learnTopicInput" placeholder="Misal: Database Normalization, BAB 3, atau /learn..." autocomplete="off" required>
                    </div>
                    <div class="learn-field">
                        <label for="learnDocSelect">Sumber PDF</label>
                        <select id="learnDocSelect">
                            <option value="">Semua PDF</option>
                        </select>
                    </div>
                    <div class="learn-field">
                        <label for="learnSubtopicSelect">Bab / Tipe Soal (Dari PDF)</label>
                        <select id="learnSubtopicSelect">
                            <option value="">-- Pilih atau ketik manual --</option>
                        </select>
                    </div>
                    <div class="learn-field learn-field-steps">
                        <label for="learnStepsSelect">Jumlah Step</label>
                        <select id="learnStepsSelect">
                            <option value="3">3 Steps</option>
                            <option value="5" selected>5 Steps</option>
                            <option value="7">7 Steps</option>
                        </select>
                    </div>
                    <div class="learn-field learn-field-btn">
                        <button type="submit" id="learnStartBtn" class="btn-primary">🚀 Mulai Belajar</button>
                    </div>
                </form>
            </section>

            <!-- Loading Skeleton -->
            <section id="learnSkeleton" class="card learn-skeleton hidden">
                <div class="sk-line sk-hud"></div>
                <div class="sk-line sk-title"></div>
                <div class="sk-line sk-pill"></div>
                <div class="sk-box"></div>
                <div class="sk-line sk-text"></div>
                <div class="sk-line sk-text short"></div>
            </section>

            <!-- Active Lesson Card -->
            <section id="learnLessonCard" class="card learn-lesson-card hidden">
                <div class="learn-hud">
                    <div class="learn-progress-wrap">
                        <div class="learn-progress-meta">
                            <span id="learnStepLabel">Step 1 / 5</span>
                            <span id="learnCacheBadge" class="learn-cache-badge hidden">⚡ Instant Cache</span>
                        </div>
                        <div class="learn-progress-bar">
                            <div id="learnProgressFill" class="learn-progress-fill" style="width: 20%;"></div>
                        </div>
                    </div>
                    <div class="learn-hud-right">
                        <span id="learnXpBadge" class="learn-xp-badge">⚡ 0 XP</span>
                        <button type="button" id="learnResetBtn" class="btn-ghost-sm" title="Mulai Sesi Baru">↺ Reset</button>
                    </div>
                </div>

                <header class="learn-header">
                    <h2 id="learnModuleTitle" class="learn-title"></h2>
                    <span id="learnObjectivePill" class="learn-objective-pill"></span>
                </header>

                <div class="learn-keypoints-box">
                    <h3>📌 Poin Kunci</h3>
                    <ul id="learnKeyPointsList"></ul>
                </div>

                <div class="learn-explanation" id="learnDeepExplanation"></div>

                <blockquote class="learn-example-callout">
                    <div class="learn-example-label">📖 Contoh dari PDF</div>
                    <p id="learnPdfExample"></p>
                </blockquote>

                <div class="learn-citations" id="learnCitations"></div>

                <!-- Inline Mini-Checkpoint -->
                <div class="learn-checkpoint-box">
                    <div class="learn-checkpoint-header">🎯 Mini-Checkpoint</div>
                    <p id="learnCheckpointQuestion" class="learn-checkpoint-question"></p>
                    <div id="learnCheckpointOptions" class="learn-checkpoint-options"></div>
                    <div id="learnPeekWrap" style="margin-top:0.65rem; text-align:right;">
                        <button type="button" id="learnPeekBtn" class="btn-ghost-sm">👁️ Lihat Jawaban</button>
                    </div>
                    <div id="learnCheckpointFeedback" class="learn-checkpoint-feedback hidden"></div>

                    <div id="learnNextArea" class="learn-next-area hidden">
                        <div id="learnSuggestedSubtopics" class="learn-suggested-subtopics"></div>
                        <button type="button" id="learnNextBtn" class="btn-primary">Lanjut ke Step Berikutnya →</button>
                    </div>
                </div>
            </section>

            <!-- Completion Summary View -->
            <section id="learnCompleteCard" class="card learn-complete-card hidden">
                <div class="learn-complete-icon">🏆</div>
                <h2>Sesi Belajar Selesai!</h2>
                <p id="learnCompleteTopic" class="learn-complete-topic"></p>
                <div class="learn-complete-stats">
                    <div class="learn-stat-box">
                        <span class="learn-stat-val" id="learnFinalXp">0 XP</span>
                        <span class="learn-stat-lbl">Total XP</span>
                    </div>
                    <div class="learn-stat-box">
                        <span class="learn-stat-val" id="learnFinalAccuracy">0%</span>
                        <span class="learn-stat-lbl">Akurasi</span>
                    </div>
                    <div class="learn-stat-box">
                        <span class="learn-stat-val" id="learnFinalSteps">0</span>
                        <span class="learn-stat-lbl">Step Selesai</span>
                    </div>
                </div>
                <div class="learn-covered-list">
                    <h4>Materi yang Telah Dipelajari:</h4>
                    <ul id="learnCoveredSubtopics"></ul>
                </div>
                <button type="button" id="learnNewTopicBtn" class="btn-primary">🚀 Belajar Topik Baru</button>
            </section>
        </main>

        <!-- ==================== TAB 4: SKRIPSI (MODE KUIS) ==================== -->
        <main id="skripsiTab" class="tab-panel">
            <section class="card hero-card" style="max-width:680px; margin:0 auto;">
                <div class="card-badge">KUIS SKRIPSI</div>
                <h2>📚 Catatan Bedah Daftar Kode (4.1–4.56)</h2>
                <p class="muted">
                    Latihan kuis khusus materi Skripsi <strong>Catatan Bedah Daftar Kode</strong>, terpisah dari latihan SKD.
                </p>

                <form id="skripsiQuizForm" class="setup-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="skripsiPdfScope">Dokumen Skripsi</label>
                            <select id="skripsiPdfScope">
                                <option value="all">Catatan_Bedah_Daftar_Kode_4.1-4.56.pdf</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="skripsiFocusMode">Fokus Soal</label>
                            <select id="skripsiFocusMode">
                                <option value="all">Semuanya (Teori + Sintaks)</option>
                                <option value="syntax">Khusus Sintaks / Kode Saja</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="skripsiTopicFilter">Filter Kode / Bab (Opsional)</label>
                        <input type="text" id="skripsiTopicFilter" placeholder="Misal: 4.12 atau kosongkan untuk acak...">
                    </div>

                    <button type="submit" id="startSkripsiQuizBtn" class="btn-primary btn-glow">
                        🐉 MULAI KUIS SKRIPSI
                    </button>
                </form>
            </section>
        </main>

        <!-- ==================== TAB 5: LEADERBOARD ==================== -->
        <main id="leaderboardTab" class="tab-panel">
            <section class="card" style="max-width:680px; margin:0 auto;">
                <div class="card-badge">KLASEMEN</div>
                <h2>🏆 Papan Skor Terakhir</h2>
                <p class="muted small" style="margin-bottom:14px;">Rekor skor pemain dari seluruh sesi latihan.</p>
                <div id="leaderboardList" class="leaderboard-list">
                    <p class="muted small">Belum ada riwayat permainan.</p>
                </div>
            </section>
        </main>
    </div>

    <!-- MODAL AKSES HP & INSTALL PWA -->
    <div id="mobileAccessModal" class="pwa-modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="pwaModalTitle">
        <div class="card pwa-modal-card">
            <div class="pwa-modal-head">
                <h3 id="pwaModalTitle">📱 Buka & Install Latihan SKD di HP</h3>
                <button type="button" id="closeMobileModalBtn" class="btn-ghost-sm" aria-label="Tutup">✕</button>
            </div>
            <p class="muted small" style="margin-bottom: 12px;">
                Pastikan <strong>HP dan Laptop terhubung ke Wi-Fi / Hotspot yang sama</strong>, lalu scan QR atau buka link berikut di browser HP Anda:
            </p>

            <div class="pwa-qr-wrap">
                <img
                    id="mobileQrImg"
                    src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=8&data=<?= urlencode($mobileLanUrl) ?>"
                    alt="QR Link HP"
                    width="160"
                    height="160"
                    loading="lazy"
                    onerror="this.parentElement.classList.add('hidden')"
                >
            </div>

            <div class="pwa-url-box">
                <input type="text" id="mobileLanUrlInput" value="<?= htmlspecialchars($mobileLanUrl, ENT_QUOTES, 'UTF-8') ?>" readonly>
                <button type="button" id="copyLanUrlBtn" class="btn-primary">📋 Salin</button>
            </div>

            <button type="button" id="modalPwaInstallBtn" class="btn-primary pwa-full-btn hidden">
                📲 Install Aplikasi Sekarang
            </button>

            <div class="pwa-steps-box">
                <div><strong>🤖 Android (Chrome):</strong> Buka link di atas → ketuk tombol <strong>📲 Install</strong> atau menu <strong>⋮ → Tambahkan ke layar utama</strong>.</div>
                <div><strong>🍎 iPhone (Safari):</strong> Buka link di atas → ketuk tombol <strong>Share (⬆️) → Add to Home Screen</strong>.</div>
                <div><strong>🌐 Hosting / Online:</strong> Seluruh kode memakai path relatif &amp; PWA standar, langsung siap di-upload ke cPanel/hosting HTTPS kapan saja.</div>
            </div>
        </div>
    </div>

    <audio id="djStreakAudio" src="assets/audio/dj_streak.mp3?v=<?= @filemtime(__DIR__ . '/assets/audio/dj_streak.mp3') ?: 1 ?>" preload="auto" loop></audio>
    <script src="assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?: time() ?>"></script>
</body>
</html>
