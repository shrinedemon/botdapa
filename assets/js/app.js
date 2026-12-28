/**
 * ============================================================
 * PDF QUEST FRONTEND ENGINE (Vanilla JS + Web Audio Game SFX)
 * ============================================================
 */

const state = {
    soundOn: true,
    selectedCount: 1,
    difficulty: 'normal',
    sessionId: null,
    questions: [],
    currentIndex: 0,
    score: 0,
    streak: 0,
    answeredCurrent: false,
    timerInterval: null,
    elapsedSeconds: 0
};

// ---------------- AUDIO ENGINE (Web Audio API + Pre-Decoded DJ MP3) ----------------
let audioCtx = null;
let djRawBytes = null;
let djAudioBuffer = null;
let djDecodingPromise = null;
let htmlAudioUnlocked = false;

function getAudioCtx() {
    try {
        if (!audioCtx) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return null;
            audioCtx = new Ctx();
        }
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        return audioCtx;
    } catch (_) {
        return null;
    }
}

async function preloadDjMp3() {
    try {
        const audioEl = document.getElementById('djStreakAudio');
        const url = (audioEl && audioEl.getAttribute('src')) || 'assets/audio/dj_streak.mp3';
        const res = await fetch(url);
        if (!res.ok) return;
        djRawBytes = await res.arrayBuffer();
        if (audioCtx) {
            await ensureDjBufferDecoded();
        }
    } catch (_) {}
}

function ensureDjBufferDecoded() {
    if (djAudioBuffer) return Promise.resolve(djAudioBuffer);
    if (djDecodingPromise) return djDecodingPromise;
    const ctx = getAudioCtx();
    if (!ctx || !djRawBytes) return Promise.resolve(null);

    djDecodingPromise = new Promise((resolve) => {
        // slice(0) agar djRawBytes tidak detached jika perlu decode ulang
        const copy = djRawBytes.slice(0);
        ctx.decodeAudioData(
            copy,
            (decoded) => {
                djAudioBuffer = decoded;
                djDecodingPromise = null;
                resolve(decoded);
            },
            () => {
                djDecodingPromise = null;
                resolve(null);
            }
        );
    });
    return djDecodingPromise;
}

// Dipanggil sinkron saat user klik / tekan tombol agar Web Audio siap sebelum await fetch()
function unlockAudio() {
    const ctx = getAudioCtx();
    if (ctx && djRawBytes && !djAudioBuffer) {
        ensureDjBufferDecoded();
    }
}

function setDjBadgeVisible(playing) {
    const badge = document.getElementById('djPlayingBadge');
    if (!badge) return;
    badge.classList.toggle('dj-playing-pill', playing);
    badge.textContent = playing ? '🔥🎧 DJ ON FIRE' : '🎧 Tes DJ';
}

function playTone(freq, duration = 0.12, type = 'sine', gainVal = 0.08, delay = 0) {
    if (!state.soundOn) return;
    try {
        const ctx = getAudioCtx();
        if (!ctx) return;
        const now = ctx.currentTime + delay;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = type;
        osc.frequency.setValueAtTime(freq, now);
        gain.gain.setValueAtTime(gainVal, now);
        gain.gain.exponentialRampToValueAtTime(0.001, now + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(now);
        osc.stop(now + duration);
    } catch (_) {}
}

const sfx = {
    click: () => {
        unlockAudio();
        playTone(520, 0.06, 'triangle', 0.05);
    },
    correct: () => {
        playTone(523.25, 0.11, 'triangle', 0.09, 0);
        playTone(659.25, 0.14, 'triangle', 0.09, 0.09);
        playTone(783.99, 0.22, 'triangle', 0.09, 0.18);
    },
    wrong: () => {
        playTone(230, 0.16, 'sawtooth', 0.07, 0);
        playTone(170, 0.24, 'sawtooth', 0.07, 0.12);
    },
    victory: () => {
        [523.25, 659.25, 783.99, 1046.5].forEach((f, i) => playTone(f, 0.22, 'triangle', 0.09, i * 0.11));
    },
    _isDjPlaying: false,
    _djWanted: false,
    _djSource: null,
    _djGain: null,
    _djAudio: null,
    _djTimer: null,
    _djStep: 0,
    startDjLoop: async () => {
        if (!state.soundOn) return;
        sfx._djWanted = true;
        // Jika sudah sedang berputar, biarkan terus menyala tanpa restart dari awal
        if (sfx._isDjPlaying) {
            setDjBadgeVisible(true);
            return;
        }

        const ctx = getAudioCtx();

        // 1. Prioritas Utama: Web Audio Buffer jika AudioContext sudah running (bebas blokir setelah await fetch + volume 1.4x + loop mulus)
        if (ctx && !djAudioBuffer && djRawBytes) {
            await ensureDjBufferDecoded();
        }
        if (!sfx._djWanted || !state.soundOn || sfx._isDjPlaying) return;

        if (ctx && ctx.state === 'running' && djAudioBuffer) {
            try {
                const src = ctx.createBufferSource();
                src.buffer = djAudioBuffer;
                src.loop = true;

                const gainNode = ctx.createGain();
                gainNode.gain.setValueAtTime(1.4, ctx.currentTime);

                src.connect(gainNode);
                gainNode.connect(ctx.destination);
                src.start(0);

                sfx._djSource = src;
                sfx._djGain = gainNode;
                sfx._isDjPlaying = true;
                setDjBadgeVisible(true);
                return;
            } catch (_) {}
        }

        // 2. Prioritas Kedua: Native HTML5 <audio id="djStreakAudio">
        const domAudio = document.getElementById('djStreakAudio') || sfx._djAudio || new Audio('assets/audio/dj_streak.mp3');
        sfx._djAudio = domAudio;
        domAudio.muted = false;
        domAudio.loop = true;
        domAudio.volume = 1.0;

        try {
            await domAudio.play();
            if (!sfx._djWanted || !state.soundOn) {
                domAudio.pause();
                domAudio.currentTime = 0;
                return;
            }
            sfx._isDjPlaying = true;
            setDjBadgeVisible(true);
            return;
        } catch (_) {}

        // 3. Fallback Ketiga: Web Audio Synth DJ Beat
        sfx._startSynthFallback();
    },
    _startSynthFallback: () => {
        if (!state.soundOn || sfx._djTimer || !sfx._djWanted) return;
        const ctx = getAudioCtx();
        if (!ctx) return;

        const bassNotes = [110, 110, 130.81, 146.83, 110, 110, 164.81, 146.83];
        const leadNotes = [440, 523.25, 659.25, 587.33, 440, 659.25, 783.99, 659.25];
        sfx._djStep = 0;
        sfx._isDjPlaying = true;
        setDjBadgeVisible(true);

        sfx._djTimer = setInterval(() => {
            if (!state.soundOn || !sfx._djWanted) {
                sfx.stopDjLoop();
                return;
            }
            const step = sfx._djStep % 256;
            if (step % 4 === 0) playTone(95, 0.13, 'sine', 0.28, 0);
            if (step % 4 === 2) playTone(1400, 0.035, 'square', 0.07, 0);
            if (step % 2 === 0) {
                const b = bassNotes[(step / 2) % bassNotes.length];
                playTone(b, 0.15, 'sawtooth', 0.13, 0);
            }
            if (step % 4 === 0 || step % 4 === 3) {
                const l = leadNotes[Math.floor(step / 2) % leadNotes.length];
                playTone(l, 0.1, 'triangle', 0.11, 0);
            }
            sfx._djStep++;
        }, 117);
    },
    stopDjLoop: () => {
        sfx._djWanted = false;
        sfx._isDjPlaying = false;
        if (sfx._djSource) {
            try { sfx._djSource.stop(0); } catch (_) {}
            try { sfx._djSource.disconnect(); } catch (_) {}
            sfx._djSource = null;
        }
        if (sfx._djGain) {
            try { sfx._djGain.disconnect(); } catch (_) {}
            sfx._djGain = null;
        }
        const domAudio = document.getElementById('djStreakAudio') || sfx._djAudio;
        if (domAudio) {
            try {
                domAudio.pause();
                domAudio.currentTime = 0;
            } catch (_) {}
        }
        if (sfx._djTimer) {
            clearInterval(sfx._djTimer);
            sfx._djTimer = null;
        }
        setDjBadgeVisible(false);
    }
};

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// ---------------- THEME SWITCHER ----------------
function applyTheme(theme) {
    if (theme === 'pink' || theme === 'green') {
        document.documentElement.setAttribute('data-theme', theme);
    } else {
        document.documentElement.removeAttribute('data-theme');
        theme = 'default';
    }
    localStorage.setItem('skd_theme', theme);
    document.querySelectorAll('.theme-dot').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.theme === theme);
    });
}

