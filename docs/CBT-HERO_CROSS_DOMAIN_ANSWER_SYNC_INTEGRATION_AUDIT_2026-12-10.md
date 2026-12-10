# CBT-HERO — Audit Integrasi Akademik–Psikologi dan Answer Sync

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
Cakupan: Audit integrasi terakhir lintas domain pada jalur Attempt, Answer Sync, scoring, Susulan, pointer hasil, dan finalisasi.  
Status: SOURCE AUDIT + SOURCE FIXES COMMITTED — RUNTIME VERIFICATION PENDING.

## 1. Pemisahan domain Akademik dan Psikologi

- `AnswerSyncService` menentukan domain dari Attempt yang dimiliki peserta, bukan dari input domain client.
- Attempt Akademik memuat item dari `soal_revision` dan menggunakan `AcademicAnswerService`.
- Attempt Psikologi memuat item dari `psych_item_revision`, metadata runtime dari Prepared Assignment, dan menggunakan `PsychologyAnswerService`.
- Kedua domain berbagi mekanisme ownership, client UUID/generation, server sync revision, mutation ledger, ACK, deadline otoritatif, dan batas item pada Prepared Assignment.
- Snapshot akhir tetap dipisahkan: `AcademicScoringService` untuk Akademik dan `PsychologyScoringService` untuk Psikologi.
- Finalisasi root memeriksa domain serta versi instrumen semua Attempt dalam grup Jadwal Psikologi sebelum menghitung ulang dan membuat snapshot FINAL.

## 2. Temuan AS-06 — reason partial ACK hilang

### Temuan
Pada beberapa cabang penolakan di `AnswerSyncService::processMutation()`, kode mengembalikan:

```php
return $baseAck + ['reason' => 'INVALID_MUTATION', ...];
```

Namun `$baseAck` sudah memiliki key `reason => null`. Operator array `+` PHP mempertahankan key dari array sebelah kiri, sehingga alasan penolakan baru tidak pernah menggantikan nilai null.

Cabang yang terdampak:
- Mutation bukan array.
- Format mutation tidak valid.
- Item tidak berada dalam Prepared Assignment Attempt.

ACK tetap berstatus `accepted=false`, tetapi client tidak menerima alasan yang benar. Ini melemahkan penanganan partial ACK dan pesan pemulihan jawaban.

### Perbaikan
Ketiga cabang sekarang mengisi `$baseAck['reason']` terlebih dahulu, baru mengembalikan ACK. Cabang penolakan lain yang sudah mengisi reason secara eksplisit tetap dipertahankan.

Commit: `a0cc61e04aa8b335abbe438e2b3ed002efb4e4ae`.

## 3. Temuan PS-ML-01 — pasangan MOST_LEAST parsial dapat dianggap scoring COMPLETE

### Temuan
`PsychologyAnswerService` memang menerima pasangan Most/Least parsial sebagai draft dengan auto score nol. Namun `PsychologyScoringService::scoreMostLeastSnapshot()` mengembalikan raw score nol dan tidak memberi sinyal bahwa satu sisi masih kosong. Akibatnya, loop scoring dapat tetap mempertahankan flag global `$complete=true`, sehingga hasil instrumen berpotensi menjadi COMPLETE walaupun pasangan MOST_LEAST baru diisi sebagian.

Hal ini tidak sesuai kontrak: pasangan hanya lengkap bila Most dan Least keduanya ada dan berbeda; pasangan parsial tetap draft dan kontribusi skornya nol.

### Perbaikan
Pada saat snapshot menghitung item MOST_LEAST, bila tepat satu sisi terisi, kontribusi raw tetap nol tetapi flag keseluruhan scoring menjadi incomplete. Respons kosong (kedua sisi null) tetap diperlakukan sebagai unanswered/AUTO_ZERO dan tidak disamakan dengan pasangan parsial.

Perbaikan berada di `PsychologyScoringService::snapshot()`.

Commit perbaikan akhir: `70cb24209a4057782441a7f4df408d88365c7d2d`.

## 4. Siklus Susulan dan hasil resmi

