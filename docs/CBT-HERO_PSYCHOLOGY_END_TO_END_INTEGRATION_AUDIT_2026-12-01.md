# CBT-HERO — Audit Integrasi Akhir Seluruh Alur Psikologi

Tanggal: 2026-12-01  
Branch: `feat/batch-5h-psychology-authoring`  
Status: audit statis lintas layanan; bukan hasil Ujicoba Menyeluruh.

## Cakupan audit

1. Authoring instrumen, section, item, revisi, opsi, matriks skor, dimensi, norma, media.
2. Preflight, publikasi versi, fingerprint, dan penguncian versi saat Preparation.
3. Preparation assignment, snapshot populasi, media manifest, dan validasi ulang saat START.
4. START Attempt, kepemilikan peserta, urutan ujian, Susulan, dan replacement.
5. Renderer Psychology, Answer Sync, validasi response, ACK/idempotensi, deadline, dan penyimpanan offline.
6. Scoring MATRIX/MANUAL/TEXT, dimensi, norma populasi, koreksi manual, snapshot, dan finalisasi.
7. Pointer hasil resmi, daftar/detail, statistik agregat, antrean pending scoring, audit history, dan CSV.
8. Permission akses hasil sensitif Psikologi.

## Hasil integrasi yang terkonfirmasi secara statis

### A. Authoring → versi instrumen

- Section hanya menerima pasangan section type dan response mode yang didukung.
- Versi memiliki fingerprint yang mencakup struktur instrumen, revisi item, opsi, matriks, pemetaan dimensi, media, dan norma.
- Preflight menolak item/opsi/matriks yang tidak konsisten, dimensi di luar versi, duplikasi aturan matriks, dan reverse scoring yang belum memiliki kontrak rumus.
- Publikasi hanya dapat dilakukan pada versi DRAFT yang lulus preflight.
- Versi yang digunakan Preparation dikunci; perubahan berikutnya dilakukan melalui versi baru, bukan mengubah versi yang sedang dipakai.
- Pembuatan versi baru menyalin struktur dan referensi revisi dari versi sebelumnya sehingga perubahan baru dapat dikerjakan tanpa memodifikasi versi lama.

### B. Versi → Preparation

- Preparation hanya menerima versi READY/LOCKED dengan fingerprint.
- Assignment menyimpan instrument version, fingerprint, population key, target mode, dan snapshot struktur item.
- Item dan media manifest dibangun dari versi yang telah dipublikasikan.
- Perubahan sumber sebelum Attempt digunakan dapat membuat assignment stale; assignment yang telah digunakan mempertahankan snapshot-nya.
- Untuk Susulan, target mode dan ID Attempt yang digantikan menjadi bagian fingerprint assignment.
- START mengambil assignment READY yang cocok dengan versi/fingerprint/target saat itu; assignment tidak cukup hanya berstatus READY.

### C. Preparation → Attempt → Answer Sync

- START memvalidasi domain jadwal, status versi, waktu mulai, access state, membership, kredensial, target Susulan, urutan ujian, lock Attempt aktif, dan assignment.
- Attempt mengikat peserta, membership, jadwal root, assignment, versi client/generation, deadline, serta snapshot identitas peserta.
- Psychology Answer Sync memvalidasi response berdasarkan response mode dan opsi dari revisi item yang dibekukan.
- MATRIX menolak konfigurasi reverse/duplikasi yang belum didukung sebelum ACK; pilihan yang tidak termasuk opsi revisi ditolak.
- TEXT membatasi panjang jawaban; jawaban kosong menjadi AUTO_ZERO dan jawaban terisi menjadi PENDING_MANUAL.
- Kontrak Answer Sync umum menyediakan idempotensi mutation, validasi revision, pemeriksaan ownership, batas deadline server, dan ACK per mutation.
- Renderer menyimpan jawaban dan antrean sync secara lokal; kegagalan penyimpanan lokal mengunci input agar jawaban yang belum tersimpan tidak dianggap aman.

### D. Attempt → scoring

- PsychologyScoringService menghitung ulang dari jawaban dan data instrumen/assignment yang dibekukan, bukan mempercayai skor kiriman browser.
- MATRIX menghitung skor dari opsi dan dimensi pada matriks.
- MANUAL/TEXT memerlukan koreksi untuk respons terisi; respons kosong mengikuti AUTO_ZERO.
- Alokasi dimensi untuk MANUAL/TEXT memakai pemetaan dimensi yang dibekukan di assignment.
- Koreksi manual tidak menerima MATRIX objective yang tidak menggunakan effective_score sebagai sumber scoring.
- Snapshot menyimpan skor item, dimensi, status scoring, versi instrumen, population key, dan hasil norma yang cocok.
- Norm matching menggunakan exact population key; tidak ada fallback diam-diam ke norma umum.
- normalized_score tetap NULL karena tabel norma saat ini menyimpan rentang/kategori/interpretasi, bukan rumus konversi angka.

### E. Scoring → hasil resmi

