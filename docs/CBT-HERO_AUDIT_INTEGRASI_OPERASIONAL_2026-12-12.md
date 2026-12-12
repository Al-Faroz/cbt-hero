# CBT-HERO — AUDIT INTEGRASI OPERASIONAL
**Tanggal:** 12 Desember 2026  
**Baseline:** PR #17, commit `0d744d17bfc17cf04b703d5be0b37569d2de9ffa`  
**Branch audit:** `audit/operational-integration-2026-12-12`  
**Status:** Static source review selesai; runtime race/load acceptance masih terbatas pada cakupan CI yang disebutkan di bawah.

## 1. Ruang lingkup dan otoritas
Audit membandingkan implementasi pada baseline PR #17 dengan:
- `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6 (single source of truth);
- `docs/CBT-HERO_AUTH_SECURITY_SESSION_FINAL.md`;
- `docs/CBT-HERO_ROUTES_API_FINAL.md`;
- service Attempt, Answer Sync, Preparation, media, snapshot, manual scoring, dan result finalization.

Tidak ada perubahan database lokal, data produksi, atau deployment. PR #17 tetap Draft dan tidak diubah/di-merge.

## 2. Ringkasan hasil
| Area | Status | Bukti / batas |
|---|---|---|
| Ownership Attempt dan active client | PASS pada source path yang diperiksa | START/RESUME/Bootstrap/Sync/Finalize memeriksa participant ownership; runtime request memvalidasi client UUID + generation. Belum merupakan uji concurrency multi-client penuh. |
| Answer Sync durability/idempotency | PASS pada source path yang diperiksa | Ledger `attempt_answer_mutations`, payload SHA-256, replay ACK sebelum deadline check, revision per item, dan transaksi satu batch. |
| Deadline dan FINALIZE | PASS pada source path yang diperiksa | Server deadline authoritative; mutation baru ditolak setelah deadline; FINALIZE memerlukan server revision yang sama dan timeout STRICT. |
| Media manifest dan akses media | PASS pada source path yang diperiksa | Bootstrap membandingkan seluruh media yang direferensikan revision dengan manifest assignment; media lokal hanya dilayani jika participant memiliki Attempt ACTIVE dan media termasuk revision/assignment. |
| Live Edit media akademik | PASS pada source path yang diperiksa | QuestionLiveEditService menambahkan media revision baru ke manifest assignment yang belum dipakai atau masih memiliki Attempt ACTIVE; assignment histori FINISHED tidak dimutasi. |
| Result Snapshot dan official pointer | PASS pada source path yang diperiksa | Snapshot hanya untuk Attempt FINISHED dan konteks root/child, membership, domain serta versi psikologi konsisten; pointer tidak mundur ke Attempt ID yang lebih lama. |
| Finalisasi hasil MAIN + Susulan | PASS pada source path yang diperiksa | Finalisasi dikunci dari MAIN; lock child Jadwal; menolak Attempt ACTIVE; scoring COMPLETE; validasi pointer dan snapshot terbaru sebelum commit. |
| Koreksi nilai vs FINAL | PASS pada source path yang diperiksa | ManualOverride mengunci root/child dan menolak koreksi setelah root/child FINAL; idempotency key + payload hash. |
| Uji race serentak lintas operasi | DEFERRED | E2E PR #16 membuktikan interrupted Answer Sync retry, FINALIZE, dan replay idempotent; belum membuktikan simultanitas Sync-vs-FINALIZE, Live Edit-vs-Sync, atau Rescore-vs-Finalize pada beban paralel. |
| Validasi media end-to-end di browser | DEFERRED | Jalur source manifest dan endpoint diperiksa; perlu fixture browser yang memverifikasi gambar akademik, opsi/pasangan, media Live Edit, serta media instrumen psikologis melalui bootstrap dan delivery aktual. |
| Uji kapasitas produksi | DEFERRED | CI/fixture bukan uji 1.500–2.000 peserta bersamaan atau benchmark hosting produksi. |

## 3. Temuan source yang diverifikasi

### 3.1 Answer Sync
File: `app/Services/AnswerSyncService.php`
- Batch dibatasi 1–50 mutation dan diproses dalam transaksi.
- Participant session dan ownership Attempt dikunci/divalidasi sebelum perubahan.
- Client UUID/generation harus cocok; Attempt harus ACTIVE dan tidak sedang dalam reset/pause.
- Ledger dicari berdasarkan Attempt + mutation ID sebelum assignment lookup. Replay hanya di-ACK jika item, client revision, dan hash payload cocok.
- Payload hash mencakup item ID, client revision, payload yang dikanonisasi, dan flag.
- Mutation baru harus melewati batas deadline server; replay mutation yang sudah di-ACK tetap dapat memperoleh ACK setelah deadline tanpa diterapkan ulang.
- Per-item client revision yang lama ditolak; server revision hanya bertambah untuk mutation yang diterima.

**Batas:** source review tidak membuktikan urutan commit pada dua request paralel yang bersaing dengan FINALIZE. Itu memerlukan uji integrasi concurrency yang deterministik.

### 3.2 Finalisasi Attempt dan deadline
File: `app/Services/AttemptFinalizeService.php`
- Idempotency key terikat pada hash request termasuk Attempt, finish reason, last server revision, client UUID, dan generation.
- Request ulang untuk Attempt FINISHED/SUPERSEDED mengembalikan hasil selesai.
- FINALIZE memvalidasi ownership, client generation, pause state, dan kesamaan `last_server_revision` dengan server.
- TIMEOUT hanya diterima pada/ setelah deadline server; tidak ada grace period jaringan.
- Attempt diubah FINISHED, active lock dilepas, dan snapshot provisional dibuat dalam transaksi.

**Batas:** perlu uji race dengan Answer Sync yang sedang berjalan untuk membuktikan lock ordering dan hasil akhir saat request tiba bersamaan.

### 3.3 Manifest dan media
File:
- `app/Services/AttemptBootstrapService.php`
- `app/Services/QuestionRuntimeItemService.php`
- `app/Services/QuestionMediaService.php`
- `app/Services/QuestionLiveEditService.php`

Hasil:
- Bootstrap mengumpulkan referensi media dari revision akademik baseline/current serta revision item psikologi.
- Bootstrap menolak manifest yang tidak memuat semua media yang direferensikan (`MEDIA_MANIFEST_INCOMPLETE)).
- Asset harus ACTIVE dan mempunyai konfigurasi storage/provider yang sesuai.
- URL gambar lokal diarahkan ke endpoint Attempt-specific; delivery memeriksa kepemilikan participant, status Attempt ACTIVE, keterikatan media pada revision dan assignment.
- Audio/video dibatasi ke Google Drive HTTPS dengan file ID tervalidasi.
- Import gambar membatasi ukuran, MIME, dimensi, jumlah pixel, dan nama file acak; file disimpan di WRITEPATH, bukan sebagai executable publik.
- Pembersihan media import mempertahankan asset yang masih direferensikan staging, revision, atau assignment.
- Live Edit akademik menambahkan media revision baru ke manifest assignment yang belum digunakan atau masih ACTIVE, tetapi tidak mengubah assignment histori FINISHED.

