<?php

declare(strict_types=1);

$isAuthenticated = ($isAuthenticated ?? false) === true;
$workspaceUrl = isset($workspaceUrl) && is_string($workspaceUrl) && $workspaceUrl !== ''
    ? $workspaceUrl
    : '/dashboard';
$esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="id" data-theme="dark" data-lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#09090B">
    <meta name="description" content="LifeDesk adalah ruang kerja produktivitas pribadi untuk mahasiswa: kelola tugas, kalender jadwal, catatan, keuangan IDR, dokumentasi, dan Learning Hub dalam satu akun.">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 18 18' fill='none'%3E%3Crect width='18' height='18' rx='4' fill='%2309090B'/%3E%3Crect x='1.5' y='1.5' width='15' height='15' rx='3.5' stroke='%23FAFAFA' stroke-width='1.5'/%3E%3Cpath d='M6 5.75V12.25H11.75' stroke='%23FAFAFA' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
    <title>LifeDesk | Ruang Kerja Produktivitas Pribadi Mahasiswa</title>
    <script>
        (() => {
            const root = document.documentElement;
            try {
                const savedTheme = window.localStorage.getItem('lifedesk-theme');
                const theme = savedTheme === 'light' || savedTheme === 'dark'
                    ? savedTheme
                    : (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
                root.dataset.theme = theme;
                root.style.colorScheme = theme;

                const savedLang = window.localStorage.getItem('lifedesk-landing-lang');
                if (savedLang === 'en' || savedLang === 'id') {
                    root.lang = savedLang;
                    root.dataset.lang = savedLang;
                }
            } catch {
                root.dataset.theme = 'dark';
                root.style.colorScheme = 'dark';
                root.lang = 'id';
                root.dataset.lang = 'id';
            }
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap-reboot.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/landing.css">
</head>
<body class="ld-land-body">
<a class="ld-land-skip" href="#main-content" data-i18n="skipLink">Lewati ke konten utama</a>

<header class="ld-land-header">
    <div class="ld-land-container ld-land-header-inner">
        <a class="ld-land-brand" href="#home" aria-label="LifeDesk Beranda" data-i18n-attr="aria-label:nav.brandAria">
            <svg class="ld-land-brand-mark" width="20" height="20" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                <rect x="1.5" y="1.5" width="15" height="15" rx="4" stroke="currentColor" stroke-width="1.5"/>
                <path d="M6 5.75V12.25H11.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>LifeDesk</span>
        </a>

        <nav class="ld-land-nav" aria-label="Navigasi utama" data-i18n-attr="aria-label:nav.primaryAria">
            <a class="ld-land-nav-link" href="#home" data-i18n="nav.home">Beranda</a>
            <a class="ld-land-nav-link" href="#features" data-i18n="nav.features">Fitur</a>
            <a class="ld-land-nav-link" href="#about" data-i18n="nav.about">Tentang</a>
        </nav>

        <div class="ld-land-header-controls">
            <div class="ld-land-lang" role="group" aria-label="Pilih bahasa" data-i18n-attr="aria-label:nav.langGroupAria">
                <button type="button" class="ld-land-lang-btn" data-lang-switch="id" aria-pressed="true">ID</button>
                <button type="button" class="ld-land-lang-btn" data-lang-switch="en" aria-pressed="false">EN</button>
            </div>

            <button
                type="button"
                class="ld-land-icon-btn"
                data-theme-toggle
                aria-label="Ubah ke tema terang"
                aria-pressed="true"
            >
                <i class="bi bi-moon-stars" aria-hidden="true"></i>
            </button>

            <div class="ld-land-header-auth">
                <?php if ($isAuthenticated): ?>
                    <a class="ld-land-btn ld-land-btn-primary" href="<?= $esc($workspaceUrl) ?>" data-i18n="nav.openWorkspace">Buka Workspace</a>
                <?php else: ?>
                    <a class="ld-land-btn ld-land-btn-ghost" href="/login" data-i18n="nav.login">Masuk</a>
                    <a class="ld-land-btn ld-land-btn-primary" href="/register" data-i18n="nav.register">Daftar</a>
                <?php endif; ?>
            </div>

            <button
                type="button"
                class="ld-land-menu-btn"
                data-land-nav-toggle
                aria-expanded="false"
                aria-controls="landing-mobile-drawer"
                aria-label="Buka menu navigasi"
                data-i18n-attr="aria-label:nav.menuOpenAria"
            >
                <i class="bi bi-list" aria-hidden="true"></i>
                <span data-i18n="nav.menu">Menu</span>
            </button>
        </div>
    </div>

    <div class="ld-land-mobile-drawer" id="landing-mobile-drawer" data-land-drawer hidden>
        <nav class="ld-land-mobile-nav" aria-label="Navigasi seluler" data-i18n-attr="aria-label:nav.mobileAria">
            <a class="ld-land-mobile-link" href="#home" data-i18n="nav.home" data-land-drawer-link>Beranda</a>
            <a class="ld-land-mobile-link" href="#features" data-i18n="nav.features" data-land-drawer-link>Fitur</a>
            <a class="ld-land-mobile-link" href="#about" data-i18n="nav.about" data-land-drawer-link>Tentang</a>
            <a class="ld-land-mobile-link" href="#preview" data-i18n="nav.preview" data-land-drawer-link>Pratinjau</a>
            <a class="ld-land-mobile-link" href="#faq" data-i18n="nav.faq" data-land-drawer-link>FAQ</a>
        </nav>
        <div class="ld-land-mobile-actions">
            <?php if ($isAuthenticated): ?>
                <a class="ld-land-btn ld-land-btn-primary ld-land-btn-block" href="<?= $esc($workspaceUrl) ?>" data-i18n="nav.openWorkspace">Buka Workspace</a>
            <?php else: ?>
                <a class="ld-land-btn ld-land-btn-secondary ld-land-btn-block" href="/login" data-i18n="nav.login">Masuk</a>
                <a class="ld-land-btn ld-land-btn-primary ld-land-btn-block" href="/register" data-i18n="nav.register">Daftar</a>
            <?php endif; ?>
        </div>
    </div>

    <span class="ld-land-sr-only" data-lang-status role="status" aria-live="polite"></span>
    <span class="ld-land-sr-only" data-theme-status role="status" aria-live="polite"></span>
</header>

<main id="main-content" tabindex="-1">
    <section id="home" class="ld-land-section ld-land-hero" aria-labelledby="hero-title">
        <div class="ld-land-container ld-land-hero-grid">
            <div class="ld-land-hero-copy">
                <h1 id="hero-title" data-i18n="hero.title">Kelola tugas kuliah, jadwal, catatan, dan keuangan pribadi dalam satu ruang kerja.</h1>
                <p class="ld-land-lead" data-i18n="hero.lead">LifeDesk membantu mahasiswa dan pembelajar mandiri menyusun daftar tugas, kalender jadwal, catatan studi, transaksi IDR, dan referensi belajar dalam satu akun pribadi.</p>

                <div class="ld-land-hero-actions">
                    <?php if ($isAuthenticated): ?>
                        <a class="ld-land-btn ld-land-btn-primary ld-land-btn-lg" href="<?= $esc($workspaceUrl) ?>" data-i18n="hero.ctaWorkspace">Buka Workspace</a>
                        <a class="ld-land-btn ld-land-btn-secondary ld-land-btn-lg" href="#preview" data-i18n="hero.ctaPreview">Lihat preview aplikasi</a>
                    <?php else: ?>
                        <a class="ld-land-btn ld-land-btn-primary ld-land-btn-lg" href="/register" data-i18n="hero.ctaRegister">Buat Akun</a>
                        <a class="ld-land-btn ld-land-btn-secondary ld-land-btn-lg" href="/login" data-i18n="hero.ctaLogin">Masuk</a>
                        <a class="ld-land-text-action" href="#preview" data-i18n="hero.ctaPreview">Lihat preview aplikasi</a>
                    <?php endif; ?>
                </div>

                <p class="ld-land-approval-note" role="note">
                    <i class="bi bi-shield-check" aria-hidden="true"></i>
                    <span data-i18n="hero.approvalNote">Akses akun: setiap pendaftaran baru memerlukan peninjauan dan persetujuan administrator sebelum dapat digunakan untuk masuk.</span>
                </p>
            </div>

            <aside class="ld-land-snapshot" aria-label="Contoh tampilan ruang kerja" data-i18n-attr="aria-label:hero.snapshotAria">
                <div class="ld-land-snapshot-head">
                    <span class="ld-land-snapshot-kicker" data-i18n="hero.snapshotLabel">Contoh tampilan ruang kerja</span>
                    <span class="ld-land-mono-tag" data-i18n="hero.snapshotDate">Rabu, 2 Desember 2026</span>
                </div>
                <div class="ld-land-snapshot-sub">
                    <span data-i18n="hero.snapshotTimezoneLabel">Zona waktu tersimpan</span>
                    <code class="ld-land-mono">Asia/Jakarta</code>
                </div>
                <ul class="ld-land-snapshot-list">
                    <li class="ld-land-snapshot-item">
                        <div>
                            <strong data-i18n="hero.sampleTask1">Kumpulkan Lab Sistem Terdistribusi</strong>
                            <span data-i18n="hero.sampleTask1Meta">Tenggat: 2 Desember 2026</span>
                        </div>
                        <div class="ld-land-pills">
                            <span class="ld-land-pill ld-land-pill-amber">High</span>
                            <span class="ld-land-pill ld-land-pill-neutral">Todo</span>
                        </div>
                    </li>
                    <li class="ld-land-snapshot-item">
                        <div>
                            <strong data-i18n="hero.sampleTask2">Ulas Catatan Kalkulus</strong>
                            <span data-i18n="hero.sampleTask2Meta">Kategori: Persiapan Ujian</span>
                        </div>
                        <div class="ld-land-pills">
                            <span class="ld-land-pill ld-land-pill-cyan">In progress</span>
                        </div>
                    </li>
                    <li class="ld-land-snapshot-item">
                        <div>
                            <strong data-i18n="hero.sampleEvent">Kuliah Basis Data</strong>
                            <span class="ld-land-mono">13:00 - 15:00</span>
                        </div>
                        <span class="ld-land-pill ld-land-pill-neutral">Agenda</span>
                    </li>
                </ul>
                <div class="ld-land-snapshot-foot">
                    <span data-i18n="hero.sampleFinanceLabel">Arus bersih bulanan (contoh)</span>
                    <strong class="ld-land-mono ld-land-text-ok">+Rp 450.000</strong>
                </div>
            </aside>
        </div>
    </section>

    <section id="about" class="ld-land-section ld-land-band-bordered" aria-labelledby="about-title">
        <div class="ld-land-container ld-land-about-grid">
            <div class="ld-land-about-lead">
                <h2 id="about-title" data-i18n="about.title">Satu ruang kerja pribadi untuk kebutuhan belajar harian.</h2>
            </div>
            <div class="ld-land-about-body">
                <p data-i18n="about.paragraph">Tugas kuliah, jadwal kelas, catatan materi, daftar bacaan, dan catatan pengeluaran sering tersebar di aplikasi yang terpisah. LifeDesk menyatukan modul-modul tersebut dalam antarmuka ringan yang terhubung ke satu akun pengguna.</p>
                <dl class="ld-land-principles">
                    <div class="ld-land-principle-item">
                        <dt data-i18n="about.p1Title">Cakupan akun pribadi</dt>
                        <dd data-i18n="about.p1Desc">Setiap tugas, jadwal kalender, catatan, dokumen, dan transaksi keuangan disimpan berdasarkan ID akun pengguna Anda. Belum tersedia fitur kolaborasi tim atau berbagi ruang kerja.</dd>
                    </div>
                    <div class="ld-land-principle-item">
                        <dt data-i18n="about.p2Title">Preferensi fleksibel</dt>
                        <dd data-i18n="about.p2Desc">Atur zona waktu IANA, format tanggal, format waktu 12 jam atau 24 jam, tema terang atau gelap, serta halaman awal saat masuk.</dd>
                    </div>
                    <div class="ld-land-principle-item">
                        <dt data-i18n="about.p3Title">Pendaftaran terkendali</dt>
                        <dd data-i18n="about.p3Desc">Registrasi publik masuk ke antrean pending hingga diaktifkan oleh administrator.</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    <section id="features" class="ld-land-section" aria-labelledby="features-title">
        <div class="ld-land-container">
            <header class="ld-land-section-head">
                <h2 id="features-title" data-i18n="features.title">Modul yang tersedia di dalam LifeDesk.</h2>
                <p data-i18n="features.subtitle">Setiap fitur di bawah ini mencerminkan modul yang aktif di aplikasi.</p>
            </header>

            <div class="ld-land-tier-a">
                <article class="ld-land-feature-major">
                    <div class="ld-land-feature-top">
                        <span class="ld-land-icon-frame"><i class="bi bi-check2-square" aria-hidden="true"></i></span>
                        <code class="ld-land-route-tag">/tasks</code>
                    </div>
                    <h3 data-i18n="features.tasksTitle">Manajemen Tugas</h3>
                    <p data-i18n="features.tasksDesc">Buat dan kelola tugas berdasarkan status (To do, In progress, Completed), prioritas (Low, Medium, High, Urgent), kategori, dan tenggat tanggal, lengkap dengan pencarian, filter, pengurutan, dan ringkasan progres di Dashboard.</p>
                    <ul class="ld-land-inline-specs">
                        <li data-i18n="features.tasksMeta1">Ringkasan progres Dashboard</li>
                        <li data-i18n="features.tasksMeta2">Pencarian, filter, dan urut tenggat</li>
                    </ul>
                </article>

                <article class="ld-land-feature-major">
                    <div class="ld-land-feature-top">
                        <span class="ld-land-icon-frame"><i class="bi bi-calendar3" aria-hidden="true"></i></span>
                        <code class="ld-land-route-tag">/calendar</code>
                    </div>
                    <h3 data-i18n="features.calendarTitle">Kalender &amp; Jadwal</h3>
                    <p data-i18n="features.calendarDesc">Tampilkan agenda dalam mode Month, Week, Day, atau Agenda. Buat, ubah, dan hapus jadwal harian atau sepanjang hari sesuai zona waktu tersimpan.</p>
                    <ul class="ld-land-inline-specs">
                        <li data-i18n="features.calendarMeta1">Mode Month, Week, Day, Agenda</li>
                        <li data-i18n="features.calendarMeta2">Tersinkron ke zona waktu preferensi</li>
                    </ul>
                </article>
            </div>

            <div class="ld-land-tier-b">
                <article class="ld-land-feature-row">
                    <span class="ld-land-icon-frame"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
                    <div>
                        <div class="ld-land-row-head">
                            <h3 data-i18n="features.notesTitle">Catatan</h3>
                            <code class="ld-land-route-tag">/notes</code>
                        </div>
                        <p data-i18n="features.notesDesc">Tulis, cari, kelompokkan per kategori, dan sematkan (pin) catatan pribadi.</p>
                    </div>
                </article>

                <article class="ld-land-feature-row">
                    <span class="ld-land-icon-frame"><i class="bi bi-wallet2" aria-hidden="true"></i></span>
                    <div>
                        <div class="ld-land-row-head">
                            <h3 data-i18n="features.financeTitle">Catatan Keuangan</h3>
                            <code class="ld-land-route-tag">/finance</code>
                        </div>
                        <p data-i18n="features.financeDesc">Catat pemasukan dan pengeluaran dalam mata uang IDR, lihat arus bersih serta ringkasan kategori bulanan, dan pulihkan transaksi terhapus dari Trash.</p>
                    </div>
                </article>

                <article class="ld-land-feature-row">
                    <span class="ld-land-icon-frame"><i class="bi bi-folder2" aria-hidden="true"></i></span>
                    <div>
                        <div class="ld-land-row-head">
                            <h3 data-i18n="features.docsTitle">Dokumentasi</h3>
                            <code class="ld-land-route-tag">/documentation</code>
                        </div>
                        <p data-i18n="features.docsDesc">Simpan panduan belajar atau catatan referensi pribadi dengan filter kategori dan fitur pin.</p>
                    </div>
                </article>

                <article class="ld-land-feature-row">
                    <span class="ld-land-icon-frame"><i class="bi bi-play-btn" aria-hidden="true"></i></span>
                    <div>
                        <div class="ld-land-row-head">
                            <h3 data-i18n="features.learningTitle">Learning Hub</h3>
                            <code class="ld-land-route-tag">/learning</code>
                        </div>
                        <p data-i18n="features.learningDesc">Akses artikel, video YouTube tersemat, dan tautan sumber belajar yang dikurasi serta dipublikasikan oleh administrator per kategori.</p>
                    </div>
                </article>
            </div>

            <div class="ld-land-settings-strip">
                <i class="bi bi-sliders" aria-hidden="true"></i>
                <p data-i18n="features.settingsStrip">Pengaturan Akun (/settings): ubah nama tampilan, preferensi tema, zona waktu, format tanggal/waktu, dan halaman awal (Dashboard atau Tasks).</p>
            </div>
        </div>
    </section>

    <section id="preview" class="ld-land-section ld-land-band-surface" aria-labelledby="preview-title">
        <div class="ld-land-container">
            <header class="ld-land-section-head">
                <h2 id="preview-title" data-i18n="preview.title">Pratinjau ruang kerja interaktif.</h2>
                <p data-i18n="preview.subtitle">Klik tab modul untuk memeriksa tata letak nyata antarmuka LifeDesk menggunakan data contoh mahasiswa.</p>
            </header>

            <div class="ld-land-preview-frame">
                <div class="ld-land-preview-bar">
                    <div class="ld-land-preview-tabs" role="tablist" aria-label="Pratinjau modul aplikasi" data-i18n-attr="aria-label:preview.tablistAria">
                        <button type="button" class="ld-land-tab" role="tab" id="tab-dashboard" aria-selected="true" aria-controls="panel-dashboard" tabindex="0" data-preview-tab="dashboard">Dashboard</button>
                        <button type="button" class="ld-land-tab" role="tab" id="tab-tasks" aria-selected="false" aria-controls="panel-tasks" tabindex="-1" data-preview-tab="tasks">Tasks</button>
                        <button type="button" class="ld-land-tab" role="tab" id="tab-calendar" aria-selected="false" aria-controls="panel-calendar" tabindex="-1" data-preview-tab="calendar">Calendar</button>
                        <button type="button" class="ld-land-tab" role="tab" id="tab-finance" aria-selected="false" aria-controls="panel-finance" tabindex="-1" data-preview-tab="finance">Finance</button>
                    </div>
                    <span class="ld-land-preview-caption" data-i18n="preview.sampleBadge">Contoh ilustratif (bukan data akun asli)</span>
                </div>

                <div id="panel-dashboard" class="ld-land-preview-panel" role="tabpanel" aria-labelledby="tab-dashboard" data-preview-panel="dashboard">
                    <div class="ld-land-pv-metrics">
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.dashTotal">Total tugas</span>
                            <strong class="ld-land-mono">7</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span>To do</span>
                            <strong class="ld-land-mono">3</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span>In progress</span>
                            <strong class="ld-land-mono ld-land-text-info">2</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.dashCompleted">Selesai</span>
                            <strong class="ld-land-mono ld-land-text-ok">2</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.dashOverdue">Terlewat</span>
                            <strong class="ld-land-mono">0</strong>
                        </div>
                    </div>
                    <div class="ld-land-pv-split">
                        <div class="ld-land-pv-box">
                            <h3 data-i18n="preview.dashProgressTitle">Tingkat penyelesaian</h3>
                            <p class="ld-land-pv-rate ld-land-mono">28.6%</p>
                            <div class="ld-land-pv-bar" aria-hidden="true"><span class="ld-land-pv-bar-fill"></span></div>
                            <p class="ld-land-pv-note" data-i18n="preview.dashProgressMeta">2 dari 7 tugas contoh selesai</p>
                        </div>
                        <div class="ld-land-pv-box">
                            <h3 data-i18n="preview.dashDeadlinesTitle">Tenggat mendatang</h3>
                            <ul class="ld-land-pv-rows">
                                <li>
                                    <span data-i18n="preview.dashRow1">Finalisasi Dokumentasi Proyek</span>
                                    <span class="ld-land-mono">02/12/2026</span>
                                </li>
                                <li>
                                    <span data-i18n="preview.dashRow2">Kumpulkan Ringkasan Seminar</span>
                                    <span class="ld-land-mono">05/12/2026</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div id="panel-tasks" class="ld-land-preview-panel" role="tabpanel" aria-labelledby="tab-tasks" data-preview-panel="tasks" hidden>
                    <div class="ld-land-pv-filterbar" aria-hidden="true">
                        <span class="ld-land-pv-chip" data-i18n="preview.tasksFilterSearch">Cari tugas</span>
                        <span class="ld-land-pv-chip" data-i18n="preview.tasksFilterStatus">Status: Semua</span>
                        <span class="ld-land-pv-chip" data-i18n="preview.tasksFilterPriority">Prioritas: Semua</span>
                    </div>
                    <ul class="ld-land-pv-rows ld-land-pv-rows-boxed">
                        <li>
                            <div>
                                <strong data-i18n="preview.tasksRow1Title">Tugas Basis Data Relasional</strong>
                                <span data-i18n="preview.tasksRow1Meta">Kategori: Akademik · Tenggat 02/12/2026</span>
                            </div>
                            <div class="ld-land-pills">
                                <span class="ld-land-pill ld-land-pill-amber">High</span>
                                <span class="ld-land-pill ld-land-pill-neutral">To do</span>
                            </div>
                        </li>
                        <li>
                            <div>
                                <strong data-i18n="preview.tasksRow2Title">Persiapan Presentasi Jaringan Komputer</strong>
                                <span data-i18n="preview.tasksRow2Meta">Kategori: Presentasi · Tenggat 04/12/2026</span>
                            </div>
                            <div class="ld-land-pills">
                                <span class="ld-land-pill ld-land-pill-cyan">In progress</span>
                            </div>
                        </li>
                        <li>
                            <div>
                                <strong data-i18n="preview.tasksRow3Title">Revisi Catatan Praktikum Sistem Operasi</strong>
                                <span data-i18n="preview.tasksRow3Meta">Kategori: Praktikum · Selesai</span>
                            </div>
                            <div class="ld-land-pills">
                                <span class="ld-land-pill ld-land-pill-emerald">Completed</span>
                            </div>
                        </li>
                    </ul>
                </div>

                <div id="panel-calendar" class="ld-land-preview-panel" role="tabpanel" aria-labelledby="tab-calendar" data-preview-panel="calendar" hidden>
                    <div class="ld-land-pv-cal-head">
                        <strong data-i18n="preview.calRange">30 November - 6 Desember 2026</strong>
                        <span class="ld-land-pill ld-land-pill-neutral">Agenda (Asia/Jakarta)</span>
                    </div>
                    <ul class="ld-land-pv-rows ld-land-pv-rows-boxed">
                        <li>
                            <div>
                                <strong data-i18n="preview.calDay1">Rabu, 2 Desember 2026</strong>
                                <span data-i18n="preview.calEvent1">Kuliah Basis Data · Ruang Lab 2</span>
                            </div>
                            <span class="ld-land-mono">13:00 - 15:00</span>
                        </li>
                        <li>
                            <div>
                                <strong data-i18n="preview.calDay2">Jumat, 4 Desember 2026</strong>
                                <span data-i18n="preview.calEvent2">Batas Kumpul Laporan Praktikum</span>
                            </div>
                            <span class="ld-land-mono" data-i18n="preview.calAllDay">Sepanjang hari</span>
                        </li>
                    </ul>
                </div>

                <div id="panel-finance" class="ld-land-preview-panel" role="tabpanel" aria-labelledby="tab-finance" data-preview-panel="finance" hidden>
                    <div class="ld-land-pv-metrics ld-land-pv-metrics-3">
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.finIncome">Pemasukan</span>
                            <strong class="ld-land-mono ld-land-text-ok">Rp 1.500.000</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.finExpense">Pengeluaran</span>
                            <strong class="ld-land-mono">Rp 1.050.000</strong>
                        </div>
                        <div class="ld-land-pv-metric">
                            <span data-i18n="preview.finNet">Arus Bersih</span>
                            <strong class="ld-land-mono ld-land-text-ok">+Rp 450.000</strong>
                        </div>
                    </div>
                    <ul class="ld-land-pv-rows ld-land-pv-rows-boxed">
                        <li>
                            <div>
                                <strong data-i18n="preview.finRow1Title">Uang Saku Bulanan</strong>
                                <span data-i18n="preview.finRow1Meta">Pemasukan · 01/12/2026</span>
                            </div>
                            <strong class="ld-land-mono ld-land-text-ok">+Rp 1.500.000</strong>
                        </li>
                        <li>
                            <div>
                                <strong data-i18n="preview.finRow2Title">Buku Referensi Algoritma</strong>
                                <span data-i18n="preview.finRow2Meta">Pengeluaran · Pendidikan · 02/12/2026</span>
                            </div>
                            <strong class="ld-land-mono">-Rp 220.000</strong>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <section id="students" class="ld-land-section" aria-labelledby="students-title">
        <div class="ld-land-container ld-land-benefits-grid">
            <div class="ld-land-benefits-intro">
                <h2 id="students-title" data-i18n="students.title">Bagaimana modul LifeDesk mendukung rutinitas kuliah.</h2>
                <p data-i18n="students.subtitle">Setiap modul berfokus pada tugas harian mahasiswa dalam satu alur kerja pribadi yang konsisten.</p>
                <a class="ld-land-text-action" href="#features" data-i18n="students.link">Tinjau seluruh modul</a>
            </div>
            <ol class="ld-land-workflow-list">
                <li class="ld-land-workflow-item">
                    <span class="ld-land-step-num ld-land-mono">01</span>
                    <div>
                        <h3 data-i18n="students.b1Title">Pantau tenggat tanpa terlewat</h3>
                        <p data-i18n="students.b1Desc">Gabungkan prioritas tugas, indikator overdue di Dashboard, dan tampilan Agenda kalender untuk memantau jadwal mingguan dan ujian.</p>
                    </div>
                </li>
                <li class="ld-land-workflow-item">
                    <span class="ld-land-step-num ld-land-mono">02</span>
                    <div>
                        <h3 data-i18n="students.b2Title">Satukan materi dan referensi belajar</h3>
                        <p data-i18n="students.b2Desc">Simpan catatan kelas di Notes, susun ringkasan topik pribadi di Documentation, dan buka materi terpublikasi di Learning Hub.</p>
                    </div>
                </li>
                <li class="ld-land-workflow-item">
                    <span class="ld-land-step-num ld-land-mono">03</span>
                    <div>
                        <h3 data-i18n="students.b3Title">Kontrol anggaran bulanan dalam IDR</h3>
                        <p data-i18n="students.b3Desc">Catat pemasukan dan pengeluaran harian mahasiswa dalam rupiah dengan ringkasan bulanan dan pemulihan Trash jika terjadi salah hapus.</p>
                    </div>
                </li>
            </ol>
        </div>
    </section>

    <section id="faq" class="ld-land-section ld-land-band-bordered" aria-labelledby="faq-title">
        <div class="ld-land-container ld-land-faq-wrap">
            <h2 id="faq-title" data-i18n="faq.title">Pertanyaan yang sering diajukan.</h2>
            <div class="ld-land-faq-list">
                <details class="ld-land-faq-item">
                    <summary data-i18n="faq.q1">Bagaimana alur pendaftaran akun dan persetujuan administrator?</summary>
                    <p data-i18n="faq.a1">Anda dapat mendaftar melalui halaman Daftar dengan mengisi nama, email, dan kata sandi minimal 12 karakter. Setelah dikirim, akun berstatus pending dan baru dapat dipakai masuk setelah administrator menyetujui pendaftaran Anda.</p>
                </details>
                <details class="ld-land-faq-item">
                    <summary data-i18n="faq.q2">Apakah tema tampilan dapat diatur ke mode terang dan gelap?</summary>
                    <p data-i18n="faq.a2">Ya. Tombol pengubah tema tersedia pada navbar landing page, dan setelah masuk Anda dapat menyimpan preferensi Light, Dark, atau System di halaman Settings.</p>
                </details>
                <details class="ld-land-faq-item">
                    <summary data-i18n="faq.q3">Siapa yang dapat mengelola data dan materi di LifeDesk?</summary>
                    <p data-i18n="faq.a3">Data tugas, jadwal kalender, catatan, dokumentasi, dan transaksi keuangan dibuat dan dikelola pada akun pengguna masing-masing tanpa fitur berbagi tim. Administrator mengelola akun pengguna pada menu User Management serta mengelola kategori dan materi di Learning Hub.</p>
                </details>
                <details class="ld-land-faq-item">
                    <summary data-i18n="faq.q4">Apakah halaman awal setelah masuk bisa diarahkan langsung ke daftar tugas?</summary>
                    <p data-i18n="faq.a4">Ya. Melalui menu Settings, Anda dapat memilih halaman awal workspace antara Dashboard atau Tasks.</p>
                </details>
                <details class="ld-land-faq-item">
                    <summary data-i18n="faq.q5">Bagaimana dukungan tampilan di perangkat seluler?</summary>
                    <p data-i18n="faq.a5">Antarmuka aplikasi dan landing page dirancang untuk beradaptasi dari layar ponsel 320px hingga desktop, dan perilaku responsif landing page ini dijadwalkan untuk diverifikasi pada tujuh ukuran layar.</p>
                </details>
            </div>
        </div>
    </section>

    <section class="ld-land-section ld-land-cta-section" aria-labelledby="final-cta-title">
        <div class="ld-land-container">
            <div class="ld-land-cta-box">
                <div>
                    <h2 id="final-cta-title" data-i18n="cta.title">Siap merapikan aktivitas kuliah dalam satu tempat?</h2>
                    <p data-i18n="cta.body">Ajukan pembuatan akun untuk ditinjau administrator, atau masuk jika akun Anda sudah aktif.</p>
                    <p class="ld-land-cta-note" data-i18n="cta.note">Membutuhkan persetujuan administrator sebelum aktivasi akun.</p>
                </div>
                <div class="ld-land-cta-actions">
                    <?php if ($isAuthenticated): ?>
                        <a class="ld-land-btn ld-land-btn-primary ld-land-btn-lg" href="<?= $esc($workspaceUrl) ?>" data-i18n="cta.openWorkspace">Buka Workspace</a>
                    <?php else: ?>
                        <a class="ld-land-btn ld-land-btn-primary ld-land-btn-lg" href="/register" data-i18n="cta.register">Daftar Akun</a>
                        <a class="ld-land-btn ld-land-btn-secondary ld-land-btn-lg" href="/login" data-i18n="cta.login">Masuk ke Workspace</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="ld-land-footer">
    <div class="ld-land-container ld-land-footer-inner">
        <div class="ld-land-footer-brand">
            <a class="ld-land-brand" href="#home">
                <svg class="ld-land-brand-mark" width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                    <rect x="1.5" y="1.5" width="15" height="15" rx="4" stroke="currentColor" stroke-width="1.5"/>
                    <path d="M6 5.75V12.25H11.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>LifeDesk</span>
            </a>
            <p data-i18n="footer.descriptor">LifeDesk, ruang kerja produktivitas pribadi untuk tugas, jadwal, catatan, keuangan IDR, dan materi belajar.</p>
        </div>

        <div class="ld-land-footer-right">
            <nav class="ld-land-footer-nav" aria-label="Navigasi kaki halaman" data-i18n-attr="aria-label:footer.navAria">
                <a href="#home" data-i18n="footer.home">Beranda</a>
                <a href="#features" data-i18n="footer.features">Fitur</a>
                <a href="#preview" data-i18n="footer.preview">Pratinjau</a>
                <a href="#faq" data-i18n="footer.faq">FAQ</a>
                <a href="/login" data-i18n="footer.login">Masuk</a>
                <a href="/register" data-i18n="footer.register">Daftar</a>
            </nav>
            <p class="ld-land-footer-meta">LifeDesk Workspace</p>
        </div>
    </div>
</footer>

<script src="/assets/js/landing.js" defer></script>
</body>
</html>