- Attempt selesai menghasilkan snapshot provisional.
- Koreksi membuat snapshot baru dan log perubahan dalam satu transaksi.
- Pointer resmi mengarah ke snapshot terbaru dari Attempt yang dipilih; koreksi Attempt yang sama memperbarui snapshot pointer, sedangkan Attempt lama tidak dapat menggantikan Attempt yang lebih baru.
- Finalisasi root menolak Attempt aktif dan scoring yang belum COMPLETE; hanya Attempt FINISHED yang difinalkan.
- Finalisasi menandai root dan jadwal anak sebagai FINAL dalam transaksi yang sama dengan snapshot final dan pointer.
- Hasil Psikologi terpisah dari Live Scoring akademik dan ekspor akademik.
- Daftar, detail, dan ekspor Psikologi memeriksa hubungan pointer, Attempt, snapshot, dan versi instrumen.
- Statistik yang disajikan merupakan statistik deskriptif skor mentah; bukan diagnosis atau interpretasi klinis.

### F. Permission dan audit

- Akses daftar hasil, detail respons individual, scoring, ekspor, finalisasi, dan audit history dipisahkan melalui permission Psikologi.
- Role yang hanya boleh melihat hasil agregat tidak menerima baris individual dan ID snapshot.
- Aktivitas melihat hasil, koreksi, ekspor, dan finalisasi dicatat melalui audit log.
- Audit history membatasi data yang ditampilkan dan tidak mengembalikan before/after JSON sensitif.

## Temuan / batas implementasi yang harus dipertahankan secara eksplisit

1. **Verifikasi Exambro APK belum tersedia.** Jadwal yang mewajibkan Exam Browser ditolak dengan `EXAM_BROWSER_VERIFIER_UNAVAILABLE`. Ini fail-closed yang benar sampai APK dan challenge verifier server dibuat. Jangan menggantinya dengan pemeriksaan string proof non-kriptografis.
2. **Uji browser fullscreen dan pause/resume belum menjadi pengganti Exambro Android.** Desktop memakai mekanisme fullscreen browser yang sudah dibangun; perilaku browser/OS perlu diverifikasi saat Ujicoba Menyeluruh.
3. **Norma saat ini kategorikal.** `normalized_score` tetap NULL sampai rumus konversi ditetapkan secara eksplisit untuk instrumen terkait.
4. **Analisis psikometri lanjutan dan template laporan interpretatif khusus instrumen belum termasuk kontrak yang tersedia.** Output saat ini adalah skor mentah, dimensi, kategori/interpretasi norma yang cocok, statistik deskriptif, dan CSV.
5. **Reverse scoring belum didukung.** Preflight dan Answer Sync menolak konfigurasi tersebut; jangan mengaktifkan tanpa formula, skala, dan tes konsistensi.
6. **Advanced rubric/sub-dimension scoring belum menjadi model generik.** Scoring MANUAL/TEXT menggunakan max point item dan pembagian bobot dimensi yang dibekukan.

## Kesimpulan

Tidak ditemukan cacat integrasi lintas layanan tambahan yang cukup terkonfirmasi untuk membenarkan perubahan kode pada audit statis ini. Temuan terdahulu dan perbaikannya tercatat dalam:
- `CBT-HERO_PSYCHOLOGY_SCORING_CONSISTENCY_AUDIT_2026-12-01.md`
- `CBT-HERO_PSYCHOLOGY_ATTEMPT_REPLACEMENT_AUDIT_2026-12-01.md`
- `CBT-HERO_PSYCHOLOGY_POINTER_CORRECTION_FINALIZATION_AUDIT_2026-12-01.md`
- `CBT-HERO_ANSWER_SYNC_PSYCHOLOGY_VALIDATION_AUDIT_2026-12-01.md`
- `CBT-HERO_ANSWER_SYNC_RENDERER_OFFLINE_AUDIT_2026-12-01.md`

Dengan audit ini, tiga putaran audit statis terencana selesai. Status ini **bukan** klaim bahwa sistem telah lulus pengujian menyeluruh.

## Tahap berikutnya — Ujicoba Menyeluruh

Wajib dilakukan sebelum deployment:
- PHP lint seluruh file yang berubah.
- JavaScript syntax lint seluruh modul yang berubah.
- Jalankan seluruh upgrade SQL sesuai urutan dependensi pada database bersih dan database hasil pemulihan.
- Uji preflight/publish/version immutability dan fingerprint.
- Uji Preparation chunking, replay idempotensi, stale/rebuild, perubahan rombel, media manifest.
- Uji START, target Susulan, replacement berantai, urutan ujian, satu Attempt aktif, dan race/concurrency.
- Uji Answer Sync: validasi setiap response mode, duplicate/replay, ACK campuran, stale revision, deadline, offline/reconnect, dan kegagalan IndexedDB.
- Uji scoring MATRIX/MANUAL/TEXT, skor negatif matriks, blank response, manual correction, norm exact-match, dan pending scoring.
- Uji finalisasi, koreksi sebelum/sesudah FINAL, pointer, snapshot lama, ekspor CSV, permission, serta audit history.
- Uji desktop fullscreen exit/restore, pause/resume, dan batas waktu.
- Uji Exambro hanya setelah APK dan server challenge verifier tersedia.

Semua item pengujian di atas masih berstatus BELUM DIUJI pada audit ini.