**Batas:** belum ada bukti browser E2E yang mencakup seluruh variasi media dan lifecycle Live Edit. Jalur psikologi juga perlu fixture tersendiri karena memakai revision media dan runtime item yang berbeda.

### 3.4 Snapshot dan official-result pointer
File: `app/Services/ResultSnapshotService.php`
- Snapshot memerlukan Attempt FINISHED.
- Snapshot provisional ditolak setelah root Jadwal FINAL.
- Konsistensi diperiksa untuk root MAIN, hubungan child Susulan, Kegiatan, membership/peserta, domain akademik/psikologi, dan versi instrumen.
- Snapshot menyimpan item-level dan dimensi psikologi sebagai histori.
- Pointer di-upsert berdasarkan pasangan root Jadwal + membership; Attempt ID lebih baru menggantikan pointer, sedangkan rescore Attempt lebih lama tidak menarik pointer mundur.

File: `app/Services/ResultFinalizationService.php`
- Finalisasi hanya dilakukan dari MAIN.
- Root dan seluruh child Susulan dikunci selama proses.
- Finalisasi ditolak jika masih ada Attempt ACTIVE atau scoring belum COMPLETE.
- Snapshot FINAL dibuat untuk seluruh Attempt FINISHED dalam grup.
- Sebelum commit, integritas pointer, snapshot FINAL terbaru, membership, root/child, dan hasil terbaru direkonsiliasi.

