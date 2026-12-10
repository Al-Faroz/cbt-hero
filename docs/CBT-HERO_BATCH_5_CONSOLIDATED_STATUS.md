# CBT-HERO — Konsolidasi Status Batch 5 dan Tahap Berikutnya

Tanggal audit: 10 Desember 2026  
Baseline source: branch `feat/psychology-report-exports-spec`  
PR: #9–#15 (stacked, Draft, belum di-merge)

## 1. Otoritas dan koreksi dokumentasi

- Dokumen Acuan Utama v1.6 tetap menjadi single source of truth.
- Roadmap Phase 10 sebelumnya masih mencantumkan Word + Excel untuk Psikologi. Dikoreksi menjadi Word (.docx) saja pada V1. Excel import Akademik Phase 4 tetap berlaku.
- Spesifikasi Report/Export diperjelas: export agregat tanpa identitas cukup `PSYCHOLOGY_EXPORT`; CSV/XLSX dan PDF yang menampilkan identitas/skor per peserta memerlukan `PSYCHOLOGY_EXPORT` + `PSYCHOLOGY_RESPONSES_VIEW`.
- Tidak ada perubahan requirement Master Dokumen.

## 2. Status PR bertumpuk

| PR | Batch | Status | Catatan |
|---|---|---|---|
| #9 | 5J Scoring completion | Draft / Open | Fondasi scoring psikologi |
| #10 | 5K Bahasa & template Word | Draft / Open | Word sebagai format impor Psikologi V1 |
| #11 | 5L Poster panduan A4 | Draft / Open | Materi panduan |
| #12 | 5M Setup instrumen | Draft / Open | Alur setup instrumen |
| #13 | 5N Spesifikasi authoring | Draft / Open | Acuan desain authoring |
| #14 | 5O Wizard authoring | Draft / Open | Implementasi wizard |
| #15 | 5P Report & export | Draft / Open | Laporan dan ekspor; basis branch audit ini |

Semua PR harus dipertahankan dalam urutan stack. Mergeability bukan bukti test PASS.

## 3. Audit bug dan kontrak RESUME

- `ParticipantAuthController::login()` membuat `participant_auth.login_at` pada server setelah autentikasi berhasil.
- `AttemptController::resume()` meneruskan timestamp dari session server ke `AttemptResumeService::resume()`; tidak mengambil timestamp dari payload client.
- `AttemptResumeService` memvalidasi generation, client UUID, event pause yang masih terbuka, dan timestamp login sebelum rebind.
- Aturan timestamp login harus lebih baru daripada waktu Reset Akses. Timestamp pada detik yang sama ditolak; ini disengaja untuk mencegah session lama lolos karena presisi kolom DATETIME.
- `AttemptResetAccessResumeTest` telah memuat skenario session baru, session lama, timestamp detik sama, fullscreen pause, generation mismatch, dan takeover client.
- Hasil audit statis: tidak ditemukan bug pada jalur timestamp/session/callsite yang diperiksa. PHPUnit dan runtime race test belum dijalankan; jangan beri status operational PASS.

## 4. Implementasi Psikologi pada branch audit

- Authoring wizard, Word staging/import, setup instrumen, scoring, runtime integration, hasil, dan report/export memiliki implementasi source pada PR stack.
- XLSX memakai sheet Ringkasan dan Dimensi; PDF V1 berupa printable HTML + browser Print/Save as PDF.
- Grafik profil hanya memakai skor normalisasi 0–100 yang tersedia; nilai null/pending tidak diperlakukan sebagai nol.
- Guard official pointer, Attempt FINISHED, membership, relasi root/Susulan, result_type, dan versi instrumen diterapkan pada jalur hasil.
- Koreksi manual idempotency memakai SQL additive `docs/CBT-HERO_PHASE_9_MANUAL_SCORE_IDEMPOTENCY_UPGRADE.sql`; SQL ini wajib diterapkan pada database target sebelum fitur terkait digunakan.
- Nilai maksimum dimensi yang tidak tersimpan pada snapshot tidak boleh direka untuk laporan; tampilkan hanya bila tersedia melalui kontrak data yang disetujui.

## 5. Status verifikasi yang sebenarnya

| Lapisan | Status |
|---|---|
| Requirement vs Master | Source/docs review; koreksi mismatch dokumentasi diterapkan |
| Source implementation | Implemented pada PR stack, belum berarti operational |
| PHP lint / JS syntax | PASS: seluruh PHP pada `app/` + `tests/` lolos lint di PHP 8.2 dan 8.3; seluruh JS `assets/js` + `public/assets/js` lolos `node --check` Node 22 |
| PHPUnit | PASS: 36 tests / 80 assertions pada PHP 8.2 dan PHP 8.3; dijalankan dengan `--no-coverage` |
| MySQL schema/upgrade | Belum dijalankan pada DB target; SQL idempotency manual wajib |
| Browser/UI/print/XLSX | Belum acceptance |
| Concurrency/offline/load | Belum diuji |
| Production readiness | Belum PASS |

## 6. Gap pekerjaan berikutnya

