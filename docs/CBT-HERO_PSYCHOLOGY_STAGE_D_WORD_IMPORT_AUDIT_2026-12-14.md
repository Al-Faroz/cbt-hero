# Audit dan Perbaikan Tahap D — Psychology Word Import

Tanggal: 14 Desember 2026  
Acuan normatif: `docs/CBT-HERO_DOKUMEN_ACUAN_UTAMA.md` v1.6  
Acuan turunan: `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
Tahap: D — Parser, staging, validasi, preview, dan commit DOCX-only

## Dependency

- Tahap C (PR #37) telah digabung ke `main` pada commit `9d0e59413467ffece63dee5195e5f54eab66c60c`.
- Tahap D dikerjakan pada satu branch: `feat/psychology-word-import-stage-d`.
- Tidak ada PR paralel untuk pekerjaan ini.

## Gap yang ditemukan dan diperbaiki

1. **Konteks dokumen tidak diikat ke versi tujuan.** Parser sebelumnya mengabaikan paragraf identitas template. Parser sekarang membaca identitas instrumen, kategori, label/nomor versi, model scoring, kode Bagian, tipe respons, dan planned count. Validasi membandingkannya dengan versi DRAFT tujuan.
2. **Planned count per Bagian tidak ditegakkan.** Validasi sekarang memastikan jumlah slot DOCX tepat sesuai konfigurasi Bagian. Fallback metadata lama tetap 5 dan jumlah template tidak boleh lebih kecil dari item yang sudah ada. Jumlah slot yang tidak cocok ditolak sebelum commit.
3. **Alokasi dimensi dapat kosong/tidak lengkap.** Validasi sekarang mewajibkan seluruh dimensi versi tercantum tepat satu kali, tanpa duplikasi, bobot finite dan non-negatif, serta total tepat 100%. Berlaku untuk MATRIX dan MANUAL.
4. **Kontrak tuple MOST_LEAST keliru.** Implementasi sebelumnya mengizinkan satu pasangan opsi-dimensi muncul beberapa kali dengan role berbeda dan mewajibkan MOST serta LEAST pada setiap tuple. Sekarang setiap pasangan opsi-dimensi hanya boleh muncul sekali dengan salah satu role MOST, LEAST, atau IGNORE. Nilai LEAST negatif tetap dipertahankan dan agregasi skor tetap langsung MOST + LEAST tanpa komplemen.
5. **Validasi payload tidak tahan terhadap tipe data salah.** Array pilihan, pedoman skor, dan alokasi dimensi dinormalisasi aman sebelum iterasi; skor maksimum dan bobot diperiksa finite.
6. **Paket Office berisiko.** Pemeriksaan ZIP diperketat untuk path traversal, makro, content type macro-enabled, ActiveX/objek tertanam, relasi eksternal, dan gambar pada header/footer/part Word selain area Pernyataan. Relasi URI eksternal tanpa atribut TargetMode dan path ZIP absolut juga ditolak. Parser Excel internal yang tidak dipakai di jalur Psikologi dihapus; Bank Soal Akademik tidak disentuh.
7. **Pesan kesalahan kurang menunjuk lokasi.** Setiap error validasi staging sekarang menyebut nomor baris Word, disertai alasan domain/field.
8. **Race exclude/restore terhadap commit.** Exclude/restore sekarang mengunci versi, job, dan baris staging dengan urutan lock yang sama seperti commit, sehingga perubahan tidak dapat menyusul setelah job selesai di-commit.
9. **Kode dimensi harus mengikuti snapshot versi.** Template, validasi, dan commit sekarang memakai kode dimensi snapshot versi (dengan fallback untuk data legacy), bukan kode master yang dapat berubah.

## Batas yang dipertahankan

- Hanya DOCX untuk import Psikologi V1; endpoint non-DOCX tetap ditolak.
- Upload tetap membuat staging, bukan item aktif.
- Exclude/restore, preview, validasi ulang, dan commit eksplisit transaksional dipertahankan.
- Versi target harus DRAFT dan belum terkunci.
- MATRIX tidak mengisi skor otomatis; nilai tetap berasal dari penyusun instrumen.
- MANUAL tidak dipaksa memiliki matriks MATRIX.
- Tidak mengubah Psychology Runtime, Answer Sync, Result Snapshot, finalisasi, hasil resmi, atau ekspor hasil.
- Sanitasi rich text/media dan batas gambar tetap berlaku: hanya area Pernyataan, JPG/PNG/WebP, maksimal 20 gambar, 5 MB per gambar, 10 MB total.
- Data legacy tanpa planned count tetap memakai fallback yang telah berlaku.

## Pengujian yang ditambahkan

- Parsing konteks identitas/versi/planned section dari DOCX.
- Penolakan paket DOCX macro-enabled/embedded.
- Kontrak alokasi dimensi lengkap dan total 100%.
- Kontrak tuple MOST_LEAST unik.
- Penegasan tidak ada parser Excel Psikologi.
- Kontrak urutan lock exclude/restore agar tidak berlomba dengan commit.
- Fixture MOST_LEAST diperbarui agar satu tuple opsi-dimensi memiliki satu role.
- MariaDB integration test untuk MATRIX valid/duplicate tuple, MANUAL tanpa MATRIX, MOST_LEAST dengan LEAST negatif, mismatch identitas, dan alokasi dimensi kosong.

## Status verifikasi

Status saat dokumen ini dibuat: **IMPLEMENTASI SELESAI, VERIFIKASI CI MENUNGGU**.

Status source review, syntax, unit test, MariaDB targeted runtime, browser acceptance, dan operator acceptance akan dilaporkan terpisah setelah hasil aktual tersedia. Dokumen ini tidak menyatakan acceptance operator atau full end-to-end PASS.
