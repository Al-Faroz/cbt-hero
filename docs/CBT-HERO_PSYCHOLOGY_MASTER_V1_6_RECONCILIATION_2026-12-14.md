# CBT-HERO — Rekonsiliasi Master Document v1.6: Tes Psikologi V1

**Tanggal audit:** 14 Desember 2026  
**Repository:** `Al-Faroz/cbt-hero`  
**Baseline:** `main` pada `af3af0d3cd6b1446fd0e17c2de44c10364754b95`  
**Acuan tertinggi:** `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6  
**Acuan turunan:** `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
**Status:** SOURCE RECONCILIATION COMPLETE — IMPLEMENTATION GAPS RECORDED; FULL ACCEPTANCE NOT YET PASS

---

## 1. Tujuan dan aturan otoritas

Audit ini mengunci satu peta requirement Tes Psikologi V1 terhadap source `main`. Master Document v1.6 tetap menjadi **single source of truth**. Dokumen authoring adalah acuan turunan normatif dan tidak boleh mengubah kontrak runtime, scoring, Preparation, Answer Sync, finalisasi, atau official result pointer.

Urutan otoritas yang dipakai:

1. `CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6.
2. `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md` untuk rincian authoring, DOCX, matriks, staging, dan penerimaan operator.
3. Kontrak domain pada source/service dan acceptance test yang tidak bertentangan dengan dua dokumen di atas.
4. Poster, UI, contoh, dan catatan audit sebagai bukti implementasi/status; bukan requirement baru.

Dokumen `CBT-HERO_DOC_SYNC_AUDIT_2026-09-29.md` adalah snapshot historis. Pernyataan lama bahwa Psikologi belum tersedia tidak boleh dipakai sebagai status terkini setelah Batch 5F–5J dan authoring wizard terintegrasi.

## 2. Baseline source yang diperiksa

Commit `main` saat audit: `af3af0d3cd6b1446fd0e17c2de44c10364754b95`.

Source utama yang diperiksa:

- `app/Services/PsychologyInstrumentService.php`
- `app/Services/PsychologyImportService.php`
- `app/Services/PsychologyAnswerService.php`
- `app/Services/PsychologyScoringService.php`
- `app/Services/PsychologyPreparationService.php`
- `app/Services/PsychologyResultService.php`
- `app/Controllers/Api/Manager/Psychology/PsychologyInstrumentController.php`
- `app/Controllers/Api/Manager/Psychology/PsychologyImportController.php`
- `app/Config/Routes.php`
- `app/Views/manager/psychology/instruments.php`
- `app/Views/manager/psychology/guide-poster.php`
- `assets/js/manager-psychology-instruments.js`
- `tests/unit/Batch5hAuthoringContractTest.php`
- `tests/unit/PsychologyImportContractTest.php`
- `tests/unit/PsychologyReportExportContractTest.php`
- `docs/CBT-HERO_PHASE_5F_PSYCHOLOGY_ACCEPTANCE.md`
- audit integrasi dan scoring Psikologi tanggal 1 Desember 2026.

Pemeriksaan ini adalah review source dan dokumen GitHub. Ini **bukan** eksekusi aplikasi lokal, bukan pengujian HTTP/browser, dan bukan operator acceptance.

## 3. Matriks rekonsiliasi requirement

| ID | Requirement normatif | Bukti source saat ini | Status source |
|---|---|---|---|
| A-01 | Psikologi memakai core CBT yang sama, tetapi item/scoring/instrumen/result terpisah. (Master §39) | Psychology Preparation, Answer, Scoring, Result services; dispatch runtime domain Psikologi. | SOURCE ALIGNED |
| A-02 | Scope V1: Kepribadian, Minat, Sikap, Motivasi, Gaya dan Kebiasaan Belajar; bukan Workstyle. (Master §39.1) | Enum kategori di `PsychologyInstrumentService`, label UI dan poster. | SOURCE ALIGNED |
| A-03 | Item V1: Likert, Forced Choice, SELECT_ONE, MOST_LEAST; Forced Choice satu pilihan; MOST_LEAST dua pilihan berbeda. (Master §39.2) | Section response mode, editor, renderer, `PsychologyAnswerService`, dan acceptance 5F. | SOURCE ALIGNED |
| A-04 | Payload MOST_LEAST `{most, least}`; option key valid/berbeda; role MOST/LEAST/IGNORE; LEAST negatif dijumlahkan langsung, tanpa komplemen/clamp. (Master §39.2.1) | `PsychologyAnswerService` dan `PsychologyScoringService::scoreMostLeastSnapshot`; Batch 5J contract tests. | SOURCE ALIGNED |
| A-05 | MATRIX dan MANUAL; nilai matriks keputusan penyusun; tidak ada inferensi skor dari teks/kategori. (Master §39.3; Authoring §5) | Model validation, score-map editor, DOCX Pedoman Skor, dan preflight. | SOURCE ALIGNED |
| A-06 | Dimensi, normal/reverse scoring sesuai batas tipe, norma, kategori, interpretasi, profil. (Master §39.3) | Version dimension snapshot, scoring config, norm service, dimension result snapshot. | SOURCE ALIGNED; runtime acceptance lanjut |
| A-07 | Word DOCX satu-satunya template/import Psikologi V1; Excel akademik tetap; Excel laporan hasil tidak dilarang. (Master §15.3; Authoring §3) | `PsychologyImportController::template` menolak format selain DOCX; generator template per versi; route Excel akademik terpisah; ekspor hasil XLSX terpisah. | SOURCE ALIGNED |
| A-08 | Wizard identitas, bagian, dimensi, scoring, ringkasan; versi DRAFT/unlocked; planned count total maksimal 200. (Authoring §4) | UI empat kelompok langkah (Identitas, Struktur, Butir & Penskoran, Template Word & Impor); service menyimpan planned count dan membatasi total 200. Poster menjelaskan tujuan/kegunaan ditulis pada Catatan/Keterangan instrumen. | SOURCE ALIGNED; usability belum diuji |
| A-09 | DOCX dinamis dari versi DRAFT dan struktur aktual; MATRIX punya tabel pedoman skor, MANUAL tidak; jumlah blok sesuai planned count. (Authoring §5–6) | `templateForVersion` membaca versi, section, dimension, response mode, scoring model, dan planned count; generator membedakan MATRIX/MANUAL. | SOURCE ALIGNED |
| A-10 | Upload → staging → validasi → preview → exclude/include → commit eksplisit dan transaksional. (Authoring §7) | `PsychologyImportService` menyediakan upload, validate, job detail, exclude/include, dan commit; route/controller terpisah. | SOURCE ALIGNED; perlu runtime failure-path |
| A-11 | Validasi DOCX, versi, section, planned count, opsi, dimensi, matriks, reverse, MOST_LEAST, MANUAL, sanitizer/media. (Authoring §7) | Import validator memeriksa tipe, opsi, matriks/role, dimensi, reverse, dan model; staging menyimpan hasil validasi. | SOURCE ALIGNED; parity lintas jalur perlu diperkuat |
| A-12 | Word dan Manual Editor memakai normalized contract, response/scoring validation, dimension mapping, reverse guard, shared renderer. (Master §15.3; Authoring §3.2 dan §8) | PR #39 memakai `PsychologyItemContractValidator` bersama untuk create/revise Manual Editor dan DOCX import; PR #40 memakai validator yang sama pada Preflight publikasi. | SOURCE ALIGNED; browser/operator acceptance Tahap G |
| A-13 | Gambar DOCX dibatasi pada Pernyataan, dengan batas jumlah/ukuran dan sanitasi. (Authoring §6–7) | Import menolak gambar di kolom selain Pernyataan; ekstraksi dibatasi 20 gambar, 5 MB/gambar, 10 MB total; poster menyampaikan batas. | SOURCE ALIGNED |
| A-14 | Perubahan authoring hanya pada DRAFT/unlocked; versi yang telah digunakan Preparation immutable. (Master §15.3; Authoring §8 dan §10) | Service memakai row lock dan menolak perubahan saat status bukan DRAFT/locked; fingerprint diperbarui pada perubahan draft. | SOURCE ALIGNED |
| A-15 | Preparation membekukan versi, fingerprint, struktur, populasi; runtime tidak boleh bergantung pada draft yang berubah. (Master §39 dan §39.3) | `PsychologyPreparationService` menyimpan assignment/version/population snapshots dan memeriksa target/replacement. | SOURCE ALIGNED; race acceptance tetap diperlukan |
| A-16 | Answer Sync memvalidasi payload/ownership/revision; scoring server-side; Answer Sync dan Result Snapshot konsisten. (Master §39.2.1 dan security/API contracts) | `PsychologyAnswerService`, `PsychologyScoringService`, serta shared Attempt/Answer Sync services; focused 5F/5J tests. | SOURCE ALIGNED; full browser E2E deferred |
| A-17 | Norma hanya dipakai untuk population key yang cocok; tidak mengarang norma/interpretasi. (Master §39.3 dan Authoring §5.7) | Preparation membekukan population key; scoring memakai exact population key dan menyimpan status bila tidak cocok. | SOURCE ALIGNED |
| A-18 | Hasil Psikologi tidak ditampilkan ke peserta dan tidak masuk Public Live Scoring. (Master §39.4) | Hasil dikelola pada manager result domain; acceptance 5F dan route manager. | SOURCE ALIGNED; perlu negative HTTP test peserta |
| A-19 | Hasil/report dapat memuat dimensi, normalisasi, norma, profil, response detail, Excel, PDF, individual PDF. (Master §39.5) | Official pointer menjadi sumber index/export; CSV, XLSX, print view jadwal dan individu, snapshot dimensi/norma/profil tersedia. PR #40 memperbaiki deskripsi audit format. | SOURCE ALIGNED untuk print-to-PDF browser; uji browser/A4 Tahap G belum dilakukan; tidak ada klaim PDF server-side |
| A-20 | Akses hasil, response detail, scoring, export, dan audit dipisah sesuai permission. (Master §2; security/API contract) | Route manager memakai filter permission terpisah untuk results.view, responses.view, scoring.manage, results.export, audit.view; index menyembunyikan identitas/snapshot untuk role tanpa response view. | SOURCE ALIGNED; pengujian role matrix HTTP Tahap G |

## 4. Gap dan temuan yang harus ditindaklanjuti

### G-01 — Parity validator Word dan Manual Editor (DITUTUP SOURCE-LEVEL PR #39/#40)

**Temuan:** `PsychologyInstrumentService` menangani create/revise item, sedangkan `PsychologyImportService` mempunyai validator staging sendiri. Keduanya memeriksa kontrak yang beririsan, tetapi source review belum membuktikan seluruh kombinasi invalid payload menghasilkan keputusan identik.

**Hasil PR #39/#40:** shared validator dipakai pada create/revise, import validation, dan publication preflight. Unit + MariaDB negative tests menutup gap source-level ini. Browser/operator acceptance tetap Tahap G.
- Buat satu matriks fixture valid/invalid untuk item type, response mode, options, dimension map, scoring tuples, duplicate tuples, reverse scoring, MOST_LEAST, nilai negatif, dan Max Point.
- Jalankan fixture yang sama melalui Manual Editor dan DOCX staging/commit.
- Bila hasil berbeda, satukan domain validation tanpa mengubah kontrak Master.
- Tambahkan regression test untuk create, revise, import validate, dan commit.

### G-02 — Deskripsi audit ekspor selalu menyebut CSV (DITUTUP PR #40)

**Temuan:** `PsychologyResultService::exportCsv(int $jadwalId, array $actor, string $format = 'CSV')` menerima format dan menyimpan `format` pada metadata audit, tetapi deskripsi aktivitas yang dikirim ke `AuditService` tetap berbunyi “Export CSV hasil psikologi” saat dipanggil dari XLSX maupun PDF/print.

**Hasil PR #40:** audit description membedakan CSV, XLSX, dan PRINT; unit test memverifikasi label. Tidak ada perubahan official pointer.
- Ubah deskripsi audit agar mengikuti format aktual (CSV, XLSX, atau PRINT/PDF).
- Pertahankan event key yang stabil bila diperlukan untuk kompatibilitas.
- Tambahkan test bahwa metadata dan deskripsi audit sesuai format.
- Jangan mengubah sumber data official pointer.

### G-03 — PDF belum terbukti sebagai file PDF hasil end-to-end (ACCEPTANCE BROWSER TAHAP G)

**Temuan:** Route jadwal dan individu menghasilkan halaman HTML yang menyediakan browser print / “Simpan PDF”. Ini merupakan print view, bukan bukti server menghasilkan berkas PDF.

**Tindak lanjut Tahap E/F:**
- Uji cetak browser pada Chrome/Edge, ukuran A4, tabel panjang, pemisahan halaman, dan data kosong.
- Jika requirement penerimaan meminta file PDF unduhan langsung, implementasikan generator PDF setelah keputusan dependensi; jangan menyebut print view sebagai PDF server-side.

### G-04 — Parity media Manual Editor vs Word harus dijelaskan, bukan disamakan secara keliru

**Temuan:** DOCX import membatasi gambar ke area Pernyataan sesuai Authoring §6. Manual Editor saat ini juga menyediakan target gambar pada opsi. Ini bukan otomatis pelanggaran: batas tersebut tertulis untuk DOCX. Namun panduan harus tetap membedakan batas Word dan kemampuan editor manual agar operator tidak salah mengira keduanya identik dalam penempatan media.

**Tindak lanjut Tahap B/E:**
- Pastikan poster/panduan menyebut bahwa gambar di DOCX hanya pada Pernyataan.
- Pastikan media option dari Manual Editor melewati sanitizer, ownership, revision binding, manifest, dan cleanup.
- Uji renderer yang sama pada preview, Preparation, dan participant runtime.

### G-05 — Full acceptance browser/HTTP/operator belum PASS (TAHAP G)

**Temuan:** Dokumen Phase 5F mencatat focused PASS untuk PHP 8.2/8.3, JavaScript syntax, PHPUnit, dan MariaDB 10.4, tetapi secara eksplisit menunda full HTTP/browser/mobile dan operational acceptance. Audit integrasi tanggal 1 Desember adalah bukti historis, bukan pengganti pengujian setelah source authoring/report terbaru.

**Tindak lanjut Tahap F/G:**
- Jalankan pengujian HTTP dengan role Admin, Operator, dan Peserta.
- Jalankan browser end-to-end dari wizard → DOCX → staging → commit → preflight → publish → Preparation → START → Answer Sync → finish → scoring/finalization → report.
- Uji Android viewport dan desktop manager.
- Lakukan skenario operator/guru dari Authoring §12 dan catat waktu, koreksi, error, serta titik kebingungan.
- Pisahkan hasil source review, syntax, targeted runtime, operator acceptance, dan full E2E.

## 5. Keputusan rekonsiliasi

1. **Master Document v1.6 dipertahankan tanpa perubahan requirement.** Source utama yang diperiksa tidak menunjukkan alasan untuk mengubah keputusan bisnis Master.
2. **MOST_LEAST mengikuti Master §39.2.1 dan Batch 5J:** nilai LEAST boleh negatif dan dijumlahkan langsung; tidak ada komplemen, clamp, atau substitusi role.
3. **Excel import Psikologi tetap di luar V1.** Penolakan endpoint format non-DOCX harus dipertahankan; Excel akademik dan ekspor Excel hasil Psikologi tetap sah.
4. **Tujuan/kegunaan instrumen ditulis pada Catatan/Keterangan**, sebagaimana dijelaskan poster panduan; tidak perlu menambah field baru hanya untuk mengulang fungsi yang sudah ditetapkan.
5. **Empat tombol langkah UI adalah pengelompokan workflow**, bukan pengurangan tahapan normatif authoring. Urutan logis identitas → struktur/dimensi → butir/scoring → template/import tetap dipertahankan.
6. Temuan G-01 sampai G-05 dibawa ke tahap implementasi/penerimaan terkait. Tidak ada perubahan runtime atau schema pada Tahap A.

## 6. Peta kerja setelah Tahap A

| Tahap | Fokus | Hasil yang harus ditutup |
|---|---|---|
| B | Wizard identitas/struktur/dimensi/scoring/ringkasan | G-04 panduan media; usability wizard |
| C | Generator DOCX MATRIX/MANUAL | Template aktual, jumlah blok, rich text, RTL, matriks |
| D | Parser, staging, preview, exclude/include, commit | G-01 validator parity dan failure-path |
| E | Manual Editor parity + hasil/report | G-01, G-02, G-03, G-04 |
| F | Preflight, Preparation, runtime, hasil, permission | G-05 HTTP/runtime/race/security |
| G | Acceptance operator/guru dan full E2E | Semua skenario Authoring §12 dan Master §39 |

Tidak boleh membuat PR paralel untuk pekerjaan yang sama. Setiap tahap dimulai dari `main` terbaru setelah tahap sebelumnya direkonsiliasi dan diterima.

## 7. Kriteria selesai Tahap A

- [x] Master Document v1.6 dibaca sebagai otoritas tertinggi.
- [x] Dokumen turunan Authoring diperiksa terhadap Master.
- [x] Source authoring/import/scoring/runtime/result/route/UI/test dipetakan.
- [x] Perbedaan requirement dan implementasi dipisahkan dari status pengujian.
- [x] Gap implementasi dan acceptance dicatat dengan tahap tindak lanjut.
- [x] Tidak ada requirement baru yang ditambahkan dan tidak ada kontrak Master yang diubah.
- [ ] Tahap B–G belum dikerjakan oleh dokumen ini.

---

**Kesimpulan:** Tahap A selesai pada tingkat rekonsiliasi dokumen dan source map. Baseline requirement Tes Psikologi V1 konsisten; beberapa gap implementasi/penerimaan tetap terbuka. Karena full HTTP/browser/mobile/operator acceptance belum dijalankan, status penerimaan Tes Psikologi V1 secara keseluruhan tetap **NOT YET PASS**.