// ---------------- INIT & STATUS DB ----------------
document.addEventListener('DOMContentLoaded', () => {
    applyTheme(localStorage.getItem('skd_theme') || 'default');
    document.querySelectorAll('.theme-dot').forEach(btn => {
        btn.addEventListener('click', () => {
            sfx.click();
            applyTheme(btn.dataset.theme || 'default');
        });
    });
    preloadDjMp3();
    document.addEventListener('pointerdown', unlockAudio, { passive: true });
    document.addEventListener('keydown', unlockAudio, { passive: true });
    bindEvents();
    loadStatus();
});

async function loadStatus() {
    const badge = document.getElementById('dbStatusBadge');
    const alertBox = document.getElementById('setupAlert');
    const docList = document.getElementById('docList');
    const lbList = document.getElementById('leaderboardList');
    const pdfScope = document.getElementById('pdfScope');
    const botPdfScope = document.getElementById('botPdfScope');

    try {
        const res = await fetch('api/get_status.php');
        const data = await res.json();

        if (!data.success) throw new Error(data.error || 'Gagal memuat status');

        const warnings = [];
        if (!data.api_key_ready) {
            warnings.push('⚠️ <strong>GEMINI_API_KEY</strong> belum diisi di <code>config/config.php</code>.');
        }
        if (data.total_docs === 0) {
            warnings.push('⚠️ Belum ada PDF di MySQL. Taruh 2 file PDF di <code>uploads/pdf/</code> lalu klik <code>run_import_pdf.bat</code> (atau jalankan <code>php cli/seed_demo.php</code> untuk uji coba).');
        }

        if (warnings.length > 0) {
            alertBox.innerHTML = warnings.join('<br>');
            alertBox.classList.remove('hidden');
            badge.textContent = `DB: ${data.total_docs} PDF`;
            badge.className = 'status-pill warn';
        } else {
            alertBox.classList.add('hidden');
            badge.textContent = `✓ ${data.total_docs} PDF (${data.total_pages} Hal)`;
            badge.className = 'status-pill ok';
        }

        // Render daftar PDF & dropdown
        pdfScope.innerHTML = '<option value="">-- Pilih Materi (TWK / TIU / TKP / Semuanya) --</option><option value="all">Semuanya (TWK + TIU + TKP)</option>';
        botPdfScope.innerHTML = '<option value="all">Cari di Semua PDF</option>';

        if (data.documents.length === 0) {
            docList.innerHTML = '<p class="muted small">Belum ada file PDF yang diimpor.</p>';
        } else {
            docList.innerHTML = data.documents.map(doc => {
                const opt = `<option value="${doc.id}">${escapeHtml(doc.filename)} (${doc.total_pages} hal)</option>`;
                const isSkripsi = doc.filename.toLowerCase().includes('catatan_bedah') || doc.filename.toLowerCase().includes('kode');
                if (isSkripsi) {
                    const skScope = document.getElementById('skripsiPdfScope');
                    if (skScope) skScope.innerHTML = `<option value="${doc.id}">${escapeHtml(doc.filename)} (${doc.total_pages} hal)</option>`;
                } else {
                    pdfScope.insertAdjacentHTML('beforeend', opt);
                }
                botPdfScope.insertAdjacentHTML('beforeend', opt);
                const learnScope = document.getElementById('learnDocSelect');
                if (learnScope) learnScope.insertAdjacentHTML('beforeend', opt);
                return `
                    <div class="doc-item">
                        <span>📄 ${escapeHtml(doc.filename)}</span>
                        <span class="doc-pages">${doc.total_pages} Hal</span>
                    </div>
                `;
            }).join('');
        }

        // Render Leaderboard
        if (data.leaderboard.length === 0) {
            lbList.innerHTML = '<p class="muted small">Belum ada skor tercatat. Jadilah yang pertama!</p>';
        } else {
            lbList.innerHTML = data.leaderboard.map((row, idx) => {
                const sec = Math.max(0, parseInt(row.duration_sec || 0, 10));
                const mm = String(Math.floor(sec / 60)).padStart(2, '0');
                const ss = String(sec % 60).padStart(2, '0');
                const sf = (row.source_file || '').toUpperCase();
                let cat = 'Semua';
                if (sf.includes('TIU')) cat = 'TIU';
                else if (sf.includes('TKP')) cat = 'TKP';
                else if (sf.includes('TWK')) cat = 'TWK';
                else if (sf.includes('CATATAN_BEDAH') || sf.includes('KODE')) cat = 'Skripsi';
                return `
                <div class="lb-item">
                    <span>
                        <strong>#${idx + 1}</strong> ${escapeHtml(row.player_name)}
                        <span class="source-chip" style="margin-left:4px; padding:1px 6px; font-size:0.72rem;">${cat}</span>
                        <span class="muted">(${row.correct_count}/${row.total_questions})</span>
                        <span class="muted" style="margin-left:6px;">🔥 ${row.max_streak || 0}</span>
                        <span class="muted" style="margin-left:6px;">⏱️ ${mm}:${ss}</span>
                    </span>
                    <span class="lb-score">${row.score} XP</span>
                </div>
            `;
            }).join('');
        }
    } catch (err) {
        badge.textContent = 'DB Error';
        badge.className = 'status-pill warn';
        alertBox.innerHTML = `❌ Gagal terhubung ke backend/MySQL: <code>${escapeHtml(err.message)}</code>. Pastikan Apache & MySQL di XAMPP/Laragon menyala dan <code>database/schema.sql</code> sudah diimpor.`;
        alertBox.classList.remove('hidden');
    }
}

