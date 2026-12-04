# CBT-HERO — Audit Penerimaan Psikologi terhadap Dokumen Acuan Utama

Tanggal: 4 Desember 2026  
Branch: `feat/batch-5j-psychology-scoring-completion`  
PR: #9 — Batch 5J Psychology Scoring Completion  
Baseline: `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.5

## 1. Tujuan dan batas

Dokumen ini menutup audit penerimaan source-level untuk ruang lingkup Psikologi V1. Dokumen Acuan Utama tetap menjadi single source of truth; audit ini tidak mengubah requirement dan tidak membuka kembali keputusan yang sudah FIX.

Status **SOURCE REVIEW PASS** berarti kontrak dan guard telah ditelusuri pada source. Status tersebut bukan bukti bahwa skenario runtime, browser, transaksi MariaDB, ekspor, atau beban telah lulus.

## 2. Pemetaan terhadap requirement Psikologi V1

| Requirement Dokumen Acuan Utama | Implementasi yang ditinjau | Status source |
|---|---|---|
| Psikologi memakai core CBT yang sama, tetapi item/scoring/result terpisah (39.1) | Jadwal, Preparation, Attempt, Bootstrap, Finish dan scoring memilih domain Psikologi tanpa memakai engine scoring Akademik | PASS |
| Inventory: Personality, Interest/RIASEC-like, Attitude, Motivation, Workstyle (39.1) | Model instrumen generik berbasis dimensi dan konfigurasi; tidak membuat engine khusus di luar scope | PASS |
| Item Likert, Forced Choice, SELECT_ONE, MOST_LEAST (39.2) | Runtime, answer validation, scoring dan import mendukung tipe tersebut; satu instrumen boleh mencampur tipe item | PASS |
| Dimensi, normal/reverse scoring, option-dimension matrix, norms, category, interpretation, profile chart (39.3) | Version-bound dimension/item snapshot, matrix scoring, reverse scoring, population norm key dan result breakdown | PASS |
| Hasil Psikologi tidak ditampilkan kepada peserta dan tidak masuk Public Live Scoring (39.4) | Finish/status response menyembunyikan skor/progres Psikologi; Live Scoring hanya Jadwal Akademik; metadata reverse scoring tidak dikirim ke participant runtime | PASS |
| Laporan sesuai instrumen, termasuk identitas, versi, skor dimensi, normalized score, kategori, interpretasi, profile, response detail sesuai izin, Excel/PDF/individual PDF (39.5) | Result service, permission boundary, detail, aggregate dan CSV telah ditinjau; PDF/Excel penuh tetap perlu uji output | PARTIAL — source/report contract; runtime export pending |
| Tidak mengarang diagnosis/norma yang tidak diberikan instrumen (39.5 dan 50) | Norm/category/interpretation dibaca dari konfigurasi instrumen; normalisasi hanya berjalan bila konfigurasi version-bound tersedia; tidak ada diagnosis otomatis | PASS |
| Checklist penerimaan Psikologi 49.13: Likert, Forced Choice, reverse, matrix, norms, report, no participant result, no public ranking | Seluruh kontrak tersedia pada source; skenario data nyata belum dieksekusi | SOURCE PASS; RUNTIME PENDING |

## 3. Kontrak scoring yang telah ditinjau

- MATRIX SINGLE_CHOICE mendukung skor normal dan reverse per dimensi.
- Item-level reverse scoring direfleksikan terhadap maksimum dimensi; option-level `response_role=REVERSE` diperlakukan sebagai komplemen sesuai kontrak.
- Reverse scoring tidak diterapkan pada MULTIPLE_CHOICE dan kombinasi reverse item + reverse option ditolak.
- `PERCENT_OF_MAX` version-bound bersifat opsional; jika belum dikonfigurasi, status normalisasi tetap `NOT_CONFIGURED`, bukan skor rekaan.
- Norm lookup memakai exact population key; tidak ada fallback norma umum yang berpotensi salah populasi.
- MOST_LEAST memerlukan OBJECTIVE + SINGLE_CHOICE + MATRIX, sedikitnya dua opsi, dan matrix lengkap untuk setiap opsi × dimensi.
- Payload MOST_LEAST adalah pasangan `most` dan `least` yang berbeda. Pasangan parsial dapat tersimpan sebagai draft tetapi tetap unanswered dan bernilai nol; denominator maksimum teoretis tetap dipertahankan. Pilihan Most mendapat skor matrix; Least mendapat komplemen dari maksimum dimensi per sisi.
- Snapshot final dan Answer Sync memakai formula yang sama. Nilai raw dan normalized disimpan/dipresentasikan terpisah.
- Tidak ada asumsi norma, kategori, interpretasi, atau diagnosis yang dibuat otomatis tanpa data instrumen.

Catatan: `FORCED_CHOICE` pada V1 adalah pemilihan satu opsi, bukan engine pairwise/ranking. Semantik forced ranking yang lebih kompleks berada di luar scope yang disetujui.

## 4. Versi, import, dan integritas data

- Preparation mengunci versi instrumen dan Prepared Assignment menyimpan referensi revision, fingerprint, section/dimension metadata, serta population key snapshot.
- Import Psikologi memakai staging terisolasi: parse → validate → preview → exclude/restore → commit; commit memvalidasi ulang dan bersifat all-or-nothing.
- Template import mendukung tipe item yang disepakati. Reverse scoring item-level tidak diimpor oleh template saat ini dan harus ditetapkan melalui editor; ini batas workflow yang disengaja, bukan nilai yang boleh ditebak parser.
- Upgrade database Phase 5F, 5G, 5H, 5I, dan Phase 6D (ledger + payload hash) sudah diterapkan dan dikonfirmasi PASS oleh pemilik proyek pada checkpoint sebelumnya. Batch 5J tidak menambahkan migration baru.
- Jangan menjalankan ulang file upgrade yang sudah berhasil diterapkan.

## 5. Keamanan dan pemisahan domain

Source review lintas alur telah mencakup ownership Attempt, status ACTIVE/FINISHED/SUPERSEDED, pause/fullscreen, deadline STRICT, mutation idempotency, permission hasil, finalisasi, rescore, replacement official pointer, dan pemisahan laporan Akademik/Psikologi.

Perbaikan yang tercatat pada branch termasuk:
- deadline TIMEOUT tanpa toleransi dua detik;
- penghapusan official pointer saat Attempt lama menjadi SUPERSEDED dalam replacement;
- laporan Akademik dan Psikologi hanya memilih Attempt FINISHED;
- penghapusan metadata `reverse_scoring` dari payload item peserta.

Audit detail keamanan dan integrasi berada di `CBT-HERO_PSYCHOLOGY_CROSS_FLOW_INTEGRATION_AUDIT_2026-12-03.md`.

## 6. Temuan dokumentasi

Header Dokumen Acuan Utama menyatakan versi 1.5, sedangkan penutup dokumen masih menyebut v1.0 dan change log berisi penomoran 1.1–1.19. Ini inkonsistensi metadata dokumentasi, bukan kontradiksi requirement atau blocker implementasi. Jangan mengubah baseline bisnis hanya untuk merapikan label tersebut; rapikan metadata pada pembaruan dokumentasi terencana.

Dokumen ERD/schema baseline mendeskripsikan model awal, sementara migration 5F–5I dan 6D menambahkan tabel/kolom versi, snapshot dimensi/populasi, staging import, dan mutation ledger. Gunakan baseline bersama urutan migration yang telah disetujui; jangan memperlakukan ERD awal sebagai alasan menjalankan ulang upgrade.

## 7. Acceptance yang masih wajib diuji runtime

Checklist ini sengaja belum dicentang sampai benar-benar dijalankan pada MariaDB dan browser:

- [ ] Buat instrumen yang mencampur Likert, Forced Choice, SELECT_ONE, dan MOST_LEAST.
- [ ] Uji normal, item-level reverse, option-level reverse, dan kombinasi reverse yang harus ditolak.
- [ ] Uji matrix lengkap/tidak lengkap, opsi hilang, opsi duplikat, dan payload tidak valid.
- [ ] Uji MOST_LEAST: pasangan valid, opsi sama, opsi asing, pasangan kosong, pasangan parsial, perubahan jawaban, refresh, dan sync ulang.
- [ ] Bandingkan nilai ACK Answer Sync dengan snapshot final untuk jawaban yang sama.
- [ ] Uji norm exact population key, key tidak cocok, norma kosong, rentang batas, dan status NOT_CONFIGURED.
- [ ] Uji import XLSX/DOCX: valid, invalid, file rusak, ukuran/row limit, exclude/restore, re-upload, version lock, dan commit atomic.
- [ ] Uji Preparation → START → refresh/resume → offline/online → finish pada instrumen Psikologi.
- [ ] Uji deadline STRICT sebelum/tepat/sesudah deadline dan replay ACK setelah deadline.
- [ ] Uji hak Admin/Operator untuk aggregate, detail respons, scoring, export, audit, dan finalisasi.
- [ ] Uji hasil provisional vs FINAL, replacement, superseded history, pointer resmi, rescore, dan finalisasi.
- [ ] Buka dan verifikasi file CSV/Excel/PDF/individual PDF pada aplikasi pembaca; pastikan identitas, versi, skor, kategori, interpretasi dan grafik sesuai.
- [ ] Pastikan peserta tidak menerima skor, norma, interpretasi, reverse metadata, atau status scoring Psikologi melalui response, DOM, atau endpoint.
- [ ] Pastikan tidak ada Jadwal Psikologi di Public Live Scoring.

## 8. Keputusan fase audit

**SOURCE-LEVEL ACCEPTANCE: PASS**, dengan satu catatan metadata dokumentasi non-blocking pada Bagian 6.

**RUNTIME ACCEPTANCE: NOT RUN / PENDING.** Karena itu, Batch 5J belum dinyatakan siap produksi dan PR #9 tetap Draft/Open. Setelah seluruh implementasi dan audit dokumen selesai, pekerjaan berikutnya adalah Ujicoba Menyeluruh sesuai checklist di atas dan acceptance umum Bagian 49 Dokumen Acuan Utama.

Tidak ada migration baru yang diminta oleh audit ini.
