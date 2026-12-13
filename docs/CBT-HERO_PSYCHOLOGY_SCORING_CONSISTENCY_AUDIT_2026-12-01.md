# CBT-HERO — Audit Konsistensi Hasil Scoring Psikologi

Tanggal: 2026-12-01  
Branch: `feat/batch-5h-psychology-authoring`  
Status: audit statis dan hardening kontrak; belum merupakan PASS pengujian end-to-end.

## Alur yang diperiksa

1. Validasi respons di `PsychologyAnswerService`.
2. Perhitungan snapshot di `PsychologyScoringService`.
3. Koreksi nilai melalui `ManualOverrideService`.
4. Snapshot hasil melalui `ResultSnapshotService`.
5. Finalisasi grup Jadwal utama dan Susulan melalui `ResultFinalizationService`.
6. Daftar hasil, statistik deskriptif, detail, antrean penilaian, dan CSV melalui `PsychologyResultService`.
7. Preflight instrumen di `PsychologyInstrumentService`.

## Kontrak scoring yang terkonfirmasi

- MATRIX: skor dihitung dari baris `psych_scoring_matrix`; dimensi diambil dari `psych_dimension_id` pada matriks.
- MANUAL: respons objektif yang dipilih menunggu koreksi; skor manual dialokasikan menggunakan `psych_version_item_dimension` yang dibekukan di Preparation.
- WRITTEN/TEXT: teks kosong menjadi AUTO_ZERO; teks terisi menunggu koreksi manual. Skor manual dialokasikan menggunakan bobot dimensi yang dibekukan.
- Skor total adalah penjumlahan skor item mentah; tidak dilakukan normalisasi otomatis.
- Nilai norma memakai kunci populasi yang dibekukan, hanya exact-match; tidak ada fallback ke norma umum.
- Snapshot FINAL hanya dapat dibuat ketika `scoring_status=COMPLETE` dan `final_score` tidak null.
- Finalisasi root memeriksa seluruh Attempt FINISHED pada grup root dan menolak bila ada scoring belum lengkap atau versi instrumen tidak sama.
- Koreksi manual membuat snapshot baru dan dicatat dalam `score_adjustment_log` serta audit log.

## Temuan dan perubahan

### PSY-SC-01 — Koreksi manual MATRIX dapat terlihat berhasil tetapi tidak mengubah hasil

Sebelumnya endpoint koreksi manual bersama menerima semua response Psychology. Untuk item model MATRIX, `ManualOverrideService` menyimpan `effective_score`, tetapi `PsychologyScoringService` menghitung ulang dari matriks dan mengabaikan `effective_score`. Ini menciptakan respons sukses yang tidak merepresentasikan perubahan skor.

**Diperbaiki** di `app/Services/ManualOverrideService.php`:
- Koreksi hanya diizinkan untuk respons TEXT terisi atau instrumen dengan scoring model MANUAL.
- Jawaban kosong tidak dapat diberi nilai manual.
- Item MATRIX objektif ditolak dengan kode `MANUAL_SCORING_NOT_APPLICABLE`.
- Metadata response mode dan scoring model diambil dari Prepared Assignment/version yang menjadi sumber Attempt.

### PSY-SC-02 — Preflight belum menolak aturan matriks ganda

Answer Sync sudah fail-closed terhadap duplikasi tuple (opsi, dimensi), tetapi preflight publikasi belum menolak konfigurasi yang sama. Akibatnya instrumen dapat lolos publikasi, namun peserta kemudian ditolak ketika menjawab.

**Diperbaiki** di `app/Services/PsychologyInstrumentService.php`:
- Preflight mendeteksi duplikasi pasangan `psych_option_id + psych_dimension_id`.
- Preflight menolak matriks yang menunjuk opsi di luar revisi item.
- Preflight menolak response role yang tidak dikenal.
- Validasi reverse scoring tetap fail-closed.

### PSY-SC-03 — Pemetaan dimensi MATRIX dapat menyesatkan

Pemetaan item-level `psych_version_item_dimension` tidak dipakai untuk item OBJECTIVE dengan scoring model MATRIX. Sumber dimensi sebenarnya adalah matriks opsi. Preflight kini mengeluarkan peringatan bila mapping item-level tersebut terisi, agar operator tidak mengira mapping itu memengaruhi hasil.

**Diperbaiki**: preflight mengembalikan `warnings` yang sebelumnya telah dibentuk tetapi tidak disertakan dalam response. UI authoring sudah memiliki renderer untuk daftar warning.

### PSY-SC-04 — Detail snapshot lama masih dapat dibuka setelah digantikan

Daftar hasil dan ekspor sudah memakai `official_result_pointer`, tetapi endpoint detail sebelumnya hanya memvalidasi bahwa snapshot berasal dari Attempt Psikologi di grup root yang sama. Snapshot lama dari Attempt yang sudah digantikan Susulan, atau snapshot sebelum koreksi terakhir pada Attempt yang sama, masih dapat dibuka jika ID-nya diketahui.

**Diperbaiki** di `app/Services/PsychologyResultService.php`:
- Endpoint detail kini mensyaratkan pasangan root + Attempt + snapshot yang tepat sama dengan `official_result_pointer`. Snapshot yang sudah tidak menjadi hasil resmi ditolak sebagai tidak ditemukan.
- Daftar dan ekspor kini memastikan Attempt memang berada di root yang ditunjuk pointer.
- Daftar dan ekspor memastikan snapshot yang ditunjuk benar-benar milik Attempt pada pointer tersebut; pointer yang tidak konsisten tidak akan menggabungkan identitas peserta dengan snapshot milik Attempt lain.

Dampak yang diharapkan: satu peserta hanya memiliki satu hasil resmi pada satu grup Jadwal; setelah Attempt Susulan atau koreksi menghasilkan snapshot terbaru, detail hasil lama tidak lagi dapat diperlakukan sebagai hasil resmi. Riwayat audit tetap menyimpan jejak perubahan.

## Catatan yang sengaja dipertahankan

- Negative points pada matriks tidak di-clamp; kontrak saat ini membolehkan nilai tersebut.
- `normalized_score` tetap null karena model norma hanya menyimpan rentang skor/kategori/interpretasi, bukan rumus konversi.
- MATRIX dan MANUAL tetap dua model berbeda; tidak ada fallback diam-diam dari satu model ke model lain.
- Skor item dan total tidak diubah menjadi persentase tanpa formula resmi instrumen.

## Batas audit

Belum dilakukan pengujian database nyata, PHP lint, API, transaksi, concurrency, maupun perbandingan angka hasil secara end-to-end untuk kombinasi MATRIX/MANUAL, pilihan tunggal/jamak, TEXT, norma, koreksi, Susulan, dan finalisasi. Perubahan kode belum boleh dinyatakan lulus uji menyeluruh.