### 3.5 Manual correction
File: `app/Services/ManualOverrideService.php`
- Koreksi mengunci root Jadwal terlebih dahulu dan child Susulan berikutnya.
- Idempotency key terikat pada payload hash.
- Koreksi ditolak setelah root atau child FINAL.
- Koreksi hanya berlaku pada Attempt FINISHED; soal VOID ditolak.
- Snapshot koreksi dibuat dan ID-nya disimpan pada log koreksi.

## 4. Keputusan audit
1. Tidak ditemukan kontradiksi source yang cukup kuat untuk membenarkan perubahan kode spekulatif pada lima jalur utama di atas.
2. Status PASS di tabel berarti source path dan guard yang relevan ditemukan; bukan klaim bahwa semua skenario runtime/concurrency telah lulus.
3. Temuan utama yang tersisa adalah kekurangan bukti acceptance concurrency dan media browser E2E, bukan kegagalan yang telah direproduksi.
4. Tidak dibuat patch schema atau perubahan data lokal.
5. PR #17 tetap Draft/open dan tidak di-merge.

## 5. Acceptance test lanjutan yang diperlukan
| ID | Skenario | Kriteria lulus |
|---|---|---|
| OP-01 | Answer Sync request paralel untuk Attempt yang sama | Tidak ada revision mundur/duplikasi; mutation ACK hanya sekali; retry payload sama aman. |
| OP-02 | Answer Sync bersamaan dengan FINALIZE | Hasil akhir mencakup semua mutation yang commit sebelum finalisasi; mutation sesudah finalisasi tidak diterima; tidak ada jawaban hilang diam-diam. |
| OP-03 | Live Edit media saat Attempt ACTIVE | Manifest bertambah atomik; bootstrap/revision delta dapat mengambil media; media lama tetap tersedia. |
| OP-04 | Media IDOR lintas peserta/Attempt | Peserta lain atau Attempt lain tidak dapat mengambil asset; respons tidak membocorkan path/storage internal. |
| OP-05 | MAIN + beberapa Susulan | Pointer selalu menunjuk Attempt terbaru per membership; koreksi/rescore Attempt lama tidak mengganti pointer terbaru. |
| OP-06 | Finalisasi hasil vs koreksi/rescore paralel | Salah satu transaksi terserialisasi; tidak ada perubahan setelah FINAL; snapshot FINAL tetap immutable. |
| OP-07 | Psychology media + versioned snapshot | Revision media psikologi tampil pada browser; dimensi/version snapshot konsisten dengan versi Jadwal. |

## 6. Validasi yang sudah tersedia
- PR #16 real-backend Chromium E2E: login/session, Attempt runtime, interrupted Answer Sync retry, FINALIZE, dan replay FINALIZE.
- PR #17 CI terakhir: 6/6 job PASS, termasuk MariaDB 10.4 schema candidate, Psychology integration, PHP 8.2/8.3, idempotency migration, JavaScript/browser E2E, dan query-plan fixture.
- Kedua validasi tersebut tidak menggantikan OP-01 sampai OP-07.

## 7. Batas operasional
- Tidak ada pengujian terhadap database lokal atau data produksi.
- Tidak ada DDL/DML lokal.
- Tidak ada klaim lulus beban 1.500–2.000 peserta.
- Tidak ada klaim uji race simultan sebelum OP-01/02/06 benar-benar dijalankan.
- Perubahan source berikutnya harus didasarkan pada kegagalan yang dapat direproduksi dari acceptance test, bukan asumsi.
