<?= $this->extend('manager/layouts/main') ?>
<?= $this->section('content') ?>
<section class="manager-page-header">
    <div>
        <div class="manager-page-kicker">Hasil & Laporan</div>
        <h1 class="manager-page-title">Hasil Psikologis</h1>
        <p class="manager-page-description">Hasil psikologis ditampilkan terpisah dari nilai akademik. Data mentah dan dimensi tidak otomatis menjadi diagnosis atau rekomendasi klinis.</p>
    </div>
</section>
<div id="psychResultApp"
    data-api="<?= esc(base_url('manager/api/psychology'), 'attr') ?>"
    data-jadwal-api="<?= esc(base_url('manager/api/jadwal'), 'attr') ?>"
    data-scoring-api="<?= esc(base_url('manager/api/psychology/responses'), 'attr') ?>"
    data-can-view-responses="<?= $canViewPsychologyResponses ? '1' : '0' ?>"
    data-can-score="<?= $canScorePsychology ? '1' : '0' ?>"
    data-can-export="<?= $canExportPsychology ? '1' : '0' ?>"
    data-can-finalize="<?= $canFinalizePsychology ? '1' : '0' ?>"
    data-can-audit="<?= $canViewPsychologyAudit ? '1' : '0' ?>">
    <section class="manager-section-card mb-3">
        <div class="card-body">
            <label class="cbt-form-label" for="psychResultSchedule">Jadwal Psikologis</label>
            <div class="d-flex flex-wrap gap-2 align-items-end">
                <div class="flex-grow-1">
                    <label class="cbt-form-label" for="psychResultSchedule">Jadwal Psikologis</label>
                    <select class="form-select" id="psychResultSchedule"><option value="">Pilih Jadwal Psikologis</option></select>
                </div>
                <?php if ($canExportPsychology && $canViewPsychologyResponses): ?><button class="btn btn-outline-secondary" type="button" id="psychExportResults" disabled>Export CSV</button><?php endif; ?>
                <?php if ($canExportPsychology && $canViewPsychologyResponses): ?><button class="btn btn-outline-secondary" type="button" id="psychExportXlsx" disabled>Export Excel</button><?php endif; ?>
                <?php if ($canExportPsychology): ?><button class="btn btn-outline-secondary" type="button" id="psychPrintResults" disabled>PDF Jadwal</button><?php endif; ?>
                <?php if ($canFinalizePsychology): ?><button class="btn btn-cbt-primary" type="button" id="psychFinalizeResults" disabled>Finalisasi Hasil</button><?php endif; ?>
            </div>
            <div class="cbt-inline-feedback mt-2" id="psychResultFeedback" role="status" aria-live="polite"></div>
        </div>
    </section>
    <section class="manager-section-card mb-3">
        <div class="card-body">
            <h2 class="fs-6 mb-2">Ringkasan Deskriptif</h2>
            <div id="psychResultSummary" class="small text-secondary">Pilih Jadwal untuk melihat ringkasan.</div>
        </div>
    </section>
    <section class="manager-section-card mb-3">
        <div class="card-body">
            <h2 class="fs-6 mb-2">Riwayat Audit Psikologi</h2>
            <?php if ($canViewPsychologyAudit): ?>
                <div id="psychAuditHistory" class="small text-secondary">Pilih Jadwal untuk melihat riwayat audit.</div>
            <?php else: ?>
                <div class="small text-secondary">Riwayat audit hanya dapat dibuka oleh petugas dengan izin audit Psikologi.</div>
            <?php endif; ?>
        </div>
    </section>
    <div class="row g-3">
        <div class="col-xl-7">
            <section class="manager-section-card">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Daftar Hasil</h2>
                    <div class="table-responsive">
                        <table class="table manager-table mb-0">
                            <thead><tr><th>Peserta</th><th>Skor Mentah</th><th>Status</th><th></th></tr></thead>
                            <tbody id="psychResultRows"><tr><td colspan="4" class="text-secondary">Pilih Jadwal.</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
        <div class="col-xl-5">
            <section class="manager-section-card mb-3">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Koreksi Tertunda</h2>
                    <?php if ($canScorePsychology): ?><div id="psychPendingRows" class="d-grid gap-2 small text-secondary">Pilih Jadwal.</div><?php else: ?><div class="small text-secondary">Akses koreksi hanya untuk petugas dengan izin penilaian Psikologi.</div><?php endif; ?>
                </div>
            </section>
            <section class="manager-section-card">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Detail Hasil</h2>
                    <?php if ($canViewPsychologyResponses): ?><div id="psychResultDetail" class="small text-secondary">Pilih hasil peserta.</div><?php else: ?><div class="small text-secondary">Jawaban mentah dan detail respons memerlukan izin khusus.</div><?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('pageScripts') ?>
<script src="<?= base_url('assets/js/manager-psychology-results.js') ?>" defer></script>
<?= $this->endSection() ?>