// ---------------- EVENT BINDINGS ----------------
function bindEvents() {
    // Switch Tab (Kuis vs Bot)
    document.querySelectorAll('.mode-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.mode-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const tab = btn.dataset.tab;
            document.getElementById('quizTab').classList.toggle('active', tab === 'quiz');
            document.getElementById('botTab').classList.toggle('active', tab === 'bot');
            const learnTab = document.getElementById('learnTab');
            if (learnTab) learnTab.classList.toggle('active', tab === 'learn');
            const skripsiTab = document.getElementById('skripsiTab');
            if (skripsiTab) skripsiTab.classList.toggle('active', tab === 'skripsi');
            const lbTab = document.getElementById('leaderboardTab');
            if (lbTab) lbTab.classList.toggle('active', tab === 'leaderboard');
            if (tab === 'leaderboard') loadStatus();
        });
    });

    // Tombol Tes / Indikator DJ (klik untuk tes putar atau hentikan manual)
    const djBadge = document.getElementById('djPlayingBadge');
    if (djBadge) {
        djBadge.addEventListener('click', () => {
            unlockAudio();
            if (sfx._isDjPlaying) {
                sfx.stopDjLoop();
            } else {
                sfx.startDjLoop();
            }
        });
    }

    // Sound Toggle
    document.getElementById('soundToggleBtn').addEventListener('click', (e) => {
        state.soundOn = !state.soundOn;
        e.target.textContent = state.soundOn ? '🔊 SFX ON' : '🔇 SFX OFF';
        if (state.soundOn) sfx.click();
        else sfx.stopDjLoop();
    });

    // Pilih jumlah soal 1 - 10
    document.querySelectorAll('.q-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.q-chip').forEach(c => c.classList.remove('active'));
            chip.classList.add('active');
            state.selectedCount = parseInt(chip.dataset.val, 10);
            const qDisp = document.getElementById('qCountDisplay');
            if (qDisp) qDisp.textContent = `${state.selectedCount} Soal`;
        });
    });

    // Pilih kesulitan
    document.querySelectorAll('.diff-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            sfx.click();
            document.querySelectorAll('.diff-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            state.difficulty = btn.dataset.diff;
        });
    });

    // Mulai Kuis
    document.getElementById('quizSetupForm').addEventListener('submit', startQuiz);

    // Soal Berikutnya
    document.getElementById('nextQuestionBtn').addEventListener('click', handleNextQuestion);

    // Lihat Jawaban (Mode Kuis - Intip kunci tanpa mengunci soal agar user tetap bisa klik opsi benar!)
    const peekBtn = document.getElementById('peekAnswerBtn');
    if (peekBtn) {
        peekBtn.addEventListener('click', () => {
            const q = state.questions[state.currentIndex];
            if (!state.answeredCurrent && q) {
                peekQuizAnswer(q.id);
            }
        });
    }

    // Kembali dari pembahasan
    const backFbBtn = document.getElementById('backFromFeedbackBtn');
    if (backFbBtn) {
        backFbBtn.addEventListener('click', () => {
            sfx.click();
            stopTimer();
            showQuizView('lobbyView');
            if (state.activeQuizSource === 'skripsi') {
                document.getElementById('tabSkripsiBtn').click();
            }
            loadStatus();
        });
    }

    // Lanjut (generate soal baru) & Kembali ke lobby
    document.getElementById('continueQuizBtn').addEventListener('click', () => {
        startQuiz(null, false, true);
    });
    document.getElementById('playAgainBtn').addEventListener('click', () => {
        sfx.click();
        showQuizView('lobbyView');
        if (state.activeQuizSource === 'skripsi') {
            document.getElementById('tabSkripsiBtn').click();
        }
        loadStatus();
    });

    // Keyboard shortcut A/B/C/D & Enter saat bermain
    document.addEventListener('keydown', (e) => {
        const arenaVisible = !document.getElementById('arenaView').classList.contains('hidden');
        if (!arenaVisible) return;

        const key = e.key.toUpperCase();
        if (!state.answeredCurrent && ['A', 'B', 'C', 'D', 'E'].includes(key)) {
            const btn = document.querySelector(`.opt-btn[data-opt="${key}"]`);
            if (btn && !btn.disabled) btn.click();
        } else if (state.answeredCurrent && e.key === 'Enter') {
            document.getElementById('nextQuestionBtn').click();
        }
    });

    // Bot Chat Form & Skripsi Quiz Form
    document.getElementById('chatForm').addEventListener('submit', sendBotMessage);
    const skQuizForm = document.getElementById('skripsiQuizForm');
    if (skQuizForm) {
        skQuizForm.addEventListener('submit', (e) => {
            e.preventDefault();
            state.activeQuizSource = 'skripsi';
            state.skripsiScope = document.getElementById('skripsiPdfScope').value;
            state.skripsiTopic = document.getElementById('skripsiTopicFilter').value.trim();
            state.focusMode = document.getElementById('skripsiFocusMode')?.value || 'all';
            document.querySelectorAll('.mode-btn').forEach(b => b.classList.remove('active'));
            document.getElementById('tabSkripsiBtn').classList.add('active');
            document.getElementById('quizTab').classList.add('active');
            document.getElementById('botTab').classList.remove('active');
            const learnTab = document.getElementById('learnTab');
            if (learnTab) learnTab.classList.remove('active');
            const skripsiTab = document.getElementById('skripsiTab');
            if (skripsiTab) skripsiTab.classList.remove('active');
            startQuiz(null, true);
        });
    }
}

function showQuizView(viewId) {
    ['lobbyView', 'loadingView', 'arenaView', 'resultView'].forEach(id => {
        document.getElementById(id).classList.toggle('hidden', id !== viewId);
    });
}

// ---------------- AUTO-RANDOM TOPIC HELPER ----------------
async function ensureAllSkdTopicsLoaded() {
    if (Array.isArray(state.allSkdTopics) && state.allSkdTopics.length > 0) {
        return state.allSkdTopics;
    }
    try {
        const res = await fetch('api/learn_topics.php?mode=skd&document_id=');
        const json = await res.json();
        if (json.success && json.data && Array.isArray(json.data.topics)) {
            state.allSkdTopics = json.data.topics;
            return state.allSkdTopics;
        }
    } catch (_) {}
    return [];
}

function pickAutoRandomSkdTopic(rawScope) {
    const allPool = Array.isArray(state.allSkdTopics) ? state.allSkdTopics : [];
    if (allPool.length === 0) return '';

    let rotData = { nextCat: 0, used: { TIU: [], TKP: [], TWK: [], ALL: [] } };
    try {
        const saved = JSON.parse(localStorage.getItem('skd_auto_topic_rot') || 'null');
        if (saved && typeof saved === 'object') {
            rotData = {
                nextCat: Number.isInteger(saved.nextCat) ? saved.nextCat : 0,
                used: Object.assign({ TIU: [], TKP: [], TWK: [], ALL: [] }, saved.used || {})
            };
        }
    } catch (_) {}

    let targetCat = 'ALL';
    if (rawScope === 'all') {
        const cats = ['TIU', 'TKP', 'TWK'].filter(c => allPool.some(t => t.startsWith(`[${c}]`)));
        if (cats.length > 0) {
            const idx = rotData.nextCat % cats.length;
            targetCat = cats[idx];
            rotData.nextCat = (idx + 1) % cats.length;
        }
    } else {
        const pdfSel = document.getElementById('pdfScope');
        const opt = pdfSel ? pdfSel.querySelector(`option[value="${CSS.escape(String(rawScope))}"]`) : null;
        const optText = (opt ? opt.textContent : '').toUpperCase();
        if (optText.includes('TIU')) targetCat = 'TIU';
        else if (optText.includes('TKP')) targetCat = 'TKP';
        else if (optText.includes('TWK')) targetCat = 'TWK';
    }

    let candidates = targetCat === 'ALL'
        ? allPool
        : allPool.filter(t => t.startsWith(`[${targetCat}]`));

    // Prioritaskan subbab spesifik (yang memiliki kode "|", misal "[TIU] F1 | Serial figural") dibanding judul "Bab I." umum
    const specificSubbabs = candidates.filter(t => t.includes('|'));
    if (specificSubbabs.length > 0) {
        candidates = specificSubbabs;
    }
    if (candidates.length === 0) return '';

    const usedList = Array.isArray(rotData.used[targetCat]) ? rotData.used[targetCat] : [];
    let unused = candidates.filter(t => !usedList.includes(t));
    if (unused.length === 0) {
        rotData.used[targetCat] = [];
        unused = candidates;
    }

    const picked = unused[Math.floor(Math.random() * unused.length)];
    rotData.used[targetCat].push(picked);
    try {
        localStorage.setItem('skd_auto_topic_rot', JSON.stringify(rotData));
    } catch (_) {}

    return picked;
}

