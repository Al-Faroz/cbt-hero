# CBT-HERO — Audit Tahap C: Template Word Psikologi

**Tanggal:** 14 Desember 2026  
**Acuan utama:** Master Document v1.6  
**Acuan turunan:** Psychology Authoring Redesign Spec  
**Baseline:** hasil merge PR #36  
**Branch:** `feat/psychology-word-template-stage-c`

## Temuan audit awal

Generator DOCX pada `PsychologyImportService::template()` sudah membuat satu blok untuk setiap planned item count, membedakan MATRIX dan MANUAL, menyediakan kerangka matriks kosong, alokasi dimensi, batas 200 butir, dan hanya melayani DOCX untuk versi DRAFT yang belum terkunci.

Ditemukan dua gap terhadap spesifikasi:

1. Generator hanya menuliskan nama/kode Bagian dan jumlah rencana. Petunjuk pengerjaan Bagian (`instructions_html`) tidak dimasukkan ke dokumen.
2. Kolom Kode Item pada semua slot dibuat kosong, sehingga template belum menyediakan kode butir stabil/unik sebagaimana diwajibkan spesifikasi.

## Perbaikan

1. Query Bagian sekarang mengambil `instructions_html`.
2. Generator menambahkan heading konteks setiap Bagian beserta urutan, tipe respons, jumlah butir, dan petunjuk yang sudah dibersihkan menjadi teks biasa. HTML instruksi tidak disalin mentah ke XML DOCX.
3. Setiap slot memperoleh kode stabil deterministik berbasis kode Bagian dan nomor slot, tanpa mengekspos ID database.
4. Kontrak test ditambah untuk menjaga petunjuk Bagian dan kode item stabil tetap hadir.

## Batas yang tetap dijaga

- MATRIX tetap menghasilkan tabel skor kosong yang harus diisi penyusun.
- MANUAL tidak menghasilkan tabel matriks MATRIX.
- Tabel alokasi dimensi tetap terpisah.
- Planned count tetap mengikuti metadata Bagian, fallback legacy, jumlah item existing, dan batas total 200.
- Tidak mengubah parser, scoring runtime, Attempt, Answer Sync, Result Snapshot, atau finalisasi.
- Tidak mengaktifkan template Excel Psikologi.

## Status verifikasi

- Source review generator terhadap spesifikasi: PASS.
- Perbaikan petunjuk Bagian dan kode item: diterapkan.
- Regression test source contract: ditambahkan.
- PHP lint, PHPUnit, dan DOCX round-trip MATRIX/MANUAL: menunggu CI.
- Browser dan operator acceptance: dilakukan pada Batch G setelah batch authoring selesai.

**Status Tahap C: IN PROGRESS — belum dinyatakan PASS sampai CI dan DOCX round-trip terverifikasi.**
