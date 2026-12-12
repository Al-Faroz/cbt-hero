<?php
$role = (string) ($auth['role'] ?? '');
$isAdmin = $role === 'ADMIN';
$branding = config('Branding');

$active = static function (string $key) use ($activeMenu): string {
    return $activeMenu === $key ? ' active' : '';
};

$systemOpen = in_array($activeMenu, ['system-users', 'system-settings'], true);
$masterOpen = in_array($activeMenu, ['master-rombel', 'master-peserta', 'master-mapel'], true);
$examOpen = in_array($activeMenu, ['exam-kegiatan', 'exam-peserta', 'exam-ruang', 'exam-bank', 'exam-jadwal', 'exam-psychology'], true);
$executionOpen = in_array($activeMenu, ['execution-token', 'execution-monitoring', 'execution-live-scoring', 'execution-scoring'], true);
$reportOpen = in_array($activeMenu, ['report-results', 'report-rekap', 'report-analysis', 'report-psych'], true);
?>
<aside
    class="offcanvas-lg offcanvas-start manager-sidebar"
    tabindex="-1"
    id="managerSidebar"
    aria-labelledby="managerSidebarLabel"
>
    <div class="offcanvas-header">
        <a
            class="cbt-brand manager-sidebar-brand"
            href="<?= base_url('manager/dashboard') ?>"
            title="CBT-HERO"
        >
            <span class="cbt-sidebar-brand-symbol">
                <img
                    class="cbt-brand-image-symbol"
                    src="<?= base_url($branding->logo) ?>"
                    alt=""
                >
            </span>

            <span class="cbt-brand-copy manager-sidebar-brand-copy">
                <span class="cbt-brand-title" id="managerSidebarLabel">CBT-HERO</span>
                <span class="cbt-brand-subtitle">Manager Console</span>
            </span>
        </a>

        <button
            type="button"
            class="manager-sidebar-close"
            data-bs-dismiss="offcanvas"
            data-bs-target="#managerSidebar"
            aria-label="Tutup menu"
        >×</button>
    </div>

    <div class="manager-sidebar-body">
        <nav class="manager-nav" aria-label="Navigasi Manager">

            <a
                class="manager-nav-link<?= $active('dashboard') ?>"
                href="<?= base_url('manager/dashboard') ?>"
                title="Dashboard"
            >
                <span class="manager-nav-icon icon-dashboard"></span>
                <span class="manager-nav-label">Dashboard</span>
            </a>

            <div class="manager-nav-section">Master Data</div>

            <button
                class="manager-nav-toggle"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navMasterData"
                aria-expanded="<?= $masterOpen ? 'true' : 'false' ?>"
                aria-controls="navMasterData"
                title="Master Data"
            >
                <span class="manager-nav-icon icon-master-data"></span>
                <span class="manager-nav-label">Master Data</span>
                <span class="manager-nav-chevron"></span>
            </button>

            <div class="collapse manager-subnav<?= $masterOpen ? ' show' : '' ?>" id="navMasterData">
                <a class="manager-subnav-link<?= $active('master-rombel') ?>" href="<?= base_url('manager/master-data/rombel') ?>">Rombel</a>
                <a class="manager-subnav-link<?= $active('master-peserta') ?>" href="<?= base_url('manager/master-data/peserta') ?>">Peserta</a>
                <a class="manager-subnav-link<?= $active('master-mapel') ?>" href="<?= base_url('manager/master-data/mapel') ?>">Mata Pelajaran</a>
            </div>

            <div class="manager-nav-section">Master Ujian</div>

            <button
                class="manager-nav-toggle"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navMasterUjian"
                aria-expanded="<?= $examOpen ? 'true' : 'false' ?>"
                aria-controls="navMasterUjian"
                title="Master Ujian"
            >
                <span class="manager-nav-icon icon-master-ujian"></span>
                <span class="manager-nav-label">Master Ujian</span>
                <span class="manager-nav-chevron"></span>
            </button>

            <div class="collapse manager-subnav<?= $examOpen ? ' show' : '' ?>" id="navMasterUjian">
                <a class="manager-subnav-link<?= in_array($activeMenu, ['exam-kegiatan', 'exam-peserta'], true) ? ' active' : '' ?>" href="<?= base_url('manager/master-ujian/kegiatan') ?>">Kegiatan Ujian</a>
                <a class="manager-subnav-link<?= $active('exam-ruang') ?>" href="<?= base_url('manager/master-ujian/ruang') ?>">Ruang</a>
                <a class="manager-subnav-link<?= $active('exam-bank') ?>" href="<?= base_url('manager/master-ujian/bank-soal') ?>">Bank Soal</a>
                <a class="manager-subnav-link<?= $active('exam-psychology') ?>" href="<?= base_url('manager/master-ujian/psikologi') ?>">Instrumen Psikologis</a>
                <a class="manager-subnav-link<?= $active('exam-jadwal') ?>" href="<?= base_url('manager/master-ujian/jadwal') ?>">Jadwal Ujian</a>
            </div>

            <div class="manager-nav-section">Pelaksanaan</div>

            <button
                class="manager-nav-toggle"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navPelaksanaan"
                aria-expanded="<?= $executionOpen ? 'true' : 'false' ?>"
                aria-controls="navPelaksanaan"
                title="Pelaksanaan Ujian"
            >
                <span class="manager-nav-icon icon-pelaksanaan"></span>
                <span class="manager-nav-label">Pelaksanaan Ujian</span>
                <span class="manager-nav-chevron"></span>
            </button>

            <div class="collapse manager-subnav<?= $executionOpen ? ' show' : '' ?>" id="navPelaksanaan">
                <a class="manager-subnav-link<?= $active('execution-token') ?>" href="<?= base_url('manager/pelaksanaan/token') ?>">Token</a>
                <a class="manager-subnav-link<?= $active('execution-monitoring') ?>" href="<?= base_url('manager/pelaksanaan/monitoring') ?>">Monitoring Ujian</a>
                <a class="manager-subnav-link<?= $active('execution-live-scoring') ?>" href="<?= base_url('manager/pelaksanaan/live-scoring') ?>">Live Scoring</a>
                <a class="manager-subnav-link<?= $active('execution-scoring') ?>" href="<?= base_url('manager/pelaksanaan/penilaian') ?>">Penilaian Akademik</a>
            </div>

            <div class="manager-nav-section">Hasil & Laporan</div>

            <button
                class="manager-nav-toggle"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navHasil"
                aria-expanded="<?= $reportOpen ? 'true' : 'false' ?>"
                aria-controls="navHasil"
                title="Hasil & Laporan"
            >
                <span class="manager-nav-icon icon-hasil"></span>
                <span class="manager-nav-label">Hasil & Laporan</span>
                <span class="manager-nav-chevron"></span>
            </button>

            <div class="collapse manager-subnav<?= $reportOpen ? ' show' : '' ?>" id="navHasil">
                <a class="manager-subnav-link<?= $active('report-results') ?>" href="<?= base_url('manager/hasil/ujian') ?>">Hasil Ujian</a>
                <a class="manager-subnav-link<?= $active('report-rekap') ?>" href="<?= base_url('manager/hasil/rekap') ?>">Rekap Nilai</a>
                <a class="manager-subnav-link<?= $active('report-analysis') ?>" href="<?= base_url('manager/hasil/analisis') ?>">Analisis Soal</a>
                <a class="manager-subnav-link<?= $active('report-psych') ?>" href="<?= base_url('manager/hasil/psikologi') ?>">Hasil Psikologis</a>
            </div>

            <div class="manager-nav-section">Sistem</div>

            <button
                class="manager-nav-toggle<?= $systemOpen ? ' is-open' : '' ?>"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navSystem"
                aria-expanded="<?= $systemOpen ? 'true' : 'false' ?>"
                aria-controls="navSystem"
                title="Sistem"
            >
                <span class="manager-nav-icon icon-system"></span>
                <span class="manager-nav-label">Sistem</span>
                <span class="manager-nav-chevron"></span>
            </button>

            <div class="collapse manager-subnav<?= $systemOpen ? ' show' : '' ?>" id="navSystem">
                <?php if ($isAdmin): ?>
                    <a
                        class="manager-subnav-link<?= $active('system-users') ?>"
                        href="<?= base_url('manager/system/users') ?>"
                    >
                        User Manager
                    </a>

                    <a class="manager-subnav-link<?= $active('system-settings') ?>" href="<?= base_url('manager/system/settings') ?>">Pengaturan</a>
                    <span class="manager-subnav-link is-unavailable">Pengosongan Data</span>
                <?php endif; ?>

                <span class="manager-subnav-link is-unavailable">Backup</span>
                <span class="manager-subnav-link is-unavailable">Log</span>
            </div>

        </nav>
    </div>
</aside>