Source yang ditelusuri:
- `AttemptStartService::start()`
- `AttemptFinalizeService::finalize()`
- `ResultSnapshotService::create()`
- `ResultFinalizationService::finalize()`
- `PsychologyScoringService::snapshot()`
- `AcademicScoringService::snapshot()`

Kontrak yang terlihat konsisten pada source:
- START mengunci root Jadwal sebelum child/Susulan, sejalan dengan finalisasi.
- Replacement hanya dapat menggantikan Attempt FINISHED terbaru; Attempt lama menjadi SUPERSEDED dalam transaksi START.
- AttemptFinalize memproses Attempt aktif, menghitung snapshot sesuai domain, mengubah status menjadi FINISHED, lalu membuat snapshot dan pointer dalam transaksi yang sama.
- ResultSnapshotService memvalidasi konteks Attempt Psikologi dari database sebelum insert: FINISHED, root MAIN, hubungan root/Susulan, Kegiatan, dan membership peserta.
- Pointer resmi tidak mundur ke Attempt ID lebih rendah; rescore Attempt lama tidak dapat mengganti hasil Susulan yang lebih baru.
- Finalisasi root menolak Attempt ACTIVE, memvalidasi pointer Psikologi yang ada, menghitung ulang Attempt FINISHED, dan menolak scoring yang belum COMPLETE.
- Attempt SUPERSEDED tidak ikut diproses sebagai Attempt FINISHED pada finalisasi root.

## 5. Batas audit

- Source client/browser yang mengelola antrean mutation belum diverifikasi secara lengkap pada audit ini. Pemeriksaan bahwa client hanya menghapus mutation yang ACK accepted dan mempertahankan yang ditolak tetap wajib.
- Belum dibuktikan melalui DB fixture bahwa skor MATRIX Answer Sync sama dengan skor snapshot untuk seluruh tipe respons valid.
- Belum dijalankan uji pasangan MOST_LEAST kosong, parsial, lengkap, pilihan sama, dan opsi tidak dikenal melalui API hingga hasil final.
- Belum dijalankan uji replacement Susulan berantai dan pointer resmi di MariaDB.
- Belum dijalankan PHP lint, PHPUnit, SQL upgrade, browser/offline retry, atau concurrency test.

## 6. Checklist sebelum Ujicoba Menyeluruh

- [ ] Uji unit regresi ACK untuk INVALID_MUTATION, ITEM_NOT_ASSIGNED, ANSWER_INVALID, TIME_EXPIRED, dan DUPLICATE_ACK.
- [ ] Uji API Answer Sync Akademik dan Psikologi, termasuk batch campuran accepted/rejected.
- [ ] Uji client: mutation rejected tidak dihapus; mutation accepted tidak dikirim sebagai perubahan baru; retry memakai mutation ID dan payload yang sama.
- [ ] Uji MOST_LEAST empty/partial/complete dan pastikan partial membuat scoring status IN_PROCESS serta final_score null.
- [ ] Bandingkan hasil auto score pada Answer Sync dengan hasil snapshot untuk MATRIX SINGLE_CHOICE, MULTIPLE_CHOICE, dan MOST_LEAST.
- [ ] Uji Attempt utama → Susulan replacement → Susulan replacement berikutnya → official pointer → finalisasi.
- [ ] Uji role permission pada endpoint scoring generik dan Psikologi.
- [ ] Jalankan lint, PHPUnit, SQL preflight/upgrade yang diperlukan, dan acceptance runtime setelah seluruh implementasi selesai.

## Kesimpulan

Dua cacat source-level ditemukan dan diperbaiki pada audit ini: alasan penolakan partial ACK yang hilang, serta pasangan MOST_LEAST parsial yang dapat membuat scoring dianggap lengkap. Jalur pemisahan domain Akademik/Psikologi, penggantian Attempt, snapshot, pointer resmi, dan finalisasi konsisten pada pembacaan source dalam cakupan ini. Status keseluruhan tetap **SOURCE AUDIT COMPLETE / RUNTIME VERIFICATION PENDING**.