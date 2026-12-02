# CBT-HERO — Audit End-to-End Alur Psikologi (2026-12-01)

Status: **SOURCE REVIEW IN PROGRESS — BLOCKERS IDENTIFIED — NOT TESTED — DO NOT MERGE/DEPLOY**

Branch: `feat/batch-5h-psychology-authoring`  
PR: [#7 — Batch 5H Psychology Authoring](https://github.com/Al-Faroz/cbt-hero/pull/7)

## Ruang lingkup audit

Penelusuran dilakukan pada source branch PR #7 untuk alur:
1. Authoring instrumen, revisi item, matriks skor, dimensi, norma, publish/fingerprint.
2. Preparation dan pembekuan versi/populasi.
3. Pengikatan Attempt ke Prepared Assignment.
4. Answer Sync dan status jawaban (belum seluruh endpoint Phase 6 ditelusuri pada increment ini).
5. Scoring otomatis/manual dan norma.
6. Snapshot hasil dan official result pointer.
7. Finalisasi root schedule dan Susulan.
8. Detail hasil, export CSV, permission, dan audit history.

Ini adalah audit source statis. Bukan pengganti lint PHP, eksekusi SQL, uji transaksi/konkurensi, atau pengujian browser/perangkat.

## Temuan yang sudah terkonfirmasi

### P1 — Reverse scoring tersedia di authoring tetapi belum diterapkan oleh scoring engine

**Bukti source:**
- `PsychologyInstrumentService::createItem()` dan `reviseItem()` menerima serta menyimpan `psych_item_revision.reverse_scoring`.
- Visual authoring menyediakan `response_role = SELECT / REVERSE / IGNORE`.
- `PsychologyScoringService::snapshot()` mengambil `pir.reverse_scoring`, tetapi tidak menggunakan nilai tersebut.
- Pada scoring matrix, engine hanya melewati `IGNORE`; `REVERSE` dijumlahkan sama seperti `SELECT`.
- `PsychologyInstrumentService::preflight()` juga memperlakukan REVERSE sebagai poin biasa ketika menghitung kemungkinan skor.

**Dampak:** instrumen yang disetel menggunakan reverse scoring dapat menghasilkan skor yang salah tanpa error atau warning. Ini blocker untuk menyatakan scoring Psikologi aman.

**Penanganan pada branch:** rumus tidak ditebak. Preflight publikasi sekarang menolak versi yang berisi flag item `reverse_scoring` atau sel matriks `response_role=REVERSE`. Scoring snapshot juga fail-closed dengan exception jika konfigurasi reverse ditemukan pada versi yang sudah terlanjur READY/legacy, sehingga tidak dapat menghasilkan nilai normal yang keliru. Ini mitigasi keselamatan, bukan implementasi reverse scoring. Rumus tetap harus ditetapkan (basis pembalikan, batas skor, perilaku MULTIPLE_CHOICE) sebelum fitur reverse dapat diaktifkan.

### P1 — Permission `psychology.results.view` masih mengirim data per peserta

**Bukti source:**
- Permission OPERATOR hanya diberi `psychology.results.view` untuk akses ringkasan/daftar.
- `PsychologyResultService::index()` mengirim nomor peserta, nama, rombel, skor mentah/final, status scoring, dan snapshot ID per peserta.
- Route list memakai permission tersebut; pembatasan detail jawaban/scoring/export/finalisasi/audit terpisah.

**Dampak:** batas “ringkasan/daftar” belum sepenuhnya terwujud sebagai data minimization. Endpoint daftar tetap mengungkap skor psikologi individual yang teridentifikasi kepada role OPERATOR.

**Penanganan pada branch:** response list kini menghitung statistik dari seluruh hasil di server, tetapi mengembalikan `items: []` dan `items_restricted: true` untuk role yang tidak memiliki `psychology.responses.view`. Controller meneruskan role session ke service; UI menampilkan pesan bahwa daftar skor individual dibatasi. Permission route tetap menjadi gerbang utama. Ini membatasi paparan API tanpa mengubah agregat.

## Perbaikan yang diterapkan selama audit

- [x] Batasi hasil individual di endpoint ringkasan untuk role tanpa `psychology.responses.view`; agregat tetap dihitung dan dikirim.
- [x] UI menampilkan keterangan pembatasan, bukan pesan “belum ada hasil”.
- [x] Reverse scoring: konfigurasi yang belum memiliki rumus eksplisit diblokir saat preflight publish dan ditolak oleh scoring snapshot (fail-closed).
- [ ] Reverse scoring positif: belum diimplementasikan; menunggu definisi rumus matematis dan kebijakan MULTIPLE_CHOICE. Fitur tersebut tetap tidak boleh dipakai.

## Bagian yang konsisten secara struktur pada source review

- Versi instrumen dipublikasikan dengan fingerprint dan dikunci saat Preparation.
- Preparation Psikologi membekukan `psych_instrument_version_id`, fingerprint assignment, dan population key dari `peserta_kegiatan.rombel_snapshot`; perubahan snapshot membuat assignment belum terpakai menjadi stale.
- Scoring membaca item dari `prepared_assignment_item` dan revisi yang dibekukan, bukan item DRAFT terbaru.
- Answer Sync memilih item berdasarkan `prepared_assignment_id` milik Attempt; ID item di luar assignment ditolak sebagai `ITEM_NOT_ASSIGNED`. Payload Psychology divalidasi terhadap response mode dan opsi milik revisi yang dibekukan.
- Answer Sync menggunakan mutation ledger, payload hash, client revision, server revision, dan deadline server untuk replay/ACK; replay terverifikasi dapat menerima ACK lama tanpa menerapkan perubahan baru setelah deadline.
- Norma dicari menggunakan exact population key, exact total/dimension scope, dan rentang skor inklusif; tidak ada fallback diam-diam ke norma umum.
- Snapshot hasil disimpan sebagai record baru; koreksi manual menghasilkan snapshot versi baru dan memperbarui official pointer sesuai aturan Attempt terbaru.
- Finalisasi mengunci root schedule, memeriksa Attempt aktif, domain dan versi Psychology pada Attempt root/Susulan, serta menolak finalisasi bila scoring belum COMPLETE.
- Manual scoring memeriksa status FINAL pada root/child schedule dan menyerialkan perubahan terhadap finalisasi dengan lock jadwal root.
- Export CSV memakai escaping formula untuk nilai teks yang berpotensi dieksekusi spreadsheet.
- Audit history menggunakan tabel `audit_logs` dan kolom yang sesuai dengan `AuditLogModel`; query mengembalikan metadata saja, bukan before/after JSON. Akses daftar, detail, pending scoring, export, manual scoring, dan finalisasi memiliki event audit yang dapat ditelusuri.

## Pemeriksaan lanjutan yang masih wajib

- Telusuri seluruh Answer Sync dan Attempt runtime untuk memastikan jawaban Psychology hanya dapat masuk ke item/revisi milik Prepared Assignment yang tepat.
- Periksa konsistensi kontrak `attempt_response` untuk SINGLE_CHOICE, MULTIPLE_CHOICE, dan TEXT, termasuk jawaban kosong, duplikasi sync, retry, dan ACK. Source statis sudah ditelusuri; runtime database/retry tetap perlu diuji.
- Verifikasi seluruh media manifest Psychology: item, opsi, akses peserta, dan keterikatan media terhadap revisi.
- Periksa preflight terhadap aturan scoring per opsi-dimensi, batas skor, item wajib, dan respons MULTIPLE_CHOICE.
- Uji SQL audit history dan permission matrix pada database aktual.
- Periksa semua query result agar child Susulan tidak dapat menyeberang root schedule atau versi.
- Jalankan PHP lint, seluruh upgrade SQL sesuai urutan 5F → 5G → 5H, dan uji transaksi/konkurensi setelah implementasi selesai.

## Status

PR #7 tetap **Draft**. Temuan data minimization sudah ditangani pada source. Reverse scoring sudah dimitigasi fail-closed; fitur reverse belum aktif dan tetap membutuhkan definisi rumus. Belum ada perubahan pada aturan bisnis atau rumus scoring dalam audit ini. Pengujian menyeluruh tetap ditunda sampai seluruh implementasi selesai sesuai keputusan proyek.
