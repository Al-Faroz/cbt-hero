# CBT-HERO — Audit Renderer, Local Storage, ACK, Reconnect, dan Rekonstruksi Scoring

Tanggal: 2026-12-01  
Branch: `feat/batch-5h-psychology-authoring`  
Status: audit kode statis dan hardening terpilih; belum merupakan hasil uji end-to-end.

## Cakupan yang ditelusuri

- `app/Views/participant/attempt/workspace.php`
- `assets/js/exam-db.js`
- `assets/js/exam-runtime-state.js`
- `assets/js/exam-answer-store.js`
- `assets/js/exam-bootstrap.js`
- `assets/js/exam-renderer.js`
- `assets/js/exam-sync.js`
- `assets/js/exam-fullscreen-guard.js`
- `assets/js/exam-submit.js`
- `app/Services/AnswerSyncService.php`
- `app/Services/PsychologyAnswerService.php`
- `app/Services/AttemptBootstrapService.php`
- `app/Services/AttemptFinalizeService.php`
- `app/Services/PsychologyRuntimeItemService.php`
- `app/Services/QuestionRuntimeItemService.php`

## Kontrak yang terkonfirmasi dari pembacaan kode

1. **Penyimpanan lokal** menggunakan Dexie/IndexedDB, dengan tabel terpisah untuk paket soal, jawaban, antrean mutation, media, metadata Attempt, dan state runtime.
2. **Urutan simpan**: jawaban lokal dan mutation queue ditulis dalam satu transaksi IndexedDB. Status “Tersimpan di perangkat” baru ditampilkan setelah transaksi selesai.
3. **Debounce uraian/isian**: renderer menahan input selama 400 ms dan `flushPending()` menunggu rantai penulisan selesai sebelum navigasi, revisi soal, atau finalisasi.
4. **Penggantian jawaban sebelum ACK**: mutation antrean lama untuk item yang sama diganti mutation terbaru. Jika mutation lama sedang diproses server, ACK lama tidak menghapus mutation baru karena identitas mutation berbeda.
5. **ACK**: client menghapus mutation hanya untuk ACK diterima atau alasan penolakan permanen yang dikenali. Mutation tanpa ACK atau penolakan sementara tetap dicoba kembali dengan mutation ID yang sama.
6. **Reconnect**: event `online` memicu sync antrean dan status server. Pemeriksaan status berkala dilakukan setiap 30 detik.
7. **Bootstrap online/offline**: paket server disimpan ke IndexedDB; jawaban lokal dengan client revision lebih tinggi tidak ditimpa jawaban server yang lebih lama. Ketika jaringan gagal non-otoritatif, client dapat membuka paket cache.
8. **Finalisasi**: client flush input tertunda, menguras antrean sync, lalu mengirim finalize dengan idempotency key yang disimpan di runtime state. Cache lokal dibersihkan hanya setelah server mengonfirmasi finalisasi.
9. **Psikologi**: runtime memetakan SINGLE_CHOICE/MULTIPLE_CHOICE/TEXT ke kontrol renderer PG/PG_KOMPLEKS/URAIAN. Payload `selected` dan `text` konsisten dengan validasi PsychologyAnswerService.
10. **Fullscreen browser**: keluar fullscreen mengunci input secara lokal, meminta pause ke server, dan hanya membuka tombol lanjut setelah pause terkonfirmasi. Resume memerlukan fullscreen aktif dan validasi server.

## Temuan dan hardening

### ASR-01 — Kegagalan transaksi IndexedDB sebelumnya tidak ditangani secara eksplisit

Sebelumnya, kegagalan `db.transaction()` pada `CbtExamAnswerStore.save()` hanya menghasilkan Promise rejection. Tidak ada state UI yang secara tegas menyatakan bahwa jawaban gagal disimpan. Ini berisiko membuat peserta mengira jawaban aman, padahal transaksi lokal gagal.

**Perbaikan diterapkan** pada `assets/js/exam-answer-store.js`:
- tangkap kegagalan transaksi;
- kunci input;
- tampilkan overlay “Jawaban belum tersimpan”;
- tampilkan status sync gagal;
- emit event `cbt:local-storage-error`;
- lempar ulang error agar pemanggil tidak menganggap penyimpanan berhasil.

Prinsip: jika IndexedDB gagal, client tidak boleh berpura-pura bahwa jawaban sudah tersimpan.

### ASR-02 — Penolakan permanen ACK tetap menjadi catatan lokal

Mutation dengan alasan permanen seperti `ANSWER_INVALID`, `STALE_REVISION`, `TIME_EXPIRED`, atau `IDEMPOTENCY_CONFLICT` dikeluarkan dari antrean retry dan dicatat di `runtime_state.rejected_mutations`. Jawaban lokal tetap ada untuk diagnostik/tampilan, tetapi tidak boleh disamakan dengan jawaban yang diterima server. Status sync menampilkan jumlah jawaban ditolak.

Catatan: finalisasi tetap mengikuti keputusan server dan snapshot hanya menggunakan data server. Uji UX perlu memastikan operator/peserta dapat memahami indikator penolakan sebelum menyelesaikan ujian.

### ASR-03 — Pemulihan koneksi dan replay

Mutation yang belum mendapat ACK tidak diganti ID ketika retry. Ini sesuai kontrak idempotensi server. Jika respons HTTP hilang setelah commit server, replay mutation yang sama dapat memperoleh ACK duplikat tanpa menggandakan jawaban.

### ASR-04 — Batas audit statis

Belum dilakukan simulasi browser/IndexedDB, offline paksa, storage quota, tab ganda, kehilangan respons setelah server commit, partial ACK, reconnect, deadline, atau finalisasi bersamaan. Belum dilakukan PHP lint, JS runtime test, maupun pengujian database pada branch ini.

## Status

- Audit pembacaan source: selesai untuk modul yang tercantum.
- Hardening ASR-01: diterapkan pada branch PR #7.
- Uji menyeluruh: ditunda sesuai urutan kerja proyek; jangan anggap PASS sebelum pengujian integrasi dijalankan.