// ---------------- GAME LOOP: START QUIZ ----------------
async function startQuiz(e, fromSkripsi = false, keepStreak = false) {
    if (e && typeof e.preventDefault === 'function') {
        e.preventDefault();
        state.activeQuizSource = 'skd';
        state.focusMode = 'all';
    }
    sfx.click();

    const isSkripsi = fromSkripsi || state.activeQuizSource === 'skripsi';
    const rawName = keepStreak ? (state.activePlayerName || '') : document.getElementById('playerName').value.trim();
    const rawScope = isSkripsi
        ? (state.skripsiScope || 'all')
        : (keepStreak ? (state.activeScope || document.getElementById('pdfScope').value) : document.getElementById('pdfScope').value);

    if (!isSkripsi && !keepStreak && !rawScope) {
        alert('⚠️ Pilih Materi terlebih dahulu (TWK / TIU / TKP / Semuanya)!');
        document.getElementById('pdfScope').focus();
        return;
    }

    const randomNames = [
        'Pucuk Mangga', 'Pucuk Pisang', 'Pucuk Apel', 'Pucuk Jeruk', 'Pucuk Anggur',
        'Pucuk Semangka', 'Pucuk Melon', 'Pucuk Pepaya', 'Pucuk Nanas', 'Pucuk Durian',
        'Pucuk Rambutan', 'Pucuk Manggis', 'Pucuk Salak', 'Pucuk Duku', 'Pucuk Lengkeng',
        'Pucuk Alpukat', 'Pucuk Jambu Biji', 'Pucuk Jambu Air', 'Pucuk Belimbing', 'Pucuk Kedondong',
        'Pucuk Sirsak', 'Pucuk Srikaya', 'Pucuk Nangka', 'Pucuk Cempedak', 'Pucuk Sukun',
        'Pucuk Sawo', 'Pucuk Markisa', 'Pucuk Delima', 'Pucuk Kelapa', 'Pucuk Kurma',
        'Pucuk Tin', 'Pucuk Zaitun', 'Pucuk Stroberi', 'Pucuk Bluberi', 'Pucuk Rasberi',
        'Pucuk Ceri', 'Pucuk Persik', 'Pucuk Pir', 'Pucuk Kiwi', 'Pucuk Plum',
        'Pucuk Aprikot', 'Pucuk Lemon', 'Pucuk Jeruk Nipis', 'Pucuk Limau', 'Pucuk Buah Naga',
        'Pucuk Leci', 'Pucuk Matoa', 'Pucuk Kesemek', 'Pucuk Bengkuang', 'Pucuk Ubi',
        'Pucuk Singkong', 'Pucuk Labu', 'Pucuk Kangkung', 'Pucuk Bayam', 'Pucuk Sawi',
        'Pucuk Pakis', 'Pucuk Kemangi', 'Pucuk Seledri', 'Pucuk Daun Bawang', 'Pucuk Kelor',
        'Pucuk Katuk', 'Pucuk Genjer', 'Pucuk Selada', 'Pucuk Kol', 'Pucuk Brokoli',
        'Pucuk Kembang Kol', 'Pucuk Wortel', 'Pucuk Kentang', 'Pucuk Tomat', 'Pucuk Cabai',
        'Pucuk Terong', 'Pucuk Timun', 'Pucuk Pare', 'Pucuk Oyong', 'Pucuk Kacang Panjang',
        'Pucuk Buncis', 'Pucuk Kedelai', 'Pucuk Jagung', 'Pucuk Padi', 'Pucuk Gandum',
        'Pucuk Tebu', 'Pucuk Bambu', 'Pucuk Teh', 'Pucuk Kopi', 'Pucuk Kakao',
        'Pucuk Cengkeh', 'Pucuk Pala', 'Pucuk Kayu Manis', 'Pucuk Jahe', 'Pucuk Kunyit',
        'Pucuk Lengkuas', 'Pucuk Serai', 'Pucuk Pandan', 'Pucuk Sirih', 'Pucuk Lidah Buaya',
        'Pucuk Kaktus', 'Pucuk Mawar', 'Pucuk Melati', 'Pucuk Anggrek', 'Pucuk Beringin'
    ];
    const autoName = randomNames[Math.floor(Math.random() * randomNames.length)];
    const finalName = (rawName && rawName !== '-') ? rawName : autoName;

    if (!keepStreak) {
        state.activePlayerName = finalName;
        state.activeScope = rawScope;
    }

    // Tentukan topik: jika user tidak memilih dropdown latihan & tidak mengetik manual, isi otomatis secara random!
    let finalTopic = '';
    if (isSkripsi) {
        finalTopic = state.skripsiTopic || '';
    } else {
        const topicSel = document.getElementById('quizTopicSelect');
        const topicInp = document.getElementById('topicFilter');
        const selVal = topicSel ? topicSel.value.trim() : '';
        const inpVal = topicInp ? topicInp.value.trim() : '';
        const isManualInput = inpVal !== '' && (!topicInp || topicInp.dataset.autoFilled !== '1');

        if (!keepStreak) {
            if (selVal !== '' || isManualInput) {
                state.autoRandomTopicMode = false;
                finalTopic = inpVal || selVal;
            } else {
                state.autoRandomTopicMode = true;
                await ensureAllSkdTopicsLoaded();
                finalTopic = pickAutoRandomSkdTopic(rawScope);
                if (topicInp && finalTopic) {
                    topicInp.value = finalTopic;
                    topicInp.dataset.autoFilled = '1';
                }
            }
            state.activeTopicFilter = finalTopic;
        } else {
            if (state.autoRandomTopicMode) {
                await ensureAllSkdTopicsLoaded();
                finalTopic = pickAutoRandomSkdTopic(rawScope);
                if (topicInp && finalTopic) {
                    topicInp.value = finalTopic;
                    topicInp.dataset.autoFilled = '1';
                }
                state.activeTopicFilter = finalTopic;
            } else {
                finalTopic = state.activeTopicFilter || inpVal || selVal;
            }
        }
    }

    const payload = {
        player_name: finalName,
        num_questions: state.selectedCount,
        pdf_scope: rawScope,
        topic_filter: finalTopic,
        difficulty: state.difficulty,
        focus_mode: isSkripsi ? (state.focusMode || 'all') : 'all'
    };

    const studyPlayerBadge = document.getElementById('quizStudyPlayerBadge');
    if (studyPlayerBadge) {
        studyPlayerBadge.textContent = finalTopic
            ? `🎲 ${finalName} • ${finalTopic}`
            : `🎲 ${finalName}`;
    }
    showQuizView('loadingView');
    document.getElementById('loadingSubtext').textContent = finalTopic
        ? `🎲 Pemain: ${finalName} — Topik: ${finalTopic}`
        : `🎲 Pemain: ${finalName} — Menyiapkan ${payload.num_questions} soal dari database PDF...`;

    try {
        const res = await fetch('api/generate_quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!data.success) {
            throw new Error(data.error || 'Gagal membuat soal.');
        }

        state.sessionId = data.session_id;

        const noteBox = document.getElementById('quizStudyNote');
        const noteText = document.getElementById('quizStudyNoteText');
        if (noteBox && noteText) {
            if (data.study_note) {
                noteText.textContent = data.study_note;
                noteBox.classList.remove('hidden');
            } else {
                noteBox.classList.add('hidden');
            }
        }
        state.questions = data.questions;
        state.currentIndex = 0;
        if (!keepStreak) {
            state.score = 0;
            state.streak = 0;
        }
        state.elapsedSeconds = 0;

        startTimer();
        showQuizView('arenaView');
        renderCurrentQuestion();
    } catch (err) {
        alert('Gagal memulai kuis:\n' + err.message);
        showQuizView('lobbyView');
    }
}

function startTimer() {
    stopTimer();
    const timerEl = document.getElementById('hudTimer');
    timerEl.textContent = '00:00';
    state.timerInterval = setInterval(() => {
        state.elapsedSeconds++;
        const m = String(Math.floor(state.elapsedSeconds / 60)).padStart(2, '0');
        const s = String(state.elapsedSeconds % 60).padStart(2, '0');
        timerEl.textContent = `${m}:${s}`;
    }, 1000);
}

function stopTimer() {
    if (state.timerInterval) {
        clearInterval(state.timerInterval);
        state.timerInterval = null;
    }
}

