# CBT-HERO — Audit Penyimpanan Lokal, Cache, dan Pemulihan Jawaban Client

Tanggal: 10 Desember 2026  
Branch: `feat/psychology-report-exports-spec`  
Cakupan: IndexedDB answer store, mutation queue, cache paket, renderer debounce, tab lock, dan cleanup setelah finalisasi.  
Status: SOURCE REVIEW COMPLETE — NO ADDITIONAL SOURCE FIX IDENTIFIED / RUNTIME VERIFICATION PENDING.

## 1. Penyimpanan jawaban lokal

File `assets/js/exam-answer-store.js`:
- Jawaban dan mutation queue ditulis dalam satu transaksi IndexedDB.
- Setiap jawaban menaikkan `client_revision` dan mendapat mutation ID baru.
- Mutation lama untuk item yang sama dikoalesensikan sebelum mutation terbaru dimasukkan.
- Bila transaksi gagal, UI dikunci dan peserta diberi pesan bahwa jawaban belum tersimpan; tidak menampilkan status sukses palsu.
- Event `cbt:answer-saved` baru dikirim setelah transaksi selesai.

File `assets/js/exam-renderer.js`:
- Input teks memakai debounce 400 ms.
- `flushPending()` mengosongkan timer, memasukkan snapshot tertunda ke write chain, lalu menunggu seluruh write chain selesai.
- Navigasi soal, submit, visibilitychange, dan pagehide memanggil flush sehingga input yang sedang debounce tidak sengaja ditinggalkan.
- MOST_LEAST menyimpan pasangan parsial sebagai draft; pemeriksaan answered hanya true bila kedua pilihan berbeda.

## 2. Coalescing mutation dan ACK in-flight

- `syncOnce()` hanya mengizinkan satu request sync aktif pada satu tab.
- Saat jawaban baru dibuat ketika mutation sebelumnya sedang in-flight, antrean lama untuk item tersebut dapat diganti oleh mutation terbaru. ACK untuk mutation lama tidak menghapus mutation baru karena queue dicari berdasarkan mutation ID.
- Update server_revision pada answer_store hanya dilakukan jika revision lokal tidak lebih baru dari ACK. Jawaban lokal yang lebih baru tidak tertimpa oleh ACK lama.
- ACK accepted menghapus queue; permanent rejection menghapusnya dari antrean retry dan menyimpan riwayat penolakan; rejection yang dapat diperbaiki seperti `REANSWER_REQUIRED` tetap dapat dicoba ulang.
- Batch tanpa ACK atau dengan rejection retryable tetap berada di queue.

## 3. Cache dan refresh

File `assets/js/exam-bootstrap.js`:
- Bootstrap jaringan menulis metadata Attempt, question cache, media manifest, jawaban server, dan runtime state.
- Cache soal diganti dari Prepared Assignment terbaru; answer_store lokal tidak dihapus.
- Jawaban server tidak menimpa row lokal dengan client_revision yang lebih tinggi.
- Bila bootstrap jaringan gagal secara non-authoritative, client mencoba memulihkan paket dari IndexedDB.
- Cache recovery hanya berjalan untuk Attempt yang status terakhirnya ACTIVE; Attempt terminal tidak dapat dilanjutkan hanya dari cache.
- Status server authoritative yang menolak akses menandai runtime state BLOCKED dan mengunci client.

## 4. Tab lock dan media

- `exam-tab-lock.js` memakai localStorage heartbeat, BroadcastChannel PROBE/ALIVE, storage event fallback, dan pageshow re-check untuk mencegah dua tab aktif pada Attempt yang sama.
- `exam-media.js` hanya menandai media sebagai cached setelah Blob benar-benar tersimpan ke IndexedDB. Kegagalan prefetch tidak mengubah jawaban peserta.
- Server tetap menjadi otoritas client UUID/generation; tab lock adalah perlindungan tambahan pada browser, bukan pengganti validasi server.

## 5. Cleanup setelah finalisasi

- `exam-submit.js` baru menjalankan cleanup setelah endpoint FINALIZE berhasil.
- Cleanup menghapus metadata, question cache, answer store, sync queue, media manifest/cache, runtime state, dan localStorage identity dalam satu transaksi IndexedDB (diikuti penghapusan localStorage).
- Jika FINALIZE gagal atau masih offline, cleanup tidak dijalankan; timeout pending, finish idempotency key, dan finish reason tetap tersimpan untuk retry.
- Client mengunci input ketika timeout pending, sehingga jawaban tidak terus berubah setelah waktu habis.

## 6. Temuan dan keputusan audit

Tidak ditemukan cacat source-level baru yang cukup kuat untuk diubah pada pembacaan ini. Pola write transaction, debounce flush, mutation coalescing, ACK revision guard, cache recovery, terminal status guard, dan cleanup setelah finalisasi tampak konsisten.

Area yang tetap memerlukan pengujian runtime:
- Dua tab bersamaan dengan BroadcastChannel aktif/nonaktif dan localStorage diblokir.
- Refresh saat ada mutation in-flight, kemudian reconnect dan replay.
- IndexedDB quota/full/private mode serta transaction abort.
- Browser menutup paksa tepat setelah input teks sebelum debounce selesai.
- Cache lama dengan jawaban lokal lebih baru daripada server.
- Finalize sukses tetapi redirect gagal; pastikan server idempotency replay dan client recovery tidak menghapus data sebelum hasil terkonfirmasi.
- Browser BFCache/pagehide/pageshow.
- Perbedaan perilaku browser desktop yang ditargetkan.

## 7. Kesimpulan

Audit client-side storage/cache selesai pada level source. Tidak ada source fix tambahan pada batch ini karena tidak ada temuan yang terbukti cukup untuk mengubah perilaku tanpa uji runtime. Status: **SOURCE REVIEW COMPLETE / RUNTIME ACCEPTANCE PENDING**. Ujicoba Menyeluruh tetap ditunda sampai seluruh implementasi selesai.
