(() => {
    const root = document.documentElement;
    const LANG_STORAGE_KEY = 'lifedesk-landing-lang';
    const THEME_STORAGE_KEY = 'lifedesk-theme';

    const TRANSLATIONS = {
        id: {
            metaTitle: 'LifeDesk | Ruang Kerja Produktivitas Pribadi Mahasiswa',
            metaDescription: 'LifeDesk adalah ruang kerja produktivitas pribadi untuk mahasiswa: kelola tugas, kalender jadwal, catatan, keuangan IDR, dokumentasi, dan Learning Hub dalam satu akun.',
            skipLink: 'Lewati ke konten utama',
            'nav.brandAria': 'LifeDesk Beranda',
            'nav.primaryAria': 'Navigasi utama',
            'nav.mobileAria': 'Navigasi seluler',
            'nav.langGroupAria': 'Pilih bahasa',
            'nav.menuOpenAria': 'Buka menu navigasi',
            'nav.menuCloseAria': 'Tutup menu navigasi',
            'nav.home': 'Beranda',
            'nav.features': 'Fitur',
            'nav.about': 'Tentang',
            'nav.preview': 'Pratinjau',
            'nav.faq': 'FAQ',
            'nav.login': 'Masuk',
            'nav.register': 'Daftar',
            'nav.openWorkspace': 'Buka Workspace',
            'nav.menu': 'Menu',
            'hero.title': 'Kelola tugas kuliah, jadwal, catatan, dan keuangan pribadi dalam satu ruang kerja.',
            'hero.lead': 'LifeDesk membantu mahasiswa dan pembelajar mandiri menyusun daftar tugas, kalender jadwal, catatan studi, transaksi IDR, dan referensi belajar dalam satu akun pribadi.',
            'hero.ctaWorkspace': 'Buka Workspace',
            'hero.ctaRegister': 'Buat Akun',
            'hero.ctaLogin': 'Masuk',
            'hero.ctaPreview': 'Lihat preview aplikasi',
            'hero.approvalNote': 'Akses akun: setiap pendaftaran baru memerlukan peninjauan dan persetujuan administrator sebelum dapat digunakan untuk masuk.',
            'hero.snapshotAria': 'Contoh tampilan ruang kerja',
            'hero.snapshotLabel': 'Contoh tampilan ruang kerja',
            'hero.snapshotDate': 'Rabu, 2 Desember 2026',
            'hero.snapshotTimezoneLabel': 'Zona waktu tersimpan',
            'hero.sampleTask1': 'Kumpulkan Lab Sistem Terdistribusi',
            'hero.sampleTask1Meta': 'Tenggat: 2 Desember 2026',
            'hero.sampleTask2': 'Ulas Catatan Kalkulus',
            'hero.sampleTask2Meta': 'Kategori: Persiapan Ujian',
            'hero.sampleEvent': 'Kuliah Basis Data',
            'hero.sampleFinanceLabel': 'Arus bersih bulanan (contoh)',
            'about.title': 'Satu ruang kerja pribadi untuk kebutuhan belajar harian.',
            'about.paragraph': 'Tugas kuliah, jadwal kelas, catatan materi, daftar bacaan, dan catatan pengeluaran sering tersebar di aplikasi yang terpisah. LifeDesk menyatukan modul-modul tersebut dalam antarmuka ringan yang terhubung ke satu akun pengguna.',
            'about.p1Title': 'Cakupan akun pribadi',
            'about.p1Desc': 'Setiap tugas, jadwal kalender, catatan, dokumen, dan transaksi keuangan disimpan berdasarkan ID akun pengguna Anda. Belum tersedia fitur kolaborasi tim atau berbagi ruang kerja.',
            'about.p2Title': 'Preferensi fleksibel',
            'about.p2Desc': 'Atur zona waktu IANA, format tanggal, format waktu 12 jam atau 24 jam, tema terang atau gelap, serta halaman awal saat masuk.',
            'about.p3Title': 'Pendaftaran terkendali',
            'about.p3Desc': 'Registrasi publik masuk ke antrean pending hingga diaktifkan oleh administrator.',
            'features.title': 'Modul yang tersedia di dalam LifeDesk.',
            'features.subtitle': 'Setiap fitur di bawah ini mencerminkan modul yang aktif di aplikasi.',
            'features.tasksTitle': 'Manajemen Tugas',
            'features.tasksDesc': 'Buat dan kelola tugas berdasarkan status (To do, In progress, Completed), prioritas (Low, Medium, High, Urgent), kategori, dan tenggat tanggal, lengkap dengan pencarian, filter, pengurutan, dan ringkasan progres di Dashboard.',
            'features.tasksMeta1': 'Ringkasan progres Dashboard',
            'features.tasksMeta2': 'Pencarian, filter, dan urut tenggat',
            'features.calendarTitle': 'Kalender & Jadwal',
            'features.calendarDesc': 'Tampilkan agenda dalam mode Month, Week, Day, atau Agenda. Buat, ubah, dan hapus jadwal harian atau sepanjang hari sesuai zona waktu tersimpan.',
            'features.calendarMeta1': 'Mode Month, Week, Day, Agenda',
            'features.calendarMeta2': 'Tersinkron ke zona waktu preferensi',
            'features.notesTitle': 'Catatan',
            'features.notesDesc': 'Tulis, cari, kelompokkan per kategori, dan sematkan (pin) catatan pribadi.',
            'features.financeTitle': 'Catatan Keuangan',
            'features.financeDesc': 'Catat pemasukan dan pengeluaran dalam mata uang IDR, lihat arus bersih serta ringkasan kategori bulanan, dan pulihkan transaksi terhapus dari Trash.',
            'features.docsTitle': 'Dokumentasi',
            'features.docsDesc': 'Simpan panduan belajar atau catatan referensi pribadi dengan filter kategori dan fitur pin.',
            'features.learningTitle': 'Learning Hub',
            'features.learningDesc': 'Akses artikel, video YouTube tersemat, dan tautan sumber belajar yang dikurasi serta dipublikasikan oleh administrator per kategori.',
            'features.settingsStrip': 'Pengaturan Akun (/settings): ubah nama tampilan, preferensi tema, zona waktu, format tanggal/waktu, dan halaman awal (Dashboard atau Tasks).',
            'preview.title': 'Pratinjau ruang kerja interaktif.',
            'preview.subtitle': 'Klik tab modul untuk memeriksa tata letak nyata antarmuka LifeDesk menggunakan data contoh mahasiswa.',
            'preview.tablistAria': 'Pratinjau modul aplikasi',
            'preview.sampleBadge': 'Contoh ilustratif (bukan data akun asli)',
            'preview.dashTotal': 'Total tugas',
            'preview.dashCompleted': 'Selesai',
            'preview.dashOverdue': 'Terlewat',
            'preview.dashProgressTitle': 'Tingkat penyelesaian',
            'preview.dashProgressMeta': '2 dari 7 tugas contoh selesai',
            'preview.dashDeadlinesTitle': 'Tenggat mendatang',
            'preview.dashRow1': 'Finalisasi Dokumentasi Proyek',
            'preview.dashRow2': 'Kumpulkan Ringkasan Seminar',
            'preview.tasksFilterSearch': 'Cari tugas',
            'preview.tasksFilterStatus': 'Status: Semua',
            'preview.tasksFilterPriority': 'Prioritas: Semua',
            'preview.tasksRow1Title': 'Tugas Basis Data Relasional',
            'preview.tasksRow1Meta': 'Kategori: Akademik · Tenggat 02/12/2026',
            'preview.tasksRow2Title': 'Persiapan Presentasi Jaringan Komputer',
            'preview.tasksRow2Meta': 'Kategori: Presentasi · Tenggat 04/12/2026',
            'preview.tasksRow3Title': 'Revisi Catatan Praktikum Sistem Operasi',
            'preview.tasksRow3Meta': 'Kategori: Praktikum · Selesai',
            'preview.calRange': '30 November - 6 Desember 2026',
            'preview.calDay1': 'Rabu, 2 Desember 2026',
            'preview.calEvent1': 'Kuliah Basis Data · Ruang Lab 2',
            'preview.calDay2': 'Jumat, 4 Desember 2026',
            'preview.calEvent2': 'Batas Kumpul Laporan Praktikum',
            'preview.calAllDay': 'Sepanjang hari',
            'preview.finIncome': 'Pemasukan',
            'preview.finExpense': 'Pengeluaran',
            'preview.finNet': 'Arus Bersih',
            'preview.finRow1Title': 'Uang Saku Bulanan',
            'preview.finRow1Meta': 'Pemasukan · 01/12/2026',
            'preview.finRow2Title': 'Buku Referensi Algoritma',
            'preview.finRow2Meta': 'Pengeluaran · Pendidikan · 02/12/2026',
            'students.title': 'Bagaimana modul LifeDesk mendukung rutinitas kuliah.',
            'students.subtitle': 'Setiap modul berfokus pada tugas harian mahasiswa dalam satu alur kerja pribadi yang konsisten.',
            'students.link': 'Tinjau seluruh modul',
            'students.b1Title': 'Pantau tenggat tanpa terlewat',
            'students.b1Desc': 'Gabungkan prioritas tugas, indikator overdue di Dashboard, dan tampilan Agenda kalender untuk memantau jadwal mingguan dan ujian.',
            'students.b2Title': 'Satukan materi dan referensi belajar',
            'students.b2Desc': 'Simpan catatan kelas di Notes, susun ringkasan topik pribadi di Documentation, dan buka materi terpublikasi di Learning Hub.',
            'students.b3Title': 'Kontrol anggaran bulanan dalam IDR',
            'students.b3Desc': 'Catat pemasukan dan pengeluaran harian mahasiswa dalam rupiah dengan ringkasan bulanan dan pemulihan Trash jika terjadi salah hapus.',
            'faq.title': 'Pertanyaan yang sering diajukan.',
            'faq.q1': 'Bagaimana alur pendaftaran akun dan persetujuan administrator?',
            'faq.a1': 'Anda dapat mendaftar melalui halaman Daftar dengan mengisi nama, email, dan kata sandi minimal 12 karakter. Setelah dikirim, akun berstatus pending dan baru dapat dipakai masuk setelah administrator menyetujui pendaftaran Anda.',
            'faq.q2': 'Apakah tema tampilan dapat diatur ke mode terang dan gelap?',
            'faq.a2': 'Ya. Tombol pengubah tema tersedia pada navbar landing page, dan setelah masuk Anda dapat menyimpan preferensi Light, Dark, atau System di halaman Settings.',
            'faq.q3': 'Siapa yang dapat mengelola data dan materi di LifeDesk?',
            'faq.a3': 'Data tugas, jadwal kalender, catatan, dokumentasi, dan transaksi keuangan dibuat dan dikelola pada akun pengguna masing-masing tanpa fitur berbagi tim. Administrator mengelola akun pengguna pada menu User Management serta mengelola kategori dan materi di Learning Hub.',
            'faq.q4': 'Apakah halaman awal setelah masuk bisa diarahkan langsung ke daftar tugas?',
            'faq.a4': 'Ya. Melalui menu Settings, Anda dapat memilih halaman awal workspace antara Dashboard atau Tasks.',
            'faq.q5': 'Bagaimana dukungan tampilan di perangkat seluler?',
            'faq.a5': 'Antarmuka aplikasi dan landing page dirancang untuk beradaptasi dari layar ponsel 320px hingga desktop, dan perilaku responsif landing page ini dijadwalkan untuk diverifikasi pada tujuh ukuran layar.',
            'cta.title': 'Siap merapikan aktivitas kuliah dalam satu tempat?',
            'cta.body': 'Ajukan pembuatan akun untuk ditinjau administrator, atau masuk jika akun Anda sudah aktif.',
            'cta.note': 'Membutuhkan persetujuan administrator sebelum aktivasi akun.',
            'cta.openWorkspace': 'Buka Workspace',
            'cta.register': 'Daftar Akun',
            'cta.login': 'Masuk ke Workspace',
            'footer.descriptor': 'LifeDesk, ruang kerja produktivitas pribadi untuk tugas, jadwal, catatan, keuangan IDR, dan materi belajar.',
            'footer.navAria': 'Navigasi kaki halaman',
            'footer.home': 'Beranda',
            'footer.features': 'Fitur',
            'footer.preview': 'Pratinjau',
            'footer.faq': 'FAQ',
            'footer.login': 'Masuk',
            'footer.register': 'Daftar',
            'theme.toLight': 'Ubah ke tema terang',
            'theme.toDark': 'Ubah ke tema gelap',
            'theme.nowLight': 'Tema terang diaktifkan.',
            'theme.nowDark': 'Tema gelap diaktifkan.',
            'lang.switched': 'Bahasa landing page diubah ke Bahasa Indonesia.'
        },
        en: {
            metaTitle: 'LifeDesk | Personal Student Productivity Workspace',
            metaDescription: 'LifeDesk is a personal productivity workspace for university students covering tasks, calendar schedules, notes, IDR finance tracking, documentation, and Learning Hub.',
            skipLink: 'Skip to main content',
            'nav.brandAria': 'LifeDesk Home',
            'nav.primaryAria': 'Primary navigation',
            'nav.mobileAria': 'Mobile navigation',
            'nav.langGroupAria': 'Language selector',
            'nav.menuOpenAria': 'Open navigation menu',
            'nav.menuCloseAria': 'Close navigation menu',
            'nav.home': 'Home',
            'nav.features': 'Features',
            'nav.about': 'About',
            'nav.preview': 'Preview',
            'nav.faq': 'FAQ',
            'nav.login': 'Login',
            'nav.register': 'Get Started',
            'nav.openWorkspace': 'Open Workspace',
            'nav.menu': 'Menu',
            'hero.title': 'Organize coursework, schedules, notes, and personal finances in one workspace.',
            'hero.lead': 'LifeDesk gives university students and independent learners one personal account for tasks, calendar schedules, study notes, IDR transactions, and curated learning links.',
            'hero.ctaWorkspace': 'Open Workspace',
            'hero.ctaRegister': 'Create Account',
            'hero.ctaLogin': 'Sign In',
            'hero.ctaPreview': 'Inspect app preview',
            'hero.approvalNote': 'Account access: every new registration requires administrator review and approval before sign-in is enabled.',
            'hero.snapshotAria': 'Sample workspace view',
            'hero.snapshotLabel': 'Sample workspace view',
            'hero.snapshotDate': 'Wednesday, 2 December 2026',
            'hero.snapshotTimezoneLabel': 'Saved timezone',
            'hero.sampleTask1': 'Submit Distributed Systems Lab',
            'hero.sampleTask1Meta': 'Due: 2 December 2026',
            'hero.sampleTask2': 'Review Calculus Notes',
            'hero.sampleTask2Meta': 'Category: Exam Prep',
            'hero.sampleEvent': 'Database Lecture',
            'hero.sampleFinanceLabel': 'Monthly net flow (sample)',
            'about.title': 'One personal workspace built for daily study organization.',
            'about.paragraph': 'Course assignments, class schedules, study notes, reading lists, and expense logs often end up scattered across separate tools. LifeDesk brings these daily modules together under one lightweight personal account.',
            'about.p1Title': 'Per-account data scope',
            'about.p1Desc': 'Tasks, calendar events, notes, documents, and finance transactions are queried by your signed-in user ID. Team sharing and multi-user collaboration are not included.',
            'about.p2Title': 'Flexible preferences',
            'about.p2Desc': 'Save your IANA timezone, date format, 12-hour or 24-hour clock, light or dark theme, and post-login start page.',
            'about.p3Title': 'Managed onboarding',
            'about.p3Desc': 'Public registrations stay in a pending queue until activated by an administrator.',
            'features.title': 'Modules included in LifeDesk.',
            'features.subtitle': 'Every capability listed here reflects a module currently implemented in the application.',
            'features.tasksTitle': 'Task Management',
            'features.tasksDesc': 'Create and track tasks by status (To do, In progress, Completed), priority (Low, Medium, High, Urgent), category, and due date, with search, filters, sorting, and Dashboard progress summaries.',
            'features.tasksMeta1': 'Dashboard progress summary',
            'features.tasksMeta2': 'Search, filter, and due-date sorting',
            'features.calendarTitle': 'Calendar & Scheduling',
            'features.calendarDesc': 'View schedules in Month, Week, Day, or Agenda views. Create, edit, and delete timed or all-day events aligned to your saved timezone.',
            'features.calendarMeta1': 'Month, Week, Day, Agenda views',
            'features.calendarMeta2': 'Aligned to saved timezone',
            'features.notesTitle': 'Notes',
            'features.notesDesc': 'Write, search, categorize, and pin personal study notes.',
            'features.financeTitle': 'Finance Tracking',
            'features.financeDesc': 'Record IDR income and expenses, inspect monthly net flow and category totals, and restore deleted entries from Trash.',
            'features.docsTitle': 'Documentation',
            'features.docsDesc': 'Organize personal reference docs and study guides with category filters and pinning.',
            'features.learningTitle': 'Learning Hub',
            'features.learningDesc': 'Browse articles, embedded YouTube videos, and external resources curated and published by administrators by category.',
            'features.settingsStrip': 'Account Settings (/settings): update display name, theme preference, timezone, date/time formats, and landing page (Dashboard or Tasks).',
            'preview.title': 'Interactive workspace preview.',
            'preview.subtitle': 'Switch between module tabs to inspect LifeDesk interface layouts using illustrative student sample data.',
            'preview.tablistAria': 'Application module preview',
            'preview.sampleBadge': 'Illustrative sample (not live account data)',
            'preview.dashTotal': 'Total tasks',
            'preview.dashCompleted': 'Completed',
            'preview.dashOverdue': 'Overdue',
            'preview.dashProgressTitle': 'Completion rate',
            'preview.dashProgressMeta': '2 of 7 sample tasks completed',
            'preview.dashDeadlinesTitle': 'Upcoming deadlines',
            'preview.dashRow1': 'Finalize Project Documentation',
            'preview.dashRow2': 'Submit Seminar Summary',
            'preview.tasksFilterSearch': 'Search tasks',
            'preview.tasksFilterStatus': 'Status: All',
            'preview.tasksFilterPriority': 'Priority: All',
            'preview.tasksRow1Title': 'Relational Database Assignment',
            'preview.tasksRow1Meta': 'Category: Academic · Due 02/12/2026',
            'preview.tasksRow2Title': 'Computer Networks Presentation Prep',
            'preview.tasksRow2Meta': 'Category: Presentation · Due 04/12/2026',
            'preview.tasksRow3Title': 'Revise Operating Systems Lab Notes',
            'preview.tasksRow3Meta': 'Category: Lab · Completed',
            'preview.calRange': '30 November - 6 December 2026',
            'preview.calDay1': 'Wednesday, 2 December 2026',
            'preview.calEvent1': 'Database Lecture · Lab Room 2',
            'preview.calDay2': 'Friday, 4 December 2026',
            'preview.calEvent2': 'Lab Report Submission Deadline',
            'preview.calAllDay': 'All day',
            'preview.finIncome': 'Income',
            'preview.finExpense': 'Expense',
            'preview.finNet': 'Net Flow',
            'preview.finRow1Title': 'Monthly Allowance',
            'preview.finRow1Meta': 'Income · 01/12/2026',
            'preview.finRow2Title': 'Algorithm Reference Textbook',
            'preview.finRow2Meta': 'Expense · Education · 02/12/2026',
            'students.title': 'How LifeDesk supports your semester routine.',
            'students.subtitle': 'Each module focuses on daily student tasks inside one consistent personal workflow.',
            'students.link': 'Review all modules',
            'students.b1Title': 'Keep deadlines visible',
            'students.b1Desc': 'Combine task priorities, Dashboard overdue indicators, and Calendar Agenda views to follow weekly classes and exam dates.',
            'students.b2Title': 'Connect notes with study resources',
            'students.b2Desc': 'Keep class notes in Notes, maintain structured reference entries in Documentation, and read published guides in Learning Hub.',
            'students.b3Title': 'Track monthly student cash flow in IDR',
            'students.b3Desc': 'Log daily allowance and expenses in Indonesian Rupiah with monthly totals and Trash recovery if an entry is deleted by mistake.',
            'faq.title': 'Frequently asked questions.',
            'faq.q1': 'How do account registration and administrator approval work?',
            'faq.a1': 'Submit your name, email, and a password of at least 12 characters on the registration page. New accounts remain in a pending state and can sign in only after an administrator approves the account.',
            'faq.q2': 'Can I switch between Light and Dark themes?',
            'faq.a2': 'Yes. A theme toggle is available in the landing navbar, and once signed in you can save Light, Dark, or System preferences permanently in Settings.',
            'faq.q3': 'Who manages personal data and Learning Hub content?',
            'faq.a3': 'Tasks, calendar events, notes, documents, and finance entries are scoped to each individual user account with no team-sharing features. Administrators handle user account approvals/status under User Management and publish Learning Hub categories and materials.',
            'faq.q4': 'Can I choose which workspace page opens after signing in?',
            'faq.a4': 'Yes. In Settings, you can set your default workspace landing preference to either Dashboard or Tasks.',
            'faq.q5': 'How is mobile screen support handled?',
            'faq.a5': 'Both the workspace and landing page are designed to adapt from 320px phones up to desktop monitors, with landing page responsiveness scheduled for verification across seven viewport sizes.',
            'cta.title': 'Ready to organize your semester in one workspace?',
            'cta.body': 'Submit an account request for administrator approval, or sign in if your account is already active.',
            'cta.note': 'Administrator approval is required before new accounts can sign in.',
            'cta.openWorkspace': 'Open Workspace',
            'cta.register': 'Create Account',
            'cta.login': 'Sign In',
            'footer.descriptor': 'LifeDesk, personal productivity workspace for tasks, calendar, notes, IDR finance, and learning.',
            'footer.navAria': 'Footer navigation',
            'footer.home': 'Home',
            'footer.features': 'Features',
            'footer.preview': 'Preview',
            'footer.faq': 'FAQ',
            'footer.login': 'Login',
            'footer.register': 'Register',
            'theme.toLight': 'Switch to light theme',
            'theme.toDark': 'Switch to dark theme',
            'theme.nowLight': 'Light theme active.',
            'theme.nowDark': 'Dark theme active.',
            'lang.switched': 'Landing page language switched to English.'
        }
    };

    const getCurrentLang = () => (root.dataset.lang === 'en' ? 'en' : 'id');

    const updateThemeControl = () => {
        const lang = getCurrentLang();
        const dict = TRANSLATIONS[lang];
        const toggle = document.querySelector('[data-theme-toggle]');
        if (!toggle) {
            return;
        }
        const isDark = root.dataset.theme !== 'light';
        toggle.setAttribute('aria-pressed', String(isDark));
        toggle.setAttribute('aria-label', isDark ? dict['theme.toLight'] : dict['theme.toDark']);
        const icon = toggle.querySelector('i');
        icon?.classList.toggle('bi-moon-stars', isDark);
        icon?.classList.toggle('bi-sun', !isDark);
    };

    const applyLanguage = (lang, announce = false) => {
        const resolved = lang === 'en' ? 'en' : 'id';
        const dict = TRANSLATIONS[resolved];

        root.lang = resolved;
        root.dataset.lang = resolved;
        document.title = dict.metaTitle;
        const metaDesc = document.querySelector('meta[name="description"]');
        if (metaDesc) {
            metaDesc.setAttribute('content', dict.metaDescription);
        }

        document.querySelectorAll('[data-i18n]').forEach((el) => {
            const key = el.getAttribute('data-i18n');
            if (key && Object.prototype.hasOwnProperty.call(dict, key)) {
                el.textContent = dict[key];
            }
        });

        document.querySelectorAll('[data-i18n-attr]').forEach((el) => {
            const spec = el.getAttribute('data-i18n-attr') || '';
            spec.split(',').forEach((entry) => {
                const [attr, key] = entry.split(':').map((part) => part.trim());
                if (attr && key && Object.prototype.hasOwnProperty.call(dict, key)) {
                    el.setAttribute(attr, dict[key]);
                }
            });
        });

        document.querySelectorAll('[data-lang-switch]').forEach((btn) => {
            btn.setAttribute('aria-pressed', String(btn.getAttribute('data-lang-switch') === resolved));
        });

        try {
            window.localStorage.setItem(LANG_STORAGE_KEY, resolved);
        } catch {}

        updateThemeControl();
        updateDrawerLabel();

        if (announce) {
            const langStatus = document.querySelector('[data-lang-status]');
            if (langStatus) {
                langStatus.textContent = dict['lang.switched'];
            }
        }
    };

    // Mobile drawer
    const drawer = document.querySelector('[data-land-drawer]');
    const drawerToggle = document.querySelector('[data-land-nav-toggle]');
    const desktopQuery = window.matchMedia('(min-width: 860px)');

    const updateDrawerLabel = () => {
        if (!drawerToggle || !drawer) {
            return;
        }
        const dict = TRANSLATIONS[getCurrentLang()];
        const isOpen = !drawer.hidden;
        drawerToggle.setAttribute('aria-expanded', String(isOpen));
        drawerToggle.setAttribute('aria-label', isOpen ? dict['nav.menuCloseAria'] : dict['nav.menuOpenAria']);
    };

    const setDrawer = (open, restoreFocus = false) => {
        if (!drawer || !drawerToggle) {
            return;
        }
        const nextOpen = Boolean(open) && !desktopQuery.matches;
        drawer.hidden = !nextOpen;
        updateDrawerLabel();
        if (!nextOpen && restoreFocus) {
            drawerToggle.focus();
        }
    };

    drawerToggle?.addEventListener('click', () => {
        if (!drawer) {
            return;
        }
        setDrawer(drawer.hidden, false);
    });

    document.querySelectorAll('[data-land-drawer-link]').forEach((link) => {
        link.addEventListener('click', () => setDrawer(false, false));
    });

    desktopQuery.addEventListener('change', () => {
        if (desktopQuery.matches) {
            setDrawer(false, false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && drawer && !drawer.hidden) {
            setDrawer(false, true);
        }
    });

    // Theme toggle (compatible with lifedesk-theme without mutating language)
    const themeToggle = document.querySelector('[data-theme-toggle]');
    themeToggle?.addEventListener('click', () => {
        const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        root.classList.add('ld-land-theme-switching');
        root.dataset.theme = nextTheme;
        root.style.colorScheme = nextTheme;
        void root.offsetWidth;
        root.classList.remove('ld-land-theme-switching');
        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, nextTheme);
        } catch {}
        updateThemeControl();
        const themeStatus = document.querySelector('[data-theme-status]');
        if (themeStatus) {
            const dict = TRANSLATIONS[getCurrentLang()];
            themeStatus.textContent = nextTheme === 'light' ? dict['theme.nowLight'] : dict['theme.nowDark'];
        }
    });

    // Language switcher
    document.querySelectorAll('[data-lang-switch]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetLang = btn.getAttribute('data-lang-switch');
            if (targetLang === 'id' || targetLang === 'en') {
                applyLanguage(targetLang, true);
            }
        });
    });

    // Interactive preview tabs
    const tabs = [...document.querySelectorAll('[data-preview-tab]')];
    const panels = [...document.querySelectorAll('[data-preview-panel]')];

    const activateTab = (tabToActivate, moveFocus = false) => {
        const targetName = tabToActivate.getAttribute('data-preview-tab');
        tabs.forEach((tab) => {
            const active = tab === tabToActivate;
            tab.setAttribute('aria-selected', String(active));
            tab.setAttribute('tabindex', active ? '0' : '-1');
        });
        panels.forEach((panel) => {
            panel.hidden = panel.getAttribute('data-preview-panel') !== targetName;
        });
        if (moveFocus) {
            tabToActivate.focus();
        }
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activateTab(tab, false));
        tab.addEventListener('keydown', (event) => {
            if (tabs.length === 0) {
                return;
            }
            let nextIndex = null;
            if (event.key === 'ArrowRight') {
                nextIndex = (index + 1) % tabs.length;
            } else if (event.key === 'ArrowLeft') {
                nextIndex = (index - 1 + tabs.length) % tabs.length;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = tabs.length - 1;
            }
            if (nextIndex !== null) {
                event.preventDefault();
                activateTab(tabs[nextIndex], true);
            }
        });
    });

    // Initial sync
    applyLanguage(getCurrentLang(), false);
})();