1. Lanjutkan gap Phase 10 Authoring Psikologi: audit implementasi wizard terhadap spec, perbaiki gap nyata, lalu audit ulang. CI statis dasar sudah PASS.
2. Jalankan fixture DB/integration untuk Answer Sync, Reset Akses vs RESUME, replacement/Susulan, official pointer, koreksi manual idempotent, dan finalisasi; perbaiki bug yang terbukti.
3. Lakukan acceptance browser untuk authoring Word, renderer, runtime, hasil, XLSX, dan printable PDF; perbaiki temuan.
4. Selesaikan Phase 10 Psikologi sampai acceptance source + runtime.
5. Bangun Phase 11: Settings lanjutan, Backup/Restore, Log, Pengosongan Data. Pada branch ini baru ditemukan SettingsController; controller/service Backup, Restore, Log, Clear Data belum ada pada inventaris source.
6. Bangun Phase 12: performance hardening, regression, final polish; target beban 500/1000/1500/2000 peserta mengikuti Roadmap dan dokumen testing.
7. Baru jalankan Ujicoba Menyeluruh Akademik + Psikologi, perbaiki temuan, lalu release.

## 7. Prinsip eksekusi

- Urutan kerja: **perbaiki gap/dokumentasi → cek bug → edit source → audit ulang**.
- Tidak mengubah Master Dokumen untuk menyesuaikan source yang salah.
- Tidak membuat perubahan source tanpa temuan bug yang dapat ditunjuk.
- Tidak menyatakan PASS tanpa hasil test/fixture/browser yang benar-benar dijalankan.
- PR tetap Draft dan tidak di-merge selama dependency stack dan acceptance belum selesai.


## Gap Authoring Psikologi — norma umum (perbaikan)

- Ditemukan ketidaksesuaian: UI menyatakan Kunci Populasi kosong berarti norma umum, dan service memiliki jalur query/penyimpanan `NULL` untuk kondisi tersebut, tetapi validasi awal justru menolak string kosong.
- Backend kini menerima kunci kosong sebagai norma umum; kunci nonkosong tetap wajib mengikuti format `A-Z / 0-9 / titik / garis bawah / tanda hubung`, maksimal 64 karakter.
- Regression test ditambahkan untuk kunci kosong, format valid, dan format tidak valid.
- CI commit `7296236` PASS: PHP lint + PHPUnit **39 tests / 85 assertions** pada PHP 8.2 dan 8.3; JavaScript syntax PASS pada Node 22.
- Cakupan ini unit/static gate; penyimpanan norma ke MySQL dan alur UI browser tetap menunggu integration/acceptance test.


## Gap Authoring Psikologi — pelestarian matriks saat rename opsi

- Audit Manual Editor menemukan bahwa event perubahan Kode Opsi memanggil `syncScoreEditor()` setelah mengganti key, tetapi tidak memperbarui `option_key` pada baris matriks yang lama. Akibatnya nilai matriks opsi yang sedang diganti terbuang dan dibuat ulang sebagai nol.
- Event kini memindahkan referensi baris matriks dari key lama ke key baru sebelum renderer disinkronkan. Nilai poin dan response role tetap ikut terbawa.
- Perlu verifikasi browser untuk perubahan kode opsi dengan beberapa dimensi, serta kondisi kode duplikat; syntax check CI bukan pengganti acceptance UI.


## Gap Authoring Psikologi — parity Manual Editor MATRIX/MANUAL dan MOST_LEAST

- Ditemukan bug kontrak pada Manual Editor: versi MANUAL masih menampilkan/membangun matriks skor untuk butir objektif dan mengirimkannya saat simpan, sedangkan backend secara benar menolak matriks pada model MANUAL. Dampaknya butir objektif MANUAL gagal disimpan.
- Manual Editor kini menyembunyikan editor matriks dan mengirim `score_map=[]` untuk model MANUAL; pilihan respons tetap tersedia untuk butir objektif yang dinilai manual.
- Kontrol role matriks untuk MOST_LEAST kini hanya menampilkan SELECT/IGNORE; role REVERSE tidak ditawarkan. Perubahan jenis butir juga menyegarkan kontrol matriks. Listener ganda yang sebelumnya hanya memperbarui petunjuk jenis butir dirapikan.
- Diperbaiki juga rename Kode Opsi agar semua nilai poin dan role pada matriks ikut dipindahkan ke kode baru, bukan hilang dan dibuat ulang nol.
- Perlu browser acceptance untuk MATRIX, MANUAL, MOST_LEAST, dan rename kode opsi; CI syntax check saja tidak membuktikan perilaku interaksi.


### Verifikasi CI perbaikan Manual Editor

- Commit implementasi `9ff6d36` dan HEAD dokumentasi berikutnya `5e5fc90`: PHP lint PASS, PHPUnit **39 tests / 85 assertions** pada PHP 8.2 dan 8.3, JavaScript `node --check` PASS.
- Belum ada browser acceptance; perubahan tampilan MATRIX/MANUAL, pemilihan role MOST_LEAST, dan pelestarian skor saat rename opsi tetap harus diuji pada browser dengan DB fixture.
