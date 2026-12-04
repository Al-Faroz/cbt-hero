<?= $this->extend('manager/layouts/main') ?>
<?= $this->section('content') ?>
<section class="manager-page-header">
    <div>
        <div class="manager-page-kicker">Master Ujian</div>
        <h1 class="manager-page-title">Instrumen Psikologi</h1>
        <p class="manager-page-description">Kelola instrumen, bagian, dimensi, butir, penskoran, dan norma. Versi yang sudah digunakan dalam Preparation tidak dapat diubah.</p>
    </div>
</section>

<div class="manager-section-card mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-semibold">Panduan Penyusunan Instrumen Psikologi</div>
            <div class="small text-secondary">Susun identitas, bagian, dimensi, dan penskoran secara bertahap sebelum menyiapkan butir.</div>
        </div>
        <a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" href="<?= esc(base_url('manager/master-ujian/psikologi/panduan'), 'attr') ?>">Buka Poster Panduan A4</a>
    </div>
</div>

<div id="psychInstrumentApp" data-api="<?= esc(base_url('manager/api/psychology'), 'attr') ?>">
    <div class="row g-3">
        <div class="col-xl-4">
            <section class="manager-section-card h-100">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Kegiatan Psikologi</h2>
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
                            <option value="">Pilih kategori</option>
                            <option value="KEPRIBADIAN">Kepribadian</option>
                            <option value="MINAT">Minat</option>
                            <option value="SIKAP">Sikap</option>
                            <option value="MOTIVASI">Motivasi</option>
                            <option value="GAYA_KEBIASAAN_BELAJAR">Gaya dan Kebiasaan Belajar</option>
                        </select>
                        <label class="cbt-form-label" for="psychPurpose">Tujuan / Kegunaan Instrumen</label>
                        <textarea class="form-control mb-2" id="psychPurpose" rows="2" maxlength="2000" required placeholder="Jelaskan tujuan pengukuran instrumen ini."></textarea>
                        <label class="cbt-form-label" for="psychScoringModel">Model Penskoran</label>
                        <select class="form-select mb-2" id="psychScoringModel">
                            <option value="MATRIX">Matriks — pilihan respons dinilai otomatis, isian dinilai manual</option>
                            <option value="MANUAL">Manual — semua butir dinilai manual</option>
                        </select>
                        <label class="cbt-form-label" for="psychNotes">Catatan</label>
                        <textarea class="form-control mb-3" id="psychNotes" rows="2"></textarea>
                        <button class="btn btn-cbt-primary w-100" type="submit">Buat Instrumen</button>
                    </form>
                </div>
                <div class="border-top card-body">
                    <h2 class="fs-6 mb-2">Daftar Instrumen</h2>
                    <div id="psychInstrumentList" class="d-grid gap-2">
                        <span class="text-secondary small">Pilih Kegiatan Psikologi.</span>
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

            <section class="manager-section-card mb-3" id="psychImportPanel">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <h2 class="fs-6 mb-1">Impor Butir Instrumen</h2>
                            <p class="small text-secondary mb-2">Impor hanya ke versi DRAFT. Bagian instrumen dan dimensi harus sudah tersedia. Atur jumlah butir pada setiap bagian agar Template Word menyiapkan blok sesuai kebutuhan. Gunakan Template Word untuk pengisian yang lebih mudah dibaca; data penskoran tetap diperiksa pada tahap pratinjau.</p>
                            <details class="small mb-2">
                                <summary>Detail teknis format Excel</summary>
                                <div class="mt-2"><code>options_json</code>: <code>[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]</code></div>
                                <div><code>score_map_json</code>: <code>[{"option_key":"A","dimension_id":1,"points":0,"response_role":"SELECT"},{"option_key":"B","dimension_id":1,"points":1,"response_role":"SELECT"}]</code></div>
                                <div><code>dimension_map_json</code>: <code>[{"dimension_id":1,"weight_percent":100}]</code></div>
                                <div class="text-secondary mt-1">Catatan: Template Excel saat ini masih menggunakan format teknis. Template Word disiapkan dengan susunan isian yang lebih mudah dipahami. Bagian dan dimensi harus sudah tersedia pada versi yang dipilih.</div>
                            </details>
                            <div class="small d-flex flex-wrap gap-3">
                                <a id="psychExcelTemplateLink" class="disabled" aria-disabled="true" href="#">Template Excel (lengkapi Bagian & Dimensi)</a>
                                <a id="psychWordTemplateLink" class="disabled" aria-disabled="true" href="#">Template Word (pilih versi DRAFT)</a>
                            </div>
                        </div>
                        <span class="badge text-bg-warning">Maks. 200 butir / 5 MB</span>
                    </div>
                    <form id="psychImportForm" class="row g-2 align-items-end mt-2">
                        <div class="col-md-8">
                            <label class="cbt-form-label" for="psychImportFile">File Excel / Word</label>
                            <input class="form-control" type="file" id="psychImportFile" accept=".xlsx,.docx" required>
                        </div>
                        <div class="col-md-4">
                            <button class="btn btn-outline-primary w-100" type="submit" id="psychImportUpload" disabled>Unggah & Validasi</button>
                        </div>
                    </form>
                    <div id="psychImportFeedback" class="small mt-2" role="status" aria-live="polite"></div>
                    <div id="psychImportPreview" class="mt-3"></div>
                </div>
            </section>

            <section class="manager-section-card mb-3" id="psychAuthoringWizard">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h2 class="fs-6 mb-1">Penyusunan Instrumen — Wizard</h2>
                            <div class="small text-secondary">Ikuti tahap secara berurutan. Data tersimpan pada versi DRAFT yang dipilih.</div>
                        </div>
                        <span class="badge text-bg-info" id="psychWizardProgress">Tahap 1 dari 4</span>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Tahap penyusunan instrumen">
                        <button type="button" class="btn btn-primary btn-sm" data-psych-wizard="1">1. Bagian</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-psych-wizard="2">2. Dimensi</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-psych-wizard="3">3. Penskoran</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-psych-wizard="4">4. Ringkasan</button>
                    </div>
                    <div class="small text-secondary mb-2" id="psychWizardHint">Tentukan bagian, cara menjawab, petunjuk, dan jumlah butir yang direncanakan.</div>
                    <div id="psychWizardSummary" class="d-none"></div>
                </div>
            </section>
            <div class="row g-3" id="psychAuthoringSetup">
                <div class="col-lg-6" id="psychWizardSections">
                    <section class="manager-section-card h-100">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Tahap 1 — Bagian Instrumen</h2>
                            <form id="psychSectionForm">
                                <label class="cbt-form-label" for="psychSectionKey">Kode Bagian</label>
                                <input class="form-control mb-2" id="psychSectionKey" placeholder="OBJEKTIF_1" required>
                                <label class="cbt-form-label" for="psychSectionName">Nama Bagian</label>
                                <input class="form-control mb-2" id="psychSectionName" required>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="cbt-form-label" for="psychSectionType">Jenis Bagian</label>
                                        <select class="form-select" id="psychSectionType">
                                            <option value="OBJECTIVE">Pilihan Respons</option>
                                            <option value="WRITTEN">Isian / Uraian</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="cbt-form-label" for="psychResponseMode">Cara Menjawab</label>
                                        <select class="form-select" id="psychResponseMode">
                                            <option value="SINGLE_CHOICE">Pilih satu</option>
                                            <option value="MULTIPLE_CHOICE">Pilih lebih dari satu</option>
                                            <option value="TEXT">Isian teks</option>
                                        </select>
                                    </div>
                                </div>
                                <label class="cbt-form-label mt-2" for="psychSectionPlannedCount">Jumlah Butir yang Direncanakan</label>
                                <input class="form-control mb-1" type="number" min="1" max="200" value="5" id="psychSectionPlannedCount" required>
                                <div class="form-text mb-2">Jumlah ini menentukan banyak blok isian pada Template Word. Total seluruh bagian maksimal 200 butir per file impor.</div>
                                <label class="cbt-form-label mt-2" for="psychSectionOrder">Urutan Bagian</label>
                                <input class="form-control mb-2" type="number" min="0" value="1" id="psychSectionOrder">
                                <label class="cbt-form-label" for="psychSectionInstructions">Petunjuk Bagian</label>
                                <textarea class="form-control mb-3" id="psychSectionInstructions" rows="3"></textarea>
                                <button class="btn btn-outline-primary w-100" type="submit">Tambah Bagian</button>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="col-lg-6">
                    <section class="manager-section-card h-100">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Dimensi Pengukuran</h2>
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
                            <h2 class="fs-6 mb-3">Butir Instrumen Baru</h2>
                            <form id="psychItemForm">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemSection">Bagian</label>
                                        <select class="form-select" id="psychItemSection" required><option value="">Buat bagian dahulu</option></select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemKey">Kode Butir</label>
                                        <input class="form-control" id="psychItemKey" placeholder="ITEM_001" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemType">Format Butir</label>
                                        <select class="form-select" id="psychItemType" required>
                                            <option value="SINGLE_CHOICE">Pilihan Tunggal</option>
                                            <option value="MULTIPLE_CHOICE">Pilih Lebih dari Satu</option>
                                            <option value="LIKERT">Likert</option>
                                            <option value="FORCED_CHOICE">Forced-Choice</option>
                                            <option value="SELECT_ONE">Pilih Satu</option>
                                            <option value="MOST_LEAST">Sesuai / Tidak Sesuai</option>
                                            <option value="TEXT">Isian</option>
                                        </select>
                                        <div class="form-text" id="psychItemTypeHelp">Pilih format butir sesuai cara peserta memberikan respons.</div>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="cbt-form-label" for="psychItemOrder">Urutan</label>
                                        <input class="form-control" id="psychItemOrder" type="number" min="1" value="1" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="cbt-form-label" for="psychItemMaxPoint">Skor Maksimum</label>
                                        <input class="form-control" id="psychItemMaxPoint" type="number" min="0" step="0.01" value="1" required>
                                    </div>
                                </div>
                                <label class="cbt-form-label mt-2" for="psychItemContent">Pernyataan / Pertanyaan</label>
                                <textarea class="form-control mb-2" id="psychItemContent" rows="3" required></textarea>
                                <div class="small text-secondary mb-2">Pratinjau gambar pada pernyataan / pertanyaan</div>
                                <div id="psychQuestionMediaPreview" class="d-flex flex-wrap gap-2 mb-2" aria-live="polite"><span class="small text-secondary">Belum ada gambar pada konten soal.</span></div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <input class="form-control form-control-sm" type="file" id="psychItemMedia" accept="image/jpeg,image/png,image/webp" style="max-width:260px">
                                    <input class="form-control form-control-sm" id="psychMediaOptionKey" placeholder="Kode opsi (kosong = konten item)" style="max-width:190px">
                                    <button class="btn btn-outline-secondary btn-sm" type="button" id="psychUploadMedia">Unggah & Sisipkan Gambar</button>
                                    <span class="small text-secondary" id="psychMediaFeedback">Isi kode opsi sesuai option_key untuk menyisipkan gambar ke opsi. JPG/PNG/WebP maks. 10 MB.</span>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold">Pilihan Respons</div>
                                            <div class="small text-secondary">Tambahkan opsi dan isi kontennya tanpa menulis JSON.</div>
                                        </div>
                                        <button class="btn btn-outline-primary btn-sm" type="button" id="psychAddOption">Tambah Pilihan</button>
                                    </div>
                                    <div id="psychOptionEditor" class="d-grid gap-2"></div>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="fw-semibold mb-1">Editor Matriks Skor</div>
                                    <div class="small text-secondary mb-2">Atur skor setiap pilihan pada dimensi yang tersedia. Tabel akan mengikuti pilihan respons dan dimensi versi terpilih.</div>
                                    <div id="psychScoreEditor" class="d-grid gap-2"></div>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="fw-semibold mb-1">Alokasi Dimensi Butir</div>
                                    <div class="small text-secondary mb-2">Opsional untuk pembagian skor item manual. Total bobot harus 100%.</div>
                                    <div id="psychDimensionMapEditor" class="row g-2"></div>
                                </div>
                                <textarea class="d-none" id="psychItemOptions">[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]</textarea>
                                <textarea class="d-none" id="psychItemScoreMap">[]</textarea>
                                <textarea class="d-none" id="psychItemDimensionMap">[]</textarea>
                                <div class="row g-2 mt-2">
                                    <div class="col-md-4">
                                        <label class="cbt-form-label" for="psychItemReverseScoring">Pembalikan Skor (Reverse Scoring)</label>
                                        <select class="form-select" id="psychItemReverseScoring">
                                            <option value="0">Tidak</option>
                                            <option value="1">Ya</option>
                                        </select>
                                    </div>
                                    <div class="col-md-8">
                                        <label class="cbt-form-label" for="psychRevisionNote">Catatan Revisi (opsional)</label>
                                        <input class="form-control" id="psychRevisionNote" maxlength="500" placeholder="Alasan perubahan item">
                                    </div>
                                </div>
                                <div class="form-text mt-2">Untuk bagian isian/uraian, pilihan respons dan matriks skor tidak digunakan. Setiap perubahan butir disimpan sebagai revisi baru; riwayat sebelumnya tetap dipertahankan.</div>
                                <button class="btn btn-cbt-primary mt-3" type="submit">Simpan Butir ke Versi</button>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="col-12">
                    <section class="manager-section-card">
                        <div class="card-body">
                            <h2 class="fs-6 mb-2">Normalisasi Skor</h2>
                            <p class="small text-secondary">Normalisasi opsional dan terpisah dari norma kategori. PERCENT_OF_MAX mengubah skor mentah menjadi skala 0–100 berdasarkan maksimum teoritis instrumen/dimensi.</p>
                            <form id="psychScoringConfigForm" class="row g-2 align-items-end">
                                <div class="col-md-6">
                                    <label class="cbt-form-label" for="psychNormalizationFormula">Formula</label>
                                    <select class="form-select" id="psychNormalizationFormula">
                                        <option value="">Tidak digunakan</option>
                                        <option value="PERCENT_OF_MAX">Persentase dari skor maksimum (0–100)</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <button class="btn btn-outline-primary" type="submit" id="psychSaveScoringConfig">Simpan Kebijakan Penskoran</button>
                                </div>
                            </form>
                            <div class="small text-secondary mt-2">Kebijakan tersimpan pada versi instrumen dan menjadi bagian fingerprint. Hanya dapat diubah selama versi DRAFT dan belum terkunci.</div>
                        </div>
                    </section>
                </div>
                <div class="col-12">
                    <section class="manager-section-card">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Norma Instrumen</h2>
                            <p class="small text-secondary">Gunakan kunci populasi yang konsisten (huruf/angka/titik/garis bawah). Kosong berarti norma umum. Hasil hanya memakai norma dengan kunci populasi yang sama persis; tidak ada fallback otomatis ke norma umum.</p>
                            <form id="psychNormForm" class="row g-2">
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormDimension">Dimensi</label><select class="form-select" id="psychNormDimension"><option value="">Total</option></select></div>
                                <div class="col-md-2"><label class="cbt-form-label" for="psychNormGroup">Kunci Populasi</label><input class="form-control" id="psychNormGroup" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,63}" placeholder="MISAL: KELAS_7"></div>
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
            <section class="manager-section-card mt-3" id="psychWizardItems">
                <div class="card-body">
                    <h2 class="fs-6 mb-2">Penyusunan Butir dan Impor Word</h2>
                    <p class="small text-secondary mb-0">Setelah struktur Bagian, Dimensi, dan penskoran siap, lanjutkan penyusunan butir melalui Editor Manual atau Template Word.</p>
                </div>
            </section>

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
