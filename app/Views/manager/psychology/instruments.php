<?= $this->extend('manager/layouts/main') ?>
<?= $this->section('content') ?>
<section class="manager-page-header">
    <div>
        <div class="manager-page-kicker">Master Ujian</div>
        <h1 class="manager-page-title">Instrumen Psikologis</h1>
        <p class="manager-page-description">Kelola versi instrumen, section objektif/isian, dimensi, item, aturan skor, dan norma. Versi yang sudah dipakai Preparation tidak dapat diubah.</p>
    </div>
</section>

<div id="psychInstrumentApp" data-api="<?= esc(base_url('manager/api/psychology'), 'attr') ?>">
    <div class="row g-3">
        <div class="col-xl-4">
            <section class="manager-section-card h-100">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Kegiatan Psikologis</h2>
                    <label class="cbt-form-label" for="psychKegiatan">Pilih Kegiatan</label>
                    <select class="form-select" id="psychKegiatan"><option value="">Memuat kegiatan...</option></select>
                    <div class="cbt-inline-feedback mt-2" id="psychFeedback" role="status" aria-live="polite"></div>
                    <hr>
                    <h2 class="fs-6 mb-3">Instrumen Baru</h2>
                    <form id="psychCreateForm">
                        <label class="cbt-form-label" for="psychName">Nama Instrumen</label>
                        <input class="form-control mb-2" id="psychName" maxlength="180" required>
                        <label class="cbt-form-label" for="psychCategory">Kategori Instrumen</label>
                        <select class="form-select mb-2" id="psychCategory" required>
                            <option value="PERSONALITY">Kepribadian</option>
                            <option value="INTEREST">Minat</option>
                            <option value="ATTITUDE">Sikap</option>
                            <option value="MOTIVATION">Motivasi</option>
                            <option value="LEARNING_STYLE">Gaya dan Kebiasaan Belajar</option>
                        </select>
                        <label class="cbt-form-label" for="psychScoringModel">Model Scoring</label>
                        <select class="form-select mb-2" id="psychScoringModel">
                            <option value="MATRIX">MATRIX — objektif otomatis, isian manual</option>
                            <option value="MANUAL">MANUAL — semua item dinilai manual</option>
                        </select>
                        <label class="cbt-form-label" for="psychNotes">Catatan</label>
                        <textarea class="form-control mb-3" id="psychNotes" rows="2"></textarea>
                        <button class="btn btn-cbt-primary w-100" type="submit">Buat Instrumen</button>
                    </form>
                </div>
                <div class="border-top card-body">
                    <h2 class="fs-6 mb-2">Daftar Instrumen</h2>
                    <div id="psychInstrumentList" class="d-grid gap-2">
                        <span class="text-secondary small">Pilih Kegiatan Psikologis.</span>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-xl-8">
            <section class="manager-section-card mb-3">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h2 class="fs-6 mb-1" id="psychSelectedTitle">Pilih Instrumen</h2>
                            <div class="small text-secondary" id="psychVersionStatus">Belum ada versi dipilih.</div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <select class="form-select form-select-sm" id="psychVersion" disabled style="min-width:180px">
                                <option value="">Versi</option>
                            </select>
                            <button class="btn btn-outline-secondary btn-sm" type="button" id="psychNewVersion" disabled>Versi Baru</button>
                            <button class="btn btn-outline-primary btn-sm" type="button" id="psychPreflight" disabled>Preflight</button>
                            <button class="btn btn-cbt-primary btn-sm" type="button" id="psychPublish" disabled>Publikasikan</button>
                        </div>
                    </div>
                    <div id="psychPreflightResult" class="small mt-3"></div>
                </div>
            </section>

            <div class="row g-3">
                <div class="col-lg-6">
                    <section class="manager-section-card h-100">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Section Instrumen</h2>
                            <form id="psychSectionForm">
                                <label class="cbt-form-label" for="psychSectionKey">Kode Section</label>
                                <input class="form-control mb-2" id="psychSectionKey" placeholder="OBJEKTIF_1" required>
                                <label class="cbt-form-label" for="psychSectionName">Nama Section</label>
                                <input class="form-control mb-2" id="psychSectionName" required>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="cbt-form-label" for="psychSectionType">Jenis</label>
                                        <select class="form-select" id="psychSectionType">
                                            <option value="OBJECTIVE">Objektif</option>
                                            <option value="WRITTEN">Isian/Tertulis</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="cbt-form-label" for="psychResponseMode">Respons</label>
                                        <select class="form-select" id="psychResponseMode">
                                            <option value="LIKERT">Likert — Skala bertingkat</option>
                                            <option value="FORCED_CHOICE">Forced Choice — Pilihan paksa</option>
                                            <option value="SELECT_ONE">SELECT_ONE — Pilih satu</option>
                                            <option value="MOST_LEAST">MOST_LEAST — Sesuai / Tidak Sesuai</option>
                                            <option value="TEXT">Teks/isian</option>
                                        </select>
                                    </div>
                                </div>
                                <label class="cbt-form-label mt-2" for="psychSectionOrder">Urutan</label>
                                <input class="form-control mb-2" type="number" min="0" value="1" id="psychSectionOrder">
                                <label class="cbt-form-label" for="psychSectionInstructions">Petunjuk Section (HTML)</label>
                                <textarea class="form-control mb-3" id="psychSectionInstructions" rows="3"></textarea>
                                <button class="btn btn-outline-primary w-100" type="submit">Tambah Section</button>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="col-lg-6">
                    <section class="manager-section-card h-100">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Dimensi</h2>
                            <form id="psychDimensionForm">
                                <label class="cbt-form-label" for="psychDimensionCode">Kode Dimensi</label>
                                <input class="form-control mb-2" id="psychDimensionCode" placeholder="KETELITIAN" required>
                                <label class="cbt-form-label" for="psychDimensionName">Nama Dimensi</label>
                                <input class="form-control mb-2" id="psychDimensionName" required>
                                <label class="cbt-form-label" for="psychDimensionDescription">Deskripsi</label>
                                <textarea class="form-control mb-2" id="psychDimensionDescription" rows="2"></textarea>
                                <label class="cbt-form-label" for="psychDimensionOrder">Urutan</label>
                                <input class="form-control mb-3" type="number" min="0" value="1" id="psychDimensionOrder">
                                <button class="btn btn-outline-primary w-100" type="submit">Tambah Dimensi</button>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="col-12">
                    <section class="manager-section-card">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Item Instrumen Baru</h2>
                            <form id="psychItemForm">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemSection">Section</label>
                                        <select class="form-select" id="psychItemSection" required><option value="">Buat section dahulu</option></select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemKey">Stable Key</label>
                                        <input class="form-control" id="psychItemKey" placeholder="ITEM_001" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemType">Item Type</label>
                                        <select class="form-select" id="psychItemType" required>
                                            <option value="LIKERT">Likert</option>
                                            <option value="FORCED_CHOICE">Forced Choice</option>
                                            <option value="SELECT_ONE" selected>SELECT_ONE</option>
                                            <option value="MOST_LEAST">MOST_LEAST</option>
                                            <option value="TEXT">Teks/isian</option>
                                        </select>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="cbt-form-label" for="psychItemOrder">Urutan</label>
                                        <input class="form-control" id="psychItemOrder" type="number" min="1" value="1" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="cbt-form-label" for="psychItemMaxPoint">Max Point</label>
                                        <input class="form-control" id="psychItemMaxPoint" type="number" min="0" step="0.01" value="1" required>
                                    </div>
                                </div>
                                <label class="cbt-form-label mt-2" for="psychItemContent">Konten Item (HTML)</label>
                                <textarea class="form-control mb-2" id="psychItemContent" rows="3" required></textarea>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <input class="form-control form-control-sm" type="file" id="psychItemMedia" accept="image/jpeg,image/png,image/webp" style="max-width:260px">
                                    <input class="form-control form-control-sm" id="psychMediaOptionKey" placeholder="Kode opsi (kosong = konten item)" style="max-width:190px">
                                    <button class="btn btn-outline-secondary btn-sm" type="button" id="psychUploadMedia">Unggah & Sisipkan Gambar</button>
                                    <span class="small text-secondary" id="psychMediaFeedback">Isi kode opsi sesuai option_key untuk menyisipkan gambar ke opsi. JPG/PNG/WebP maks. 10 MB.</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-lg-6">
                                        <label class="cbt-form-label" for="psychItemOptions">Opsi Respons (JSON array)</label>
                                        <textarea class="form-control font-monospace" id="psychItemOptions" rows="5">[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]</textarea>
                                    </div>
                                    <div class="col-lg-6">
                                        <label class="cbt-form-label" for="psychItemScoreMap">Matriks Skor (JSON array)</label>
                                        <textarea class="form-control font-monospace" id="psychItemScoreMap" rows="5">[]</textarea>
                                        <div class="form-text">Matriks memakai option_key, dimension_id, points, response_role. Untuk MOST_LEAST, setiap opsi memerlukan baris MOST dan LEAST.</div>
                                    </div>
                                </div>
                                <div class="mt-2">
                                    <label class="cbt-form-label" for="psychItemDimensionMap">Alokasi Dimensi Item (JSON array, opsional)</label>
                                    <textarea class="form-control font-monospace" id="psychItemDimensionMap" rows="2">[]</textarea>
                                </div>
                                <div class="form-text mt-2">Untuk item tertulis gunakan opsi dan matriks kosong: []. Alokasi dimensi manual harus berjumlah bobot 100%. ID dimensi ditampilkan pada daftar Struktur Versi. Matriks harus memuat aturan untuk setiap opsi pada model MATRIX. Untuk model MANUAL, gunakan alokasi dimensi agar skor item masuk ke dimensi yang benar.</div>
                                <button class="btn btn-cbt-primary mt-3" type="submit">Simpan Item ke Versi</button>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="col-12">
                    <section class="manager-section-card">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Norma Versi</h2>
                            <form id="psychNormForm" class="row g-2">
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormDimension">Dimensi</label><select class="form-select" id="psychNormDimension"><option value="">Total</option></select></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormGroup">Kelompok Norma</label><input class="form-control" id="psychNormGroup"></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormMin">Skor Minimum</label><input class="form-control" id="psychNormMin" type="number" step="0.01"></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormMax">Skor Maksimum</label><input class="form-control" id="psychNormMax" type="number" step="0.01"></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormCategory">Kategori</label><input class="form-control" id="psychNormCategory" required></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormOrder">Urutan</label><input class="form-control" id="psychNormOrder" type="number" min="0" value="1"></div>
                                <div class="col-12"><label class="cbt-form-label" for="psychNormInterpretation">Interpretasi</label><textarea class="form-control" id="psychNormInterpretation" rows="2"></textarea></div>
                                <div class="col-12"><button class="btn btn-outline-primary" type="submit">Tambah Norma</button></div>
                            </form>
                        </div>
                    </section>
                </div>
            </div>

            <section class="manager-section-card mt-3">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Struktur Versi Terpilih</h2>
                    <div id="psychVersionDetail" class="small text-secondary">Pilih versi instrumen untuk melihat struktur.</div>
                </div>
            </section>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('pageScripts') ?>
<script src="<?= base_url('assets/js/manager-psychology-instruments.js') ?>" defer></script>
<?= $this->endSection() ?>
