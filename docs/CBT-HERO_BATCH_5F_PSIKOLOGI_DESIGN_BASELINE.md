# CBT-HERO — Rancangan Domain Ujian Psikologi (Batch 5F)

Status: DESIGN BASELINE — belum implementasi dan belum acceptance-tested  
Tanggal: 2026-11-30  
Basis: keputusan ruang lingkup proyek dan diskusi Ujian Psikologi sebelumnya

## 1. Keputusan arsitektur yang sudah dikunci

1. Ujian Psikologi adalah domain/engine tersendiri; tidak dipaksakan menjadi variasi tipe soal akademik.
2. UI pengelolaan bank/instrumen dapat memakai satu pintu navigasi, tetapi aturan internal, struktur data, validasi, penyajian, scoring, norma, dan laporan Psikologi terpisah dari akademik.
3. Randomisasi akademik tidak otomatis berlaku pada instrumen Psikologi. Urutan, pengelompokan, dan aturan penyajian mengikuti konfigurasi instrumen.
4. Urutan kelompok yang telah disepakati: kelompok objektif lebih dahulu, kemudian kelompok isian.
5. Lifecycle operasional tetap memakai fondasi CBT-HERO: Jadwal, Preparation, START/RESUME, Attempt, monitoring, pause/resume, finalisasi, dan audit.
6. Kebijakan client tetap konsisten: Android memakai Exambro APK CBT-HERO; desktop memakai browser dengan auto-fullscreen. Keluar fullscreen membuat Attempt PAUSED dan peserta baru dapat melanjutkan setelah fullscreen dipulihkan serta server mengonfirmasi resume.
7. Ujicoba Menyeluruh baru dilakukan setelah alur Akademik dan Psikologi selesai dibangun.

## 1A. Integrasi Psikologi parsial yang sudah terdeteksi pada source

Source saat ini memiliki referensi `psych_instrument_id` pada jalur Attempt/Jadwal, tetapi belum merupakan dukungan runtime lengkap:
- `JadwalService` membatasi pilihan Kegiatan/Bank ke `AKADEMIK`, sedangkan `PreparationService` membangun assignment dari Bank Soal akademik.
- `AttemptStartService` menolak jadwal non-AKADEMIK, jadwal tanpa Bank Soal, dan jadwal dengan `psych_instrument_id`.
- `AttemptFinalizeService` (termasuk force finish) masih memanggil `AcademicScoringService` untuk membuat snapshot.
- `ResultSnapshotService` saat ini menulis `result_type = ACADEMIC`.
- `ResultFinalizationService` menolak jadwal yang memiliki `psych_instrument_id`.
- Route manager/participant untuk katalog instrumen, Preparation Psikologi, dan laporan Psikologi belum terlihat pada `app/Config/Routes.php`.

Karena itu Batch 5F harus mengaudit schema dan seluruh referensi `psych_instrument_id` sebelum mengubah struktur. Hook yang sudah ada dipertahankan sampai dependency-nya dipahami. Jalur Psikologi harus memiliki resolver dan scoring/result snapshot tersendiri; jangan mengirim hasil Psikologi ke pipeline snapshot akademik.

## 2. Batas domain

### Core bersama
- autentikasi peserta dan manager;
- Jadwal, target peserta, urutan ujian, token, Preparation;
- identitas Attempt, client UUID/generation, idempotency;
- status ACTIVE/PAUSED/FINISHED dan kontrol akses;
- Fullscreen Guard, event log, monitoring;
- sinkronisasi, finalisasi, dan infrastruktur export.

### Domain Psikologi tersendiri
- katalog instrumen dan versi instrumen;
- bagian/kelompok (section) dan urutan bagian;
- dimensi/subskala bila instrumen menggunakannya;
- item/pernyataan, stimulus, petunjuk, dan media;
- tipe respons objektif dan isian sesuai kebutuhan instrumen;
- kunci, bobot, reverse scoring, serta aturan validasi respons;
- rumus skor mentah dan transformasi skor;
- norma/referensi interpretasi yang terikat versi dan populasi;
- template interpretasi serta laporan individual/kelompok;
- pembatasan akses dan jejak akses terhadap hasil sensitif.

Tidak ada asumsi bahwa semua instrumen memiliki dimensi, norma, reverse scoring, atau interpretasi yang sama. Fitur tersebut harus dapat diaktifkan per instrumen dan versinya.

## 3. Model konsep yang disarankan

| Entitas | Tanggung jawab |
|---|---|
| psychology_instrument | Identitas instrumen, kode, nama, tujuan penggunaan, status |
| psychology_instrument_version | Versi instrumen yang immutable setelah dipakai dalam Preparation |
| psychology_section | Bagian/kelompok, instruksi, urutan, response mode |
| psychology_dimension | Dimensi/subskala opsional |
| psychology_item | Item yang menjadi bagian dari versi dan section |
| psychology_option | Opsi respons untuk item objektif |
| psychology_item_dimension | Relasi item ke dimensi, termasuk bobot bila diperlukan |
| psychology_scoring_rule | Aturan skor per versi/section/item/dimensi |
| psychology_norm_set | Set norma dengan identitas populasi, periode, dan versi |
| psychology_norm_band | Batas rentang dan label interpretasi dari norma |
| psychology_attempt_result | Hasil kalkulasi per peserta dan per versi instrumen |
| psychology_result_access_log | Catatan akses terhadap hasil yang dibatasi |

Nama tabel adalah rancangan konseptual, bukan instruksi untuk langsung membuat SQL. Struktur final harus diselaraskan dengan pola penamaan, audit, dan constraint database CBT-HERO.

