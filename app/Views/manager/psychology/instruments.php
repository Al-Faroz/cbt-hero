<?= $this->extend('manager/layouts/main') ?>
<?= $this->section('content') ?>
<section class="manager-page-header">
    <div>
        <div class="manager-page-kicker">Master Ujian</div>
        <h1 class="manager-page-title">Instrumen Psikologis</h1>
        <p class="manager-page-description">Kelola versi instrumen, Bagian objektif/isian, dimensi, butir, aturan penskoran, dan norma. Versi yang sudah dipakai Preparation tidak dapat diubah.</p>
        <a class="btn btn-outline-primary btn-sm mt-2" href="<?= esc(base_url('manager/master-ujian/psikologi/panduan'), 'attr') ?>" target="_blank" rel="noopener">Poster Panduan A4</a>
    </div>
</section>

<div id="psychInstrumentApp" data-api="<?= esc(base_url('manager/api/psychology'), 'attr') ?>">
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Alur penyusunan instrumen Psikologi">
        <button class="btn btn-primary btn-sm" type="button" data-psych-step-target="identity" aria-current="step">1. Identitas</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="sections">2. Bagian</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="dimensions">3. Dimensi</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="scoring">4. Penskoran</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="summary">5. Ringkasan</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="template">6. Template Word</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="import">7. Isi & Impor Butir</button>
        <button class="btn btn-outline-primary btn-sm" type="button" data-psych-step-target="preflight">8. Preflight & Publikasi</button>
    </nav>
    <p class="small text-secondary mb-3">Ikuti delapan tahap penyusunan. Gunakan navigasi untuk kembali ke tahap sebelumnya tanpa menghapus data yang sudah tersimpan.</p>
    <div class="row g-3">
        <div class="col-xl-4" data-psych-step-identity-column data-psych-step-panel="identity">
            <section class="manager-section-card h-100" id="psychIdentityPanel" data-psych-step-panel="identity">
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
                            <option value="">Pilih kategori instrumen...</option>
                            <option value="PERSONALITY">Kepribadian</option>
                            <option value="INTEREST">Minat</option>
                            <option value="ATTITUDE">Sikap</option>
                            <option value="MOTIVATION">Motivasi</option>
                            <option value="LEARNING_STYLE">Gaya dan Kebiasaan Belajar</option>
                        </select>
                        <label class="cbt-form-label" for="psychNotes">Tujuan/Kegunaan Instrumen</label>
                        <textarea class="form-control mb-1" id="psychNotes" rows="2" aria-describedby="psychNotesHelp" required></textarea>
                        <div class="form-text mb-3" id="psychNotesHelp">Tuliskan tujuan atau kegunaan pengukuran. Keterangan tambahan bersifat opsional dan dapat disertakan di sini.</div>
                        <button class="btn btn-cbt-primary w-100" type="submit" id="psychIdentitySubmit">Buat Instrumen</button>
                    </form>
                    <button class="btn btn-cbt-primary w-100 mt-3" type="button" data-psych-step-target="sections">Lanjut ke Bagian</button>
                </div>
                <div class="border-top card-body">
                    <h2 class="fs-6 mb-2">Daftar Instrumen</h2>
                    <div id="psychInstrumentList" class="d-grid gap-2">
                        <span class="text-secondary small">Pilih Kegiatan Psikologis.</span>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-xl-8" data-psych-step-instrument-column>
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
                        </div>
                    </div>
                    
                </div>
            </section>

            <div class="row g-3" id="psychStructurePanel">
                <div class="col-12" data-psych-step-panel="sections">
                    <section class="manager-section-card h-100">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Bagian Instrumen</h2>
                            <form id="psychSectionForm">
                                <label class="cbt-form-label" for="psychSectionKey">Kode Bagian</label>
                                <input class="form-control mb-2" id="psychSectionKey" placeholder="OBJEKTIF_1" required>
                                <label class="cbt-form-label" for="psychSectionName">Nama Bagian</label>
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
                                <label class="cbt-form-label" for="psychSectionPlannedCount">Jumlah Butir yang Direncanakan</label>
                                <input class="form-control mb-2" type="number" min="1" max="200" value="5" id="psychSectionPlannedCount" required>
                                <label class="cbt-form-label" for="psychSectionInstructions">Petunjuk Pengerjaan</label>
                                <textarea class="form-control mb-3" id="psychSectionInstructions" rows="3"></textarea>
                                <button class="btn btn-outline-primary w-100" type="submit">Tambah Bagian</button>
                            </form>
                            <button class="btn btn-cbt-primary w-100 mt-3" type="button" data-psych-step-target="dimensions">Lanjut ke Dimensi</button>
                        </div>
                    </section>
                </div>
                <div class="col-12" data-psych-step-panel="dimensions">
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
                            <button class="btn btn-cbt-primary w-100 mt-3" type="button" data-psych-step-target="scoring">Lanjut ke Penskoran</button>
                        </div>
                    </section>
                </div>
                </div>

            <div class="row g-3" data-psych-step-panel="scoring">
                <div class="col-12">
                    <section class="manager-section-card" id="psychScoringPanel">
                        <div class="card-body">
                            <h2 class="fs-6 mb-2">Model Penskoran</h2>
                            <p class="small text-secondary mb-2">MATRIX: pilihan respons memiliki nilai pada dimensi sesuai matriks yang ditetapkan penyusun. MANUAL: penilaian dilakukan oleh penilai berwenang sesuai kontrak manual scoring.</p>
                            <form id="psychScoringModelForm" class="row g-2 align-items-end mb-3">
                                <div class="col-md-8">
                                    <label class="cbt-form-label" for="psychScoringModel">Pilih Model</label>
                                    <select class="form-select" id="psychScoringModel" required>
                                        <option value="MATRIX">MATRIX — penskoran berdasarkan matriks</option>
                                        <option value="MANUAL">MANUAL — dinilai penilai berwenang</option>
                                    </select>
                                </div>
                                <div class="col-md-4"><button class="btn btn-outline-primary w-100" type="submit" id="psychSaveScoringModel">Simpan Model</button></div>
                            </form>
                            <div class="small text-secondary mb-3" id="psychScoringModelHelp">Pilih model sebelum mulai menyusun butir.</div>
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
                            <h2 class="fs-6 mb-3">Norma Versi</h2>
                            <p class="small text-secondary">Gunakan kunci populasi yang konsisten (huruf/angka/titik/garis bawah). Kosong berarti norma umum. Penerapan norma tetap mengikuti kecocokan populasi yang dibekukan saat Preparation.</p>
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
                <div class="col-12">
                    <button class="btn btn-cbt-primary" type="button" data-psych-step-target="summary">Lanjut ke Ringkasan</button>
                </div>
            </div>

            <section class="manager-section-card mt-3" data-psych-step-panel="summary">
                <div class="card-body">
                    <h2 class="fs-6 mb-3">Ringkasan Instrumen</h2>
                    <div id="psychVersionDetail" class="small text-secondary">Pilih versi instrumen untuk melihat ringkasan.</div>
                    <button class="btn btn-cbt-primary mt-3" type="button" data-psych-step-target="template">Lanjut ke Template Word</button>
                </div>
            </section>
            <section class="manager-section-card mb-3" id="psychTemplatePanel" data-psych-step-panel="template">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div><h3 class="h6 mb-1">Template Word</h3>
                        <p class="small text-secondary mb-2">Unduh template dari versi DRAFT terpilih. Kerangka mengikuti Bagian, Dimensi, model penskoran, dan jumlah butir yang direncanakan.</p>
                        <a href="#" id="psychDownloadTemplate" aria-disabled="true">Unduh Template Word sesuai Versi</a>
                        <details class="small mt-2"><summary>Panduan pedoman skor dan alokasi dimensi</summary>
                            <p class="mb-1">Pedoman skor: isi tabel pada setiap butir, satu baris untuk setiap kombinasi opsi dan dimensi. Untuk MOST_LEAST gunakan peran MOST, LEAST, atau IGNORE; poin LEAST boleh negatif.</p>
                            <p class="mb-1">Alokasi dimensi: isi bobot pada tabel dimensi yang disediakan. Total bobot seluruh dimensi harus 100%.</p>
                            <p class="mb-0">Gambar pernyataan: JPG/PNG/WebP, maksimal 20 gambar, 5 MB per gambar dan 10 MB total hasil ekstraksi. Batas dokumen Word 5 MB tetap berlaku.</p>
                        </details>
                    </div><span class="badge text-bg-warning">Maks. 200 butir / DOCX 5 MB</span>
                <button class="btn btn-cbt-primary mt-3" type="button" data-psych-step-target="import">Lanjut ke Isi & Impor Butir</button>
                </div>
                </section>
            <div class="row g-3" data-psych-step-panel="import">
                <div class="col-12">
                    <section class="manager-section-card" id="psychItemsPanel">
                        <div class="card-body">
                            <h2 class="fs-6 mb-3">Butir Instrumen Baru</h2>
                            <form id="psychItemForm">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemSection">Bagian</label>
                                        <select class="form-select" id="psychItemSection" required><option value="">Buat Bagian terlebih dahulu</option></select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemKey">Kode Butir (tetap)</label>
                                        <input class="form-control" id="psychItemKey" placeholder="ITEM_001" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="cbt-form-label" for="psychItemType">Tipe Butir</label>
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
                                        <label class="cbt-form-label" for="psychItemMaxPoint">Skor Maksimum</label>
                                        <input class="form-control" id="psychItemMaxPoint" type="number" min="0" step="0.01" value="1" required>
                                    </div>
                                </div>
                                <label class="cbt-form-label mt-2" for="psychItemContent">Pernyataan / Isi Butir</label>
                                <textarea class="form-control mb-2" id="psychItemContent" rows="3" required></textarea>
                                <div class="small text-secondary mb-2">Gambar pada Editor Manual dapat ditempatkan di pernyataan atau pilihan respons. Pada template Word, gambar hanya boleh ditempatkan di area Pernyataan.</div>
                                <div id="psychQuestionMediaPreview" class="d-flex flex-wrap gap-2 mb-2" aria-live="polite"><span class="small text-secondary">Belum ada gambar pada konten soal.</span></div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <input class="form-control form-control-sm" type="file" id="psychItemMedia" accept="image/jpeg,image/png,image/webp" style="max-width:260px">
                                    <input class="form-control form-control-sm" id="psychMediaOptionKey" placeholder="Kode opsi (kosong = konten item)" style="max-width:190px">
                                    <button class="btn btn-outline-secondary btn-sm" type="button" id="psychUploadMedia">Unggah & Sisipkan Gambar</button>
                                    <span class="small text-secondary" id="psychMediaFeedback">Isi kode opsi untuk menempatkan gambar pada pilihan respons. JPG/PNG/WebP maks. 10 MB.</span>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div><div class="fw-semibold">Editor Opsi Respons</div><div class="small text-secondary">Tambahkan opsi dan isi kontennya tanpa menulis JSON.</div></div>
                                        <button class="btn btn-outline-primary btn-sm" type="button" id="psychAddOption">Tambah Opsi</button>
                                    </div>
                                    <div id="psychOptionEditor" class="d-grid gap-2"></div>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="fw-semibold mb-1">Editor Matriks Skor</div>
                                    <div class="small text-secondary mb-2">Sistem hanya menyiapkan kerangka opsi × dimensi. Tentukan sendiri setiap nilai poin dan perannya; tidak ada nilai psikometri yang diisi otomatis.</div>
                                    <div id="psychScoreEditor" class="d-grid gap-2"></div>
                                </div>
                                <div class="border rounded p-3 mt-3">
                                    <div class="fw-semibold mb-1">Alokasi Dimensi Butir</div>
                                    <div class="small text-secondary mb-2">Alokasikan seluruh dimensi tepat satu kali. Total bobot wajib 100% untuk model MATRIX maupun MANUAL.</div>
                                    <div id="psychDimensionMapEditor" class="row g-2"></div>
                                </div>
                                <textarea class="d-none" id="psychItemOptions">[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]</textarea>
                                <textarea class="d-none" id="psychItemScoreMap">[]</textarea>
                                <textarea class="d-none" id="psychItemDimensionMap">[]</textarea>
                                <div class="row g-2 mt-2">
                                    <div class="col-md-4" id="psychReverseScoringField"><label class="cbt-form-label" for="psychItemReverseScoring">Pembalikan Skor (Reverse Scoring)</label><select class="form-select" id="psychItemReverseScoring"><option value="0">Tidak</option><option value="1">Ya</option></select></div>
                                    <div class="col-md-8"><label class="cbt-form-label" for="psychRevisionNote">Catatan Revisi (opsional)</label><input class="form-control" id="psychRevisionNote" maxlength="500" placeholder="Alasan perubahan item"></div>
                                </div>
                                <div class="form-text mt-2">Untuk section tertulis, editor opsi dan matriks dikosongkan otomatis. Revisi item disimpan sebagai revisi baru; revisi lama tetap dipertahankan.</div>
                                <button class="btn btn-cbt-primary mt-3" type="submit">Simpan Butir ke Versi</button>
                            </form>
                        </div>
                    </section>
                </div>
                </div>
            <section class="manager-section-card mb-3" id="psychImportPanel" data-psych-step-panel="import">
                <div class="card-body">
                    <h3 class="h6 mb-1">Impor Butir dari Word</h3>
                    <p class="small text-secondary">Unggah dokumen DOCX. Hasil unggah masuk ke staging, divalidasi, ditinjau, lalu di-commit secara eksplisit.</p>
                    <form id="psychImportForm" class="row g-2 align-items-end mt-2">
                    <div class="col-md-8"><label class="cbt-form-label" for="psychImportFile">Dokumen Word (.docx)</label>
                        <input class="form-control" type="file" id="psychImportFile" accept=".docx" required></div>
                    <div class="col-md-4"><button class="btn btn-outline-primary w-100" type="submit" id="psychImportUpload" disabled>Unggah & Validasi</button></div>
                </form>
                <div id="psychImportFeedback" class="small mt-2" role="status" aria-live="polite"></div>
                <div id="psychImportPreview" class="mt-3"></div>
                    <button class="btn btn-cbt-primary mt-3" type="button" data-psych-step-target="preflight">Lanjut ke Preflight</button>
                </div>
            </section>

                        <section class="manager-section-card mb-3" data-psych-step-panel="preflight">
                <div class="card-body">
                    <h2 class="fs-6 mb-2">Preflight dan Publikasi</h2>
                    <p class="small text-secondary">Jalankan pemeriksaan kelengkapan domain, butir, dimensi, dan penskoran. Versi hanya dapat dipublikasikan setelah seluruh pemeriksaan wajib lulus.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-outline-primary" type="button" id="psychPreflight" disabled>Jalankan Preflight</button>
                        <button class="btn btn-cbt-primary" type="button" id="psychPublish" disabled>Publikasikan Versi</button>
                    </div>
                    <div id="psychPreflightResult" class="small mt-3" aria-live="polite"></div>
                </div>
            </section>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('pageScripts') ?>
<script src="<?= base_url('assets/js/manager-psychology-instruments.js') ?>" defer></script>
<?= $this->endSection() ?>