// ---------------- RENDER SOAL SATU PER SATU ----------------
function renderCurrentQuestion() {
    const q = state.questions[state.currentIndex];
    const total = state.questions.length;
    state.answeredCurrent = false;

    // Update HUD
    document.getElementById('hudProgress').textContent = `${state.currentIndex + 1} / ${total}`;
    document.getElementById('hudProgressBar').style.width = `${((state.currentIndex + 1) / total) * 100}%`;
    document.getElementById('hudScore').textContent = state.score;
    document.getElementById('hudStreak').textContent = `🔥 ${state.streak}`;

    // Re-trigger animasi kartu soal
    const card = document.getElementById('questionCard');
    card.style.animation = 'none';
    card.offsetHeight;
    card.style.animation = null;

    document.getElementById('qBadge').textContent = `SOAL #${q.question_number}`;
    document.getElementById('questionText').textContent = q.question_text;

    const imgWrap = document.getElementById('questionImageWrap');
    const imgEl = document.getElementById('questionPageImg');
    if (imgWrap && imgEl) {
        const sf = (q.source_file || '').toUpperCase();
        const sp = parseInt(q.source_page || 0, 10);
        const directUrl = q.image_url || ((sf.includes('TIU') && sp >= 413 && sp <= 545)
            ? `uploads/pages/tiu_p-${String(sp).padStart(3, '0')}.png`
            : '');
        if (directUrl) {
            imgEl.src = directUrl;
            imgWrap.classList.remove('hidden');
        } else {
            imgEl.removeAttribute('src');
            imgWrap.classList.add('hidden');
        }
    }
    const fbImgWrap = document.getElementById('feedbackImageWrap');
    const fbImgEl = document.getElementById('feedbackPageImg');
    if (fbImgWrap && fbImgEl) {
        fbImgEl.removeAttribute('src');
        fbImgWrap.classList.add('hidden');
    }

    const formattedQ = escapeHtml(q.question_text)
        .replace(/\r?\n/g, '<br>')
        .replace(/\s+(\d+\))\s+/g, '<br>$1 ')
        .replace(/(?<!ayat\s)(?<!pasal\s)\s*(\(\d+\))\s+/gi, '<br>$1 ');
    document.getElementById('questionText').innerHTML = formattedQ;
    const optionsGrid = document.getElementById('optionsGrid');
    optionsGrid.innerHTML = ['A', 'B', 'C', 'D', 'E'].filter(letter => q.options && q.options[letter] !== undefined).map(letter => `
        <button type="button" class="opt-btn" data-opt="${letter}">
            <span class="opt-key">${letter}</span>
            <span>${escapeHtml(q.options[letter])}</span>
        </button>
    `).join('');

    state.pendingOption = null;
    const confirmBtn = document.getElementById('confirmAnswerBtn');
    if (confirmBtn) {
        confirmBtn.classList.add('hidden');
        confirmBtn.disabled = false;
        confirmBtn.onclick = () => {
            if (state.pendingOption && !state.answeredCurrent) {
                confirmBtn.classList.add('hidden');
                submitAnswer(q.id, state.pendingOption);
            }
        };
    }

    optionsGrid.querySelectorAll('.opt-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            if (state.answeredCurrent) return;
            sfx.click();
            optionsGrid.querySelectorAll('.opt-btn').forEach(b => b.classList.remove('selected'));
            btn.classList.add('selected');
            state.pendingOption = btn.dataset.opt;
            if (confirmBtn) {
                confirmBtn.textContent = `✅ Kirim Jawaban (${state.pendingOption})`;
                confirmBtn.classList.remove('hidden');
            }
        });
    });

    const peekBtn = document.getElementById('peekAnswerBtn');
    if (peekBtn) {
        peekBtn.disabled = false;
        peekBtn.style.opacity = '1';
        peekBtn.textContent = '👁️ Lihat Jawaban';
    }

    const fb = document.getElementById('answerFeedback');
    fb.classList.add('hidden');
    fb.classList.remove('is-correct', 'is-wrong');
}

async function peekQuizAnswer(questionId) {
    if (state.answeredCurrent) return;
    sfx.click();
    const peekBtn = document.getElementById('peekAnswerBtn');
    if (peekBtn) peekBtn.disabled = true;

    try {
        const res = await fetch('api/check_answer.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: state.sessionId,
                question_id: questionId,
                selected_option: 'PEEK',
                current_streak: state.streak
            })
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Gagal memuat kunci jawaban.');

        const correctBtn = document.querySelector(`.opt-btn[data-opt="${data.correct_option}"]`);
        if (correctBtn) correctBtn.classList.add('peek-hint');
        if (peekBtn) {
            peekBtn.textContent = `👁️ Kunci: ${data.correct_option} (Klik opsi ${data.correct_option}!)`;
            peekBtn.style.opacity = '0.9';
        }
    } catch (err) {
        alert('Gagal melihat kunci jawaban: ' + err.message);
        if (peekBtn) peekBtn.disabled = false;
    }
}

async function submitAnswer(questionId, selectedOption) {
    if (state.answeredCurrent) return;
    state.answeredCurrent = true;
    unlockAudio();

    const buttons = document.querySelectorAll('.opt-btn');
    buttons.forEach(b => (b.disabled = true));
    const peekBtn = document.getElementById('peekAnswerBtn');
    if (peekBtn) {
        peekBtn.disabled = true;
        peekBtn.style.opacity = '0.45';
    }

    try {
        const res = await fetch('api/check_answer.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: state.sessionId,
                question_id: questionId,
                selected_option: selectedOption,
                current_streak: state.streak
            })
        });
        const rawText = await res.text();
        let data;
        try {
            data = JSON.parse(rawText);
        } catch (_) {
            throw new Error('Respons server bukan JSON valid: ' + rawText.slice(0, 150));
        }
        if (!data.success) throw new Error(data.error || 'Gagal memvalidasi jawaban.');

        const isPeek = (selectedOption === 'PEEK');
        const selectedBtn = isPeek ? null : document.querySelector(`.opt-btn[data-opt="${selectedOption}"]`);
        const correctBtn = document.querySelector(`.opt-btn[data-opt="${data.correct_option}"]`);

        state.score += data.points_earned;
        state.streak = data.new_streak;
        document.getElementById('hudScore').textContent = state.score;
        document.getElementById('hudStreak').textContent = `🔥 ${state.streak}`;

        if (data.is_correct) {
            if (selectedBtn) selectedBtn.classList.add('correct');
            sfx.correct();
            if (state.streak >= 10) {
                sfx.startDjLoop();
            }
        } else if (isPeek) {
            if (correctBtn) correctBtn.classList.add('correct');
            sfx.click();
            sfx.stopDjLoop();
        } else {
            if (selectedBtn) selectedBtn.classList.add('wrong');
            if (correctBtn) correctBtn.classList.add('correct');
            sfx.wrong();
            sfx.stopDjLoop();
        }

        // Tampilkan feedback + jawaban asli & sumber PDF
        const fb = document.getElementById('answerFeedback');
        fb.classList.remove('hidden');
        fb.classList.add(data.is_correct ? 'is-correct' : 'is-wrong');

        document.getElementById('feedbackTitle').textContent = data.is_correct
            ? '✅ TEPAT SEKALI!'
            : (isPeek
                ? `👁️ Kunci Jawaban: ${data.correct_option}`
                : `❌ Kurang Tepat — Jawaban Asli: ${data.correct_option}`);
        const sec = Math.max(0, state.elapsedSeconds || 0);
        const mm = String(Math.floor(sec / 60)).padStart(2, '0');
        const ss = String(sec % 60).padStart(2, '0');
        const xpText = data.points_earned > 0
            ? `+${data.points_earned} XP` + (data.combo_bonus > 0 ? ` (Combo +${data.combo_bonus})` : '')
            : '+0 XP';
        document.getElementById('feedbackPoints').textContent = `${xpText} • ⏱️ ${mm}:${ss}`;
        document.getElementById('feedbackExplanation').innerHTML =
            escapeHtml(data.explanation || '').replace(/\r?\n/g, '<br>');
        const fbImgWrap = document.getElementById('feedbackImageWrap');
        const fbImgEl = document.getElementById('feedbackPageImg');
        if (fbImgWrap && fbImgEl) {
            if (data.pembahasan_image_url) {
                fbImgEl.src = data.pembahasan_image_url;
                fbImgWrap.classList.remove('hidden');
            } else {
                fbImgEl.removeAttribute('src');
                fbImgWrap.classList.add('hidden');
            }
        }
        document.getElementById('feedbackSourceMeta').textContent =
            `📄 Sumber Asli: ${data.source_file} — Halaman ${data.source_page}`;
        document.getElementById('feedbackQuote').textContent = `"${data.source_quote}"`;

        const isLast = (state.currentIndex === state.questions.length - 1);
        document.getElementById('nextQuestionBtn').textContent = isLast
            ? '➡️ Lanjut (Soal Baru)'
            : 'Soal Berikutnya →';
    } catch (err) {
        alert('Error validasi jawaban: ' + err.message);
        state.answeredCurrent = false;
        buttons.forEach(b => (b.disabled = false));
        if (peekBtn) {
            peekBtn.disabled = false;
            peekBtn.style.opacity = '1';
        }
    }
}

async function handleNextQuestion() {
    sfx.click();
    if (state.currentIndex < state.questions.length - 1) {
        state.currentIndex++;
        renderCurrentQuestion();
    } else {
        // Simpan skor sesi ke leaderboard di background lalu langsung generate soal baru
        fetch('api/finish_quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: state.sessionId })
        }).catch(() => {});
        startQuiz(null, false, true);
    }
}