## 4. Alur penyusunan instrumen

1. Manager membuat atau memilih instrumen.
2. Manager membuat versi instrumen.
3. Manager mengatur section dan urutannya.
4. Section objektif ditempatkan sebelum section isian sesuai keputusan awal.
5. Manager menambahkan item, stimulus, opsi, dan petunjuk.
6. Manager mengatur dimensi, kunci, bobot, reverse scoring, serta rumus jika relevan.
7. Manager mengatur norma dan interpretasi hanya bila instrumen memang mempunyai norma yang sah.
8. Preflight memeriksa kelengkapan, konsistensi scoring, urutan, dan referensi norma.
9. Versi yang sudah digunakan Preparation tidak boleh berubah diam-diam; perubahan harus menghasilkan versi baru.

## 5. Alur peserta dan runtime

1. Peserta login dan melihat Jadwal yang memang menjadi haknya.
2. Eligibility dan urutan ujian diperiksa oleh server.
3. START membuat Attempt terhadap versi instrumen yang telah dipersiapkan.
4. Bootstrap memuat section dan item sesuai urutan instrumen, bukan algoritma randomisasi akademik.
5. Respons disimpan secara lokal dan disinkronkan melalui infrastruktur Attempt bersama.
6. Pause, fullscreen, koneksi, pergantian client, timeout, dan finalisasi mengikuti kontrol Attempt bersama.
7. Jawaban final dikunci pada finalisasi; perubahan versi instrumen setelah Preparation tidak mengubah Attempt berjalan.

## 6. Scoring dan hasil

Scoring harus memisahkan sekurang-kurangnya:
- respons mentah;
- skor per item/section;
- skor per dimensi/subskala bila tersedia;
- skor total bila didefinisikan oleh instrumen;
- hasil transformasi terhadap norma bila norma tersedia;
- label/keterangan interpretasi yang berasal dari aturan instrumen.

Jangan menyamakan skor mentah dengan kategori normatif. Jangan membuat norma atau label interpretasi generik tanpa sumber dan persetujuan pemilik instrumen. Sistem tidak boleh mengklaim diagnosis klinis hanya dari hasil tes.

## 7. Kerahasiaan dan otorisasi hasil

Hasil psikologi dapat memuat data sensitif. Implementasi perlu:
- permission khusus untuk melihat hasil individual;
- pemisahan hak pengelolaan instrumen, pelaksanaan, scoring, dan pembacaan hasil;
- audit akses dan export;
- konfigurasi apakah peserta boleh melihat hasilnya;
- pembatasan export massal dan tampilan daftar agar tidak membocorkan hasil individual.

Role final dan kebijakan siapa yang boleh melihat hasil perlu diselaraskan dengan struktur organisasi pengguna sebelum implementasi akses final.

## 8. Integrasi dengan Akademik

Yang boleh digunakan bersama adalah lifecycle, jadwal, target peserta, Preparation, Attempt, client guard, monitoring, event log, finalisasi, dan infrastruktur laporan.

Yang tidak boleh dicampur adalah:
- tipe soal akademik dan struktur item psikologi;
- algoritma randomisasi akademik dan urutan instrumen;
- rumus skor akademik dan scoring instrumen;
- analisis butir akademik dan interpretasi psikometri;
- hak akses hasil akademik dan hak akses hasil psikologi.

## 9. Tahapan implementasi

- 5D: tutup audit Attempt/renderer/mobile, termasuk keputusan kebijakan bukti waktu offline.
- 5E: konsolidasi operasional dan integrasi core untuk seluruh jenis ujian.
- 5F: implementasi domain Psikologi — katalog instrumen, versioning, section, item, scoring, norma, hasil, akses, dan laporan.
- 5G: integrasi penuh Akademik + Psikologi, hardening, dan persiapan Ujicoba Menyeluruh.

## 10. Acceptance minimum Batch 5F

- Versi instrumen yang sudah dipakai Preparation tidak berubah ketika manager mengedit versi berikutnya.
- Urutan section objektif lalu isian konsisten di preflight, bootstrap, reload, dan laporan.
- Randomisasi akademik tidak mengubah urutan atau pemetaan item instrumen Psikologi.
- Respons objektif dan isian tervalidasi sesuai definisi item.
- Reverse scoring, bobot, agregasi dimensi, dan norma hanya diterapkan bila diaktifkan dan tervalidasi pada versi instrumen.
- Skor mentah, skor transformasi, dan interpretasi disimpan/dipresentasikan secara terpisah.
- Hasil tidak menampilkan interpretasi normatif bila norma tidak tersedia atau tidak cocok.
- Permission dan audit akses melindungi hasil individual.
- Attempt Psikologi mengikuti Fullscreen Guard dan kontrol client yang sama dengan Akademik.
- Ujicoba Menyeluruh belum dinyatakan PASS sebelum seluruh skenario Akademik dan Psikologi dijalankan.

## 11. Hal yang belum boleh diasumsikan

- Daftar baku instrumen psikologi yang akan dipakai.
- Apakah satu instrumen dapat memiliki beberapa tipe respons selain objektif dan isian.
- Sumber norma, populasi normatif, dan periode validitasnya.
- Formula scoring, reverse scoring, bobot, dan cut-off setiap instrumen.
- Role spesifik yang berwenang membaca hasil individual.
- Kebijakan publikasi hasil kepada peserta/orang tua.

Hal-hal tersebut harus menjadi konfigurasi per instrumen atau keputusan kebijakan tersendiri; jangan ditanam sebagai asumsi global pada engine.
