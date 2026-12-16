# CBT-HERO — Tahap G Acceptance Tes Psikologi V1

Tanggal pembaruan: 16 Desember 2026  
Acuan tertinggi: `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6 §39  
Acuan turunan: `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md` §12–14  
Baseline: `main` setelah PR #41 (`6f6dba6c94c580dc895699a33da6fad130204126`)  
Tindak lanjut acceptance: PR #42 (merged)

## 1. Batas penerimaan

Dokumen ini membedakan empat bukti yang tidak boleh saling menggantikan:

1. **Automated service E2E:** fixture disposable MariaDB menjalankan START → bootstrap → Answer Sync → Attempt finish → manager result finalization → official pointer → report.
2. **HTTP/security acceptance:** route manager, role filter, service permission, dan larangan hasil pada realm peserta/Public Live Scoring.
3. **Browser acceptance:** Chrome/Edge desktop dan viewport Android/mobile; tampilan DOCX/template, wizard, staging, preview, Manual Editor, hasil, print A4.
4. **Operator/guru acceptance:** pelaksana nyata menjalankan skenario Authoring §12; developer review tidak dihitung sebagai usability PASS.

Tahap G tidak boleh disebut selesai total sebelum butir 3 dan 4 dijalankan pada aplikasi yang berjalan dan dicatat bersama operator/guru.

## 2. Implementasi dan regression yang dikerjakan pada branch

### G-01 — Rangkaian runtime Psikologi

MariaDB acceptance diperluas agar tidak membuat Attempt runtime secara langsung. Test sekarang memanggil:
- `PsychologyPreparationService::prepare`;
- `AttemptStartService::start`;
- `AttemptBootstrapService::bootstrap`;
- `AnswerSyncService::sync` dengan payload MOST_LEAST valid;
- `AttemptFinalizeService::finalize`;
- `ResultFinalizationService::finalize`;
- `PsychologyResultService::index/detail/exportCsv/exportXlsx/printable`.

Assertions mencakup assignment versi immutable, tiga opsi MOST_LEAST, ACK server, jawaban tersimpan, peserta tidak menerima skor psikologi, snapshot bertipe PSYCHOLOGY, scoring COMPLETE, pointer resmi, laporan jadwal/individu, dan hasil statistik.

### G-02 — Permission service-level

Audit menemukan result routes sudah memiliki filter permission, tetapi `PsychologyResultService` belum menegakkan semua permission ketika dipanggil dari luar controller. Defense-in-depth ditambahkan:
- `index`: `psychology.results.view`;
- `detail`: `psychology.responses.view`;
- `exportCsv/exportXlsx/printable`: `psychology.results.export`;
- `pendingScoring`: `psychology.scoring.manage`;
- `auditHistory`: `psychology.audit.view`.

Operator tetap dapat melihat ringkasan hasil sesuai permission, tetapi tidak memperoleh baris peserta/snapshot ID, detail respons, ekspor, antrean scoring, atau audit. ADMIN tetap dapat menjalankan seluruh fungsi sesuai permission map. Finalisasi tetap diperiksa oleh `ResultFinalizationService`.

### G-03 — Privasi peserta dan Public Live Scoring

Automated test memeriksa:
- respons Attempt selesai tidak menampilkan skor Psikologi (`show_result=false`, `final_score=null`);
- route peserta tidak mendaftarkan endpoint hasil Psikologi;
- Live Scoring publik tidak membaca snapshot dimensi Psikologi.

### G-04 — HTTP realm acceptance

Tindak lanjut Tahap G menambahkan Feature Tests HTTP melalui CodeIgniter FeatureTestTrait untuk memastikan endpoint API Manager Psikologi menolak request tanpa sesi dengan HTTP 401 dan endpoint hasil Psikologi tidak tersedia pada realm Peserta (HTTP 404). Tes ini memeriksa routing dan filter aktual, bukan sekadar pencarian teks source. Hasil final pada PR #42: Feature Test HTTP berjalan pada CodeIgniter test app. Request tanpa sesi ke Manager API menghasilkan HTTP 401 dengan `AUTH_REQUIRED`; route hasil Psikologi pada realm Peserta tidak terdaftar dan ditolak oleh router (PageNotFound/404).

## 3. Hasil automated CI

CI berhasil menjalankan rangkaian automated acceptance pada MariaDB disposable. Bukti run pada commit `05aa7d4658fee0783115f94b1c8b95e8661da0f8`:

- PHP 8.2 dan PHP 8.3 lint + JavaScript syntax: PASS.
- Psychology route authorization/norm/unit acceptance: PASS, masing-masing 36 tests / 201 assertions pada PHP 8.2 dan PHP 8.3.
- Full unit regression: PASS, masing-masing 68 tests / 484 assertions pada PHP 8.2 dan PHP 8.3.
- Batch 5G integration contracts: PASS, masing-masing 53 tests / 435 assertions pada PHP 8.2 dan PHP 8.3.
- MariaDB 10.4 runtime lifecycle: PASS, 4 tests / 144 assertions.
- MariaDB 10.4 versioning/import acceptance: PASS, 5 tests / 166 assertions.
- HTTP realm acceptance: PASS; Manager API unauthenticated = 401, route hasil Psikologi pada realm Peserta = tidak terdaftar (404).

Pada pengujian awal ditemukan workflow Batch 5F tidak menerapkan migration 6D payload_hash. Urutan disposable migration diperbaiki menjadi Schema → 6D idempotency ledger → 6D payload hash → 5F versioning → 5G → 5H → 5I. Tidak ada perubahan schema produksi.

Hasil akhir CI diverifikasi ulang setelah diagnostic sementara dihapus:
- Head PR final: `bc9f1ccfded3f4c9fa13e1a5c67f44e86b0c5f63` — seluruh 6 checks PASS.
- PR #41 merged ke `main`: `6f6dba6c94c580dc895699a33da6fad130204126`.
- PR #42 HTTP acceptance + UI restriction regression: head `61b3deadea51d3719e78a58e86e024a88a358ee0`, seluruh 6 checks PASS, merged ke `main` pada `83642180c7f50bc54cc1c430dc0cc0dd18016565`.

## 4. Matriks automated acceptance

| ID | Skenario | Bukti | Status |
|---|---|---|---|
| AG-01 | Preparation membekukan versi dan assignment | MariaDB service test | PASS |
| AG-02 | START melalui shared Attempt service | MariaDB service test | PASS |
| AG-03 | Bootstrap menampilkan MOST_LEAST dan opsi | MariaDB service test | PASS |
| AG-04 | Answer Sync ACK dan menyimpan {most, least} | MariaDB service test | PASS |
| AG-05 | Attempt finish tidak membocorkan hasil Psikologi | MariaDB service test | PASS |
| AG-06 | Manager finalization membuat PSYCHOLOGY snapshot dan official pointer | MariaDB service test | PASS |
| AG-07 | Manager melihat hasil, detail, CSV, XLSX, dan print data | MariaDB service test | PASS |
| AG-08 | Operator hanya melihat agregat; akses detail/export/scoring/audit ditolak | MariaDB + unit permission test | PASS |
| AG-09 | Tidak ada hasil Psikologi di realm peserta/Public Live Scoring | Unit route/source regression | PASS |
| AG-10 | Role permission ditegakkan pada service dan route | Unit + MariaDB | PASS |
| AG-11 | HTTP request tanpa sesi ditolak; hasil Psikologi tidak memiliki route Peserta | CodeIgniter FeatureTestTrait, HTTP route/filter aktual | PASS |

## 5. Checklist browser operator/guru — wajib dijalankan pada aplikasi hidup

Gunakan data uji yang tidak berisi data psikologis sensitif peserta nyata. Catat browser/versi, viewport, role, waktu, hasil, screenshot/error, jumlah koreksi, dan pertanyaan operator.

| ID | Langkah penerimaan | Hasil yang harus terlihat | Status |
|---|---|---|---|
| BG-01 | Login sebagai Operator, buka Master Ujian → Psikologi | Halaman tampil; istilah kategori V1 benar | BELUM DIUJI |
| BG-02 | Buat instrumen kategori Gaya dan Kebiasaan Belajar | Identitas tersimpan; tidak ada Workstyle | BELUM DIUJI |
| BG-03 | Buat dua bagian dengan planned count berbeda dan beberapa dimensi | Ringkasan sesuai input; total tidak lebih dari 200 | BELUM DIUJI |
| BG-04 | Pilih MATRIX, unduh DOCX | Tabel matriks kosong tersedia; jumlah blok per bagian sesuai rencana | BELUM DIUJI |
| BG-05 | Isi DOCX MATRIX dengan seluruh tuple opsi × dimensi dan alokasi 100% | File diterima dan preview menampilkan isi sesuai dokumen | BELUM DIUJI |
| BG-06 | Upload DOCX tidak valid (tuple hilang/dimensi asing) | Kesalahan menunjuk butir dan field; belum ada commit | BELUM DIUJI |
| BG-07 | Perbaiki file, validasi ulang, commit eksplisit | Staging valid dan butir masuk versi DRAFT hanya setelah commit | BELUM DIUJI |
| BG-08 | Buat instrumen MANUAL dan unduh DOCX | Tidak ada tabel matriks MATRIX; field MANUAL relevan saja | BELUM DIUJI |
| BG-09 | Buat/revisi butir lewat Manual Editor | Validasi dan preview sama dengan jalur Word; MANUAL tidak mengirim matriks | BELUM DIUJI |
| BG-10 | Buat MOST_LEAST dengan poin LEAST negatif | Role MOST/LEAST/IGNORE tampil; nilai negatif tidak berubah | BELUM DIUJI |
| BG-11 | Periksa endpoint template Excel Psikologi | Permintaan Excel ditolak; template Excel tidak tampil | BELUM DIUJI |
| BG-12 | Periksa Bank Soal Akademik | Template Excel Akademik tetap tersedia | BELUM DIUJI |
| BG-13 | Preflight dan publish versi lengkap | Preflight PASS, versi READY; versi terkunci setelah digunakan | BELUM DIUJI |
| BG-14 | Buat Jadwal Psikologi dan jalankan Preparation | Assignment READY, versi/fingerprint sesuai | BELUM DIUJI |
| BG-15 | Login Peserta dan START ujian | Peserta menerima instrumen Psikologi dan tidak melihat skor | BELUM DIUJI |
| BG-16 | Jawab Likert/Forced Choice/SELECT_ONE/MOST_LEAST lalu sync | ACK tersimpan; MOST_LEAST harus dua opsi berbeda | BELUM DIUJI |
| BG-17 | Selesaikan Attempt dan finalisasi dari Manager | Snapshot PSYCHOLOGY dan official pointer terbentuk | BELUM DIUJI |
| BG-18 | Operator membuka hasil | Hanya agregat; tidak ada identitas/baris individu/detail respons | BELUM DIUJI |
| BG-19 | Admin membuka detail, CSV, XLSX, dan print | Sumber official pointer; data dimensi sesuai snapshot | BELUM DIUJI |
| BG-20 | Cetak jadwal dan laporan individu ke PDF melalui Chrome/Edge | A4, margin, tabel panjang, page break, dan data kosong terbaca | BELUM DIUJI |
| BG-21 | Buka wizard, preview, editor, dan laporan pada viewport Android 360×800 | Tidak ada page overflow; kontrol dapat digunakan | BELUM DIUJI |
| BG-22 | Periksa Public Live Scoring dan halaman selesai Peserta | Hasil Psikologi tidak muncul | BELUM DIUJI |

## 6. Lembar catatan operator/guru

| Data yang dicatat | Isian |
|---|---|
| Tanggal dan waktu | Belum diisi |
| Nama/peran penguji | Operator/Guru BK (diisi saat uji) |
| Browser dan versi | Belum diisi |
| Perangkat/viewport | Desktop + Android |
| Total waktu menyelesaikan authoring | Belum diukur |
| Jumlah error validasi | Belum diukur |
| Jumlah koreksi dokumen | Belum diukur |
| Pertanyaan/kebingungan | Belum dicatat |
| Titik alur yang perlu perbaikan | Belum dicatat |
| Keputusan penerimaan operator | BELUM DIUJI |

## 7. Dump database dan keselamatan data

- Tidak ada perubahan schema/migrasi produksi yang menjadi requirement Tahap G; CI tetap memakai database MariaDB disposable yang dibangun dari schema dan migrasi berurutan.
- Pemeriksaan read-only terhadap dump lokal yang dikirim pada 16 Desember 2026 menemukan drift spesifik: tabel `psych_instrument` sudah memiliki tabel/relasi versioning Batch 5F, tetapi kolom `category` tidak ada. Upgrade resmi `CBT-HERO_PHASE_5F_PSYCHOLOGY_VERSIONING_UPGRADE.sql` secara eksplisit menambahkan kolom tersebut. Source `PsychologyInstrumentService` saat ini membaca dan menulis kolom `category`, sehingga BG-02 dapat gagal pada database lokal sebelum perbaikan.
- Dump memuat satu instrumen DRAFT lama tanpa metadata kategori. Kategori tidak boleh ditebak atau diisi otomatis. UI diperbaiki agar kategori kosong harus dipilih eksplisit oleh Operator; tidak ada fallback diam-diam ke PERSONALITY.
- Repair terbatas dan idempotent tersedia pada `docs/CBT-HERO_PSYCHOLOGY_CATEGORY_SCHEMA_REPAIR_2026-12-16.sql`. Script hanya mengubah database bernama `cbt_hero`, hanya menambahkan kolom nullable yang hilang, dan tidak mengubah data instrumen. Backup tetap wajib sebelum eksekusi. Setelah repair, Operator harus menetapkan kategori instrumen lama secara eksplisit.
- Jangan jalankan test destructive pada database lokal/produksi. Gunakan database uji terpisah dan data dummy.
- Acceptance browser lokal dapat memakai data dummy yang dibuat melalui UI; jangan mengunggah data psikologis peserta nyata ke lingkungan uji.

## 8. Status penerimaan

- Source/security hardening: PASS automated dan sudah merged melalui PR #41.
- Automated runtime E2E: PASS pada MariaDB 10.4 disposable; CI final seluruh 6 checks PASS.
- HTTP realm acceptance: PASS pada Feature Test.
- Browser desktop/mobile acceptance: BELUM DIJALANKAN.
- Operator/guru usability acceptance: BELUM DIJALANKAN.
- Full Stage G: **NOT YET PASS** sampai browser desktop/mobile dan operator/guru menyelesaikan checklist BG-01–BG-22.

Tidak ada klaim bahwa aplikasi lokal pengguna telah dijalankan atau bahwa operator/guru telah menguji alur. Tidak ada dump SQL produksi yang diminta karena pekerjaan automated saat ini tidak memerlukannya.