async function finishQuiz() {
    stopTimer();
    const studyPlayerBadge = document.getElementById('quizStudyPlayerBadge');
    if (studyPlayerBadge) {
        studyPlayerBadge.textContent = `🎲 ${finalName}`;
    }
    showQuizView('loadingView');
    document.getElementById('loadingSubtext').textContent = 'Menghitung skor akhir & merangkum jawaban asli dari 2 PDF...';

    try {
        const res = await fetch('api/finish_quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ session_id: state.sessionId })
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error);

        const s = data.summary;
        document.getElementById('resRank').textContent = s.rank_grade;
        document.getElementById('resHeadline').textContent = `Kerja Bagus, ${s.player_name}!`;
        document.getElementById('resScore').textContent = `${s.score} XP`;
        document.getElementById('resAccuracy').textContent = `${s.accuracy}%`;
        document.getElementById('resCorrectWrong').textContent = `${s.correct_count} / ${s.wrong_count}`;
        document.getElementById('resStreak').textContent = `🔥 ${s.max_streak}`;

        const reviewList = document.getElementById('reviewList');
        reviewList.innerHTML = data.review.map(item => `
            <div class="review-item ${item.is_correct ? 'ok' : 'bad'}">
                <div class="review-q">${item.is_correct ? '✅' : '❌'} Soal #${item.question_number}: ${escapeHtml(item.question_text)}</div>
                <div class="review-ans">
                    <div>Jawabanmu: <strong>${escapeHtml(item.user_option || '-')}. ${escapeHtml(item.user_text)}</strong></div>
                    <div>Jawaban Asli: <strong class="green">${escapeHtml(item.correct_option)}. ${escapeHtml(item.correct_text)}</strong></div>
                </div>
                <p class="small muted" style="margin-bottom:8px;">${escapeHtml(item.explanation)}</p>
                <div class="source-callout" style="margin-bottom:0;">
                    <div class="source-tag">📄 ${escapeHtml(item.source_file)} — Halaman ${item.source_page}</div>
                    <blockquote>"${escapeHtml(item.source_quote)}"</blockquote>
                </div>
            </div>
        `).join('');

        sfx.victory();
        showQuizView('resultView');
    } catch (err) {
        alert('Gagal menyelesaikan sesi: ' + err.message);
        showQuizView('lobbyView');
    }
}

// ---------------- BOT TANYA JAWAB ----------------
async function sendSkripsiMessage(e) {
    e.preventDefault();
    const input = document.getElementById('skripsiChatInput');
    const sendBtn = document.getElementById('skripsiChatSendBtn');
    const box = document.getElementById('skripsiMessages');
    const question = input.value.trim();
    if (!question) return;

    sfx.click();
    input.value = '';
    input.disabled = true;
    sendBtn.disabled = true;

    box.insertAdjacentHTML('beforeend', `<div class="msg user"><div class="msg-bubble">${escapeHtml(question)}</div></div>`);
    const typingId = 'sk-typing-' + Date.now();
    box.insertAdjacentHTML('beforeend', `<div class="msg bot" id="${typingId}"><div class="msg-bubble muted">Mencari di Catatan Bedah Daftar Kode...</div></div>`);
    box.scrollTop = box.scrollHeight;

    try {
        const res = await fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                question,
                pdf_scope: document.getElementById('skripsiPdfScope').value
            })
        });
        const data = await res.json();
        document.getElementById(typingId)?.remove();

        if (!data.success) throw new Error(data.error || 'Gagal memproses pertanyaan.');

        let sourcesHtml = '';
        if (data.sources && data.sources.length > 0) {
            sourcesHtml = `<div class="msg-sources"><strong>Sumber PDF:</strong> ${
                data.sources.map(s => `<span class="source-chip">📄 ${escapeHtml(s.filename)} (Hal. ${s.page})</span>`).join(' ')
            }</div>`;
        }
        box.insertAdjacentHTML('beforeend', `
            <div class="msg bot">
                <div class="msg-bubble">${formatSimpleMarkdown(data.answer)}${sourcesHtml}</div>
            </div>
        `);
    } catch (err) {
        document.getElementById(typingId)?.remove();
        box.insertAdjacentHTML('beforeend', `<div class="msg bot"><div class="msg-bubble" style="color:var(--red);">❌ ${escapeHtml(err.message)}</div></div>`);
    } finally {
        input.disabled = false;
        sendBtn.disabled = false;
        input.focus();
        box.scrollTop = box.scrollHeight;
    }
}

async function sendBotMessage(e) {
    e.preventDefault();
    const input = document.getElementById('chatInput');
    const sendBtn = document.getElementById('chatSendBtn');
    const question = input.value.trim();
    if (!question) return;

    // Intercept /learn slash command
    if (/^\/learn(\s+|$)/i.test(question)) {
        const topic = question.replace(/^\/learn\s*/i, '').trim();
        input.value = '';
        sfx.click();
        const learnBtn = document.getElementById('tabLearnBtn');
        if (learnBtn) learnBtn.click();
        if (topic) {
            LearnMode.start(topic);
        } else {
            const topicEl = document.getElementById('learnTopicInput');
            if (topicEl) topicEl.focus();
        }
        return;
    }

    sfx.click();
    appendChatBubble('user', question);
    input.value = '';
    input.disabled = true;
    sendBtn.disabled = true;

    const thinkingNode = appendChatBubble('bot', '⏳ Mencari referensi di database 2 PDF & merangkum jawaban...');

    try {
        const res = await fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                question,
                pdf_scope: document.getElementById('botPdfScope').value
            })
        });
        const data = await res.json();
        thinkingNode.remove();

        if (!data.success) {
            appendChatBubble('bot', '❌ ' + (data.error || 'Terjadi kesalahan.'));
        } else {
            appendChatBubble('bot', data.answer, data.sources || []);
        }
    } catch (err) {
        thinkingNode.remove();
        appendChatBubble('bot', '❌ Gagal menghubungi server: ' + err.message);
    } finally {
        input.disabled = false;
        sendBtn.disabled = false;
        input.focus();
    }
}

function appendChatBubble(role, text, sources = []) {
    const container = document.getElementById('chatMessages');
    const wrap = document.createElement('div');
    wrap.className = `msg ${role}`;

    let sourcesHtml = '';
    if (sources.length > 0) {
        const chips = sources.map(s =>
            `<span class="src-chip" title="${escapeHtml(s.snippet)}">📄 ${escapeHtml(s.filename)} (Hal. ${s.page})</span>`
        ).join('');
        sourcesHtml = `<div class="chat-sources">${chips}</div>`;
    }

    wrap.innerHTML = `<div class="msg-bubble">${escapeHtml(text)}</div>${sourcesHtml}`;
    container.appendChild(wrap);
    container.scrollTop = container.scrollHeight;
    return wrap;
}


// ============================================================
// MODE /learn CONTROLLER
// ============================================================
const LearnMode = (() => {
    const STORAGE_KEY = 'pdf_quest_learn_token';
    let sessionToken = localStorage.getItem(STORAGE_KEY) || null;
    let currentStep = 1;
    let totalSteps = 5;
    let checkpointAnswered = false;

    const el = (id) => document.getElementById(id);

    function showSection(sectionId) {
        ['learnSkeleton', 'learnLessonCard', 'learnCompleteCard'].forEach(id => {
            const node = el(id);
            if (node) node.classList.toggle('hidden', id !== sectionId);
        });
    }

    function hideAll() {
        ['learnSkeleton', 'learnLessonCard', 'learnCompleteCard'].forEach(id => {
            const node = el(id);
            if (node) node.classList.add('hidden');
        });
    }

    function renderLesson(data) {
        sessionToken = data.session_token;
        localStorage.setItem(STORAGE_KEY, sessionToken);

        currentStep = data.current_step;
        totalSteps = data.total_steps;
        checkpointAnswered = Boolean(data.checkpoint_answered);

        const lesson = data.lesson;
        el('learnStepLabel').textContent = `Step ${currentStep} / ${totalSteps}`;
        const pct = Math.min(100, Math.round((currentStep / totalSteps) * 100));
        el('learnProgressFill').style.width = `${pct}%`;
        el('learnXpBadge').textContent = `⚡ ${data.xp_earned ?? 0} XP`;
        el('learnCacheBadge').classList.toggle('hidden', !data.cached);

        el('learnModuleTitle').textContent = lesson.module_title || 'Micro-Lesson';
        el('learnObjectivePill').textContent = lesson.learning_objective || '';

        const kpList = el('learnKeyPointsList');
        kpList.innerHTML = (lesson.key_points || [])
            .map(pt => `<li>${escapeHtml(pt)}</li>`)
            .join('');

        el('learnDeepExplanation').textContent = lesson.deep_explanation || '';
        el('learnPdfExample').textContent = lesson.pdf_example || '-';

        const citWrap = el('learnCitations');
        citWrap.innerHTML = (lesson.citations || [])
            .map(c => `<span class="learn-citation-pill">📄 ${escapeHtml(c.file)} • Hal. ${c.page}</span>`)
            .join('');

        // Checkpoint
        const cp = lesson.checkpoint || {};
        el('learnCheckpointQuestion').textContent = cp.question || '';
        const optWrap = el('learnCheckpointOptions');
        const fbEl = el('learnCheckpointFeedback');
        const nextArea = el('learnNextArea');

        fbEl.classList.add('hidden');
        fbEl.className = 'learn-checkpoint-feedback hidden';
        nextArea.classList.add('hidden');

        const options = cp.options || {};
        optWrap.innerHTML = Object.entries(options).map(([key, val]) => `
            <button type="button" class="learn-opt-btn" data-opt="${escapeHtml(key)}">
                <span class="learn-opt-key">${escapeHtml(key)}.</span>
                <span>${escapeHtml(val)}</span>
            </button>
        `).join('');

        optWrap.querySelectorAll('.learn-opt-btn').forEach(btn => {
            btn.addEventListener('click', () => submitCheckpoint(btn.dataset.opt));
            if (checkpointAnswered) btn.disabled = true;
        });

        const learnPeekBtn = el('learnPeekBtn');
        if (learnPeekBtn) {
            learnPeekBtn.disabled = checkpointAnswered;
            learnPeekBtn.style.opacity = checkpointAnswered ? '0.45' : '1';
            learnPeekBtn.textContent = '👁️ Lihat Jawaban';
        }

        // Suggested subtopics
        const sugWrap = el('learnSuggestedSubtopics');
        const subs = lesson.next_suggested_subtopics || [];
        sugWrap.innerHTML = subs.map(s => `
            <button type="button" class="learn-subtopic-chip" data-sub="${escapeHtml(s)}">
                ✨ ${escapeHtml(s)}
            </button>
        `).join('');
        sugWrap.querySelectorAll('.learn-subtopic-chip').forEach(chip => {
            chip.addEventListener('click', () => nextStep(chip.dataset.sub));
        });

        el('learnNextBtn').textContent = currentStep >= totalSteps
            ? '🏁 Selesaikan Sesi Belajar'
            : 'Lanjut ke Step Berikutnya →';

        if (checkpointAnswered) {
            nextArea.classList.remove('hidden');
        }

        showSection('learnLessonCard');
    }

    function renderComplete(data) {
        localStorage.removeItem(STORAGE_KEY);
        sessionToken = null;

        el('learnCompleteTopic').textContent = `Topik: ${data.topic}`;
        el('learnFinalXp').textContent = `${data.total_xp} XP`;
        el('learnFinalAccuracy').textContent = `${data.accuracy}%`;
        el('learnFinalSteps').textContent = `${data.total_steps}`;
        el('learnCoveredSubtopics').innerHTML = (data.covered_subtopics || [])
            .map(s => `<li>${escapeHtml(s)}</li>`)
            .join('');

        sfx.victory();
        showSection('learnCompleteCard');
    }

    async function start(topicOverride = null) {
        const topicInput = el('learnTopicInput');
        const topic = (topicOverride !== null ? topicOverride : topicInput.value).trim();
        if (!topic) return;
        if (topicOverride !== null) topicInput.value = topic;

        const docVal = el('learnDocSelect').value;
        const stepsVal = parseInt(el('learnStepsSelect').value, 10) || 5;

        sfx.click();
        showSection('learnSkeleton');
        el('learnStartBtn').disabled = true;

        try {
            const res = await fetch('api/learn_start.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    topic,
                    document_id: docVal ? parseInt(docVal, 10) : null,
                    total_steps: stepsVal
                })
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.error || 'Gagal memulai sesi /learn.');
                hideAll();
                return;
            }
            renderLesson(json.data);
        } catch (err) {
            alert('Terjadi kesalahan jaringan: ' + err.message);
            hideAll();
        } finally {
            el('learnStartBtn').disabled = false;
        }
    }

    async function peekCheckpoint() {
        if (checkpointAnswered || !sessionToken) return;
        sfx.click();
        const learnPeekBtn = el('learnPeekBtn');
        if (learnPeekBtn) learnPeekBtn.disabled = true;

        try {
            const res = await fetch('api/learn_checkpoint.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_token: sessionToken,
                    step_number: currentStep,
                    selected_option: 'PEEK'
                })
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.error || 'Gagal melihat jawaban.');
                if (learnPeekBtn) learnPeekBtn.disabled = false;
                return;
            }
            const correctOpt = json.data.correct_option;
            el('learnCheckpointOptions').querySelectorAll('.learn-opt-btn').forEach(btn => {
                if (btn.dataset.opt === correctOpt) btn.classList.add('peek-hint');
            });
            if (learnPeekBtn) {
                learnPeekBtn.textContent = `👁️ Kunci: ${correctOpt} (Klik opsi ${correctOpt}!)`;
                learnPeekBtn.style.opacity = '0.9';
            }
        } catch (err) {
            alert('Error: ' + err.message);
            if (learnPeekBtn) learnPeekBtn.disabled = false;
        }
    }

    async function submitCheckpoint(selectedOption) {
        if (checkpointAnswered || !sessionToken) return;
        unlockAudio();
        const optBtns = el('learnCheckpointOptions').querySelectorAll('.learn-opt-btn');
        optBtns.forEach(b => (b.disabled = true));
        const learnPeekBtn = el('learnPeekBtn');
        if (learnPeekBtn) {
            learnPeekBtn.disabled = true;
            learnPeekBtn.style.opacity = '0.45';
        }

        try {
            const res = await fetch('api/learn_checkpoint.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_token: sessionToken,
                    step_number: currentStep,
                    selected_option: selectedOption
                })
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.error || 'Gagal memeriksa checkpoint.');
                optBtns.forEach(b => (b.disabled = false));
                if (learnPeekBtn) {
                    learnPeekBtn.disabled = false;
                    learnPeekBtn.style.opacity = '1';
                }
                return;
            }

            checkpointAnswered = true;
            const d = json.data;
            const isPeek = (selectedOption === 'PEEK');
            el('learnXpBadge').textContent = `⚡ ${d.total_xp} XP`;

            optBtns.forEach(btn => {
                if (btn.dataset.opt === d.correct_option) {
                    btn.classList.add('correct');
                } else if (!isPeek && btn.dataset.opt === selectedOption && !d.is_correct) {
                    btn.classList.add('wrong');
                }
            });

            const fbEl = el('learnCheckpointFeedback');
            fbEl.classList.remove('hidden');
            fbEl.classList.add(d.is_correct ? 'ok' : 'err');
            fbEl.innerHTML = d.is_correct
                ? `<strong>✅ Benar! (+${d.xp_awarded} XP)</strong> ${escapeHtml(d.explanation)}`
                : (isPeek
                    ? `<strong>👁️ Kunci Jawaban: ${escapeHtml(d.correct_option)}</strong>. ${escapeHtml(d.explanation)}`
                    : `<strong>❌ Kurang tepat (+${d.xp_awarded} XP).</strong> Jawaban benar: <b>${escapeHtml(d.correct_option)}</b>. ${escapeHtml(d.explanation)}`);

            if (d.is_correct) {
                sfx.correct();
                sfx.startDjLoop();
            } else if (isPeek) {
                sfx.click();
                sfx.stopDjLoop();
            } else {
                sfx.wrong();
                sfx.stopDjLoop();
            }

            el('learnNextArea').classList.remove('hidden');
        } catch (err) {
            alert('Error checkpoint: ' + err.message);
            optBtns.forEach(b => (b.disabled = false));
            if (learnPeekBtn) {
                learnPeekBtn.disabled = false;
                learnPeekBtn.style.opacity = '1';
            }
        }
    }

    async function nextStep(preferredSubtopic = null) {
        if (!sessionToken) return;
        sfx.click();
        showSection('learnSkeleton');

        try {
            const res = await fetch('api/learn_next.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    session_token: sessionToken,
                    preferred_subtopic: preferredSubtopic
                })
            });
            const json = await res.json();
            if (!json.success) {
                alert(json.error || 'Gagal memuat step berikutnya.');
                showSection('learnLessonCard');
                return;
            }
            if (json.data.completed) {
                renderComplete(json.data);
            } else {
                renderLesson(json.data);
            }
        } catch (err) {
            alert('Error next step: ' + err.message);
            showSection('learnLessonCard');
        }
    }

    async function restoreIfActive() {
        if (!sessionToken) return;
        try {
            const res = await fetch(`api/learn_status.php?session_token=${encodeURIComponent(sessionToken)}`);
            const json = await res.json();
            if (!json.success) {
                localStorage.removeItem(STORAGE_KEY);
                sessionToken = null;
                return;
            }
            if (json.data.completed) {
                renderComplete(json.data);
            } else {
                el('learnTopicInput').value = json.data.topic || '';
                renderLesson(json.data);
            }
        } catch (_) {
            // Silent fail on restore
        }
    }

    function resetSession() {
        sfx.click();
        localStorage.removeItem(STORAGE_KEY);
        sessionToken = null;
        hideAll();
        el('learnTopicInput').focus();
    }

    async function loadTopics() {
        const docSel = el('learnDocSelect');
        const subSel = el('learnSubtopicSelect');
        if (!docSel || !subSel) return;

        const docId = docSel.value || '';
        subSel.innerHTML = '<option value="">Memuat daftar bab...</option>';
        try {
            const res = await fetch(`api/learn_topics.php?document_id=${encodeURIComponent(docId)}`);
            const json = await res.json();
            const topics = (json.success && json.data && Array.isArray(json.data.topics)) ? json.data.topics : [];
            subSel.innerHTML = '<option value="">-- Pilih atau ketik manual --</option>' +
                topics.map(t => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`).join('');
        } catch (_) {
            subSel.innerHTML = '<option value="">-- Ketik topik manual --</option>';
        }
    }

    function init() {
        const form = el('learnSetupForm');
        if (!form) return;
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            start();
        });
        el('learnDocSelect').addEventListener('change', loadTopics);
        el('learnSubtopicSelect').addEventListener('change', (e) => {
            if (e.target.value) {
                el('learnTopicInput').value = e.target.value;
            }
        });
        el('learnNextBtn').addEventListener('click', () => nextStep(null));
        el('learnResetBtn').addEventListener('click', resetSession);
        el('learnNewTopicBtn').addEventListener('click', resetSession);
        const learnPeekBtn = el('learnPeekBtn');
        if (learnPeekBtn) {
            learnPeekBtn.addEventListener('click', () => peekCheckpoint());
        }
        loadTopics();
        loadQuizTopics();
        restoreIfActive();
    }

    async function loadQuizTopics() {
        const pdfSel = document.getElementById('pdfScope');
        const topicSel = document.getElementById('quizTopicSelect');
        const topicInp = document.getElementById('topicFilter');
        if (!pdfSel || !topicSel) return;

        // Jika sebelumnya terisi otomatis (auto-random), kosongkan saat user mengganti Pilih Materi
        if (topicInp && topicInp.dataset.autoFilled === '1') {
            topicInp.value = '';
            topicInp.dataset.autoFilled = '0';
        }

        const docId = (pdfSel.value && pdfSel.value !== 'all') ? pdfSel.value : '';
        topicSel.innerHTML = '<option value="">Memuat daftar bab & tipe soal...</option>';
        try {
            const res = await fetch(`api/learn_topics.php?mode=skd&document_id=${encodeURIComponent(docId)}`);
            const json = await res.json();
            const topics = (json.success && json.data && Array.isArray(json.data.topics)) ? json.data.topics : [];
            if (!docId && topics.length > 0) {
                state.allSkdTopics = topics;
            }
            topicSel.innerHTML = '<option value="">jangan males baca love</option>' +
                topics.map(t => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`).join('');
        } catch (_) {
            topicSel.innerHTML = '<option value="">jangan males baca love</option>';
        }
    }

    // Hook #pdfScope & #quizTopicSelect
    document.addEventListener('DOMContentLoaded', () => {
        ensureAllSkdTopicsLoaded();
        const pdfSel = document.getElementById('pdfScope');
        const topicSel = document.getElementById('quizTopicSelect');
        const topicInp = document.getElementById('topicFilter');
        if (pdfSel) pdfSel.addEventListener('change', loadQuizTopics);
        if (topicSel && topicInp) {
            topicSel.addEventListener('change', (e) => {
                topicInp.value = e.target.value;
                topicInp.dataset.autoFilled = '0';
            });
        }
        if (topicInp) {
            topicInp.addEventListener('input', () => {
                topicInp.dataset.autoFilled = '0';
            });
        }
    });

    return { init, start };
})();

document.addEventListener('DOMContentLoaded', () => {
    LearnMode.init();
});


// ============================================================
// PWA (Service Worker, Install Prompt, Shortcut Tabs & HP Modal)
// ============================================================
(() => {
    let deferredPwaPrompt = null;

    // 1. Register Service Worker (aktif di localhost & HTTPS)
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('sw.js').catch(() => {});
        });
    }

    // 2. Tangkap event install PWA native (Android / Desktop Chrome & Edge)
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPwaPrompt = e;
        const topBtn = document.getElementById('pwaInstallBtn');
        const modBtn = document.getElementById('modalPwaInstallBtn');
        if (topBtn) topBtn.classList.remove('hidden');
        if (modBtn) modBtn.classList.remove('hidden');
    });

    window.addEventListener('appinstalled', () => {
        deferredPwaPrompt = null;
        const topBtn = document.getElementById('pwaInstallBtn');
        const modBtn = document.getElementById('modalPwaInstallBtn');
        if (topBtn) topBtn.classList.add('hidden');
        if (modBtn) modBtn.classList.add('hidden');
    });

    async function triggerPwaInstall() {
        if (!deferredPwaPrompt) return;
        sfx.click();
        deferredPwaPrompt.prompt();
        try {
            await deferredPwaPrompt.userChoice;
        } catch (_) {}
        deferredPwaPrompt = null;
        const topBtn = document.getElementById('pwaInstallBtn');
        const modBtn = document.getElementById('modalPwaInstallBtn');
        if (topBtn) topBtn.classList.add('hidden');
        if (modBtn) modBtn.classList.add('hidden');
    }

    document.addEventListener('DOMContentLoaded', () => {
        // Handle PWA home-screen shortcut (?tab=quiz|bot|learn)
        const params = new URLSearchParams(window.location.search);
        const initialTab = params.get('tab');
        if (initialTab && ['quiz', 'bot', 'learn'].includes(initialTab)) {
            const targetBtn = document.querySelector(`.mode-btn[data-tab="${initialTab}"]`);
            if (targetBtn) targetBtn.click();
        }

        const topInstallBtn = document.getElementById('pwaInstallBtn');
        const modInstallBtn = document.getElementById('modalPwaInstallBtn');
        if (topInstallBtn) topInstallBtn.addEventListener('click', triggerPwaInstall);
        if (modInstallBtn) modInstallBtn.addEventListener('click', triggerPwaInstall);

        // Modal Buka di HP / PWA
        const modal = document.getElementById('mobileAccessModal');
        const openBtn = document.getElementById('mobileAccessBtn');
        const closeBtn = document.getElementById('closeMobileModalBtn');
        const copyBtn = document.getElementById('copyLanUrlBtn');
        const urlInput = document.getElementById('mobileLanUrlInput');

        function closeModal() {
            if (modal) modal.classList.add('hidden');
        }

        if (openBtn && modal) {
            openBtn.addEventListener('click', () => {
                sfx.click();
                modal.classList.remove('hidden');
            });
        }
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (modal) {
            modal.addEventListener('click', (e) => {
                if (e.target === modal) closeModal();
            });
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });

        if (copyBtn && urlInput) {
            copyBtn.addEventListener('click', async () => {
                sfx.click();
                try {
                    await navigator.clipboard.writeText(urlInput.value);
                } catch (_) {
                    urlInput.select();
                    document.execCommand('copy');
                }
                const orig = copyBtn.textContent;
                copyBtn.textContent = '✅ Tersalin';
                setTimeout(() => { copyBtn.textContent = orig; }, 1800);
            });
        }
    });
})();
