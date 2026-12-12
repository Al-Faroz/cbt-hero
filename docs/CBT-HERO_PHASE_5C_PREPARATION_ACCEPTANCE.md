# CBT-HERO — PHASE 5C Preparation / Prepared Assignment Acceptance

Tanggal baseline: 2026-09-28

> **Status pengujian: DEFERRED.**
> Acceptance dijalankan bersama rangkaian Master Ujian Akademis sebelum Master
> Ujian Psikologi. DEFERRED bukan PASS.

## Tujuan

Preparation memindahkan pekerjaan berat dari saat peserta START ke tahap persiapan
operator. START nantinya hanya memakai Prepared Assignment yang sudah READY.

Preparation akademik menyelesaikan:

- resolve target peserta;
- validasi Bank READY;
- pembacaan `selection_count` per tipe dari Jadwal;
- pemilihan soal;
- pengacakan soal sesuai Komposisi Bank;
- urutan opsi stabil sesuai Komposisi Bank;
- urutan kanan Menjodohkan yang stabil bila pengacakan aktif;
- pin `soal_revision_id`;
- media manifest;
- fingerprint assignment;
- selective rebuild untuk assignment terdampak;
- chunk maksimal 100 target per request agar dapat dilanjutkan/resume.

## Target

### Jadwal MAIN

Target adalah seluruh `peserta_kegiatan` ACTIVE pada Kegiatan dengan peserta ACTIVE.

### Jadwal SUSULAN

Target hanya baris `jadwal_peserta_target.status=TARGETED`.

## Fingerprint

Fingerprint Preparation berasal dari:

- Jadwal;
- Bank dan `bank_soal.version_no`;
- fingerprint Bank READY;
- `jadwal_type_selection`;
- konfigurasi bobot/pengacakan Bank;
- identitas `peserta_kegiatan`;
- mode target Susulan / Attempt replacement bila ada.

Jika sumber yang memengaruhi assignment berubah sebelum START, assignment lama
terbaca sebagai STALE dan hanya target tersebut yang perlu dibangun ulang.

## Pengacakan

Tidak memakai `ORDER BY RAND()` saat peserta START.

Urutan dipilih secara deterministik dari fingerprint participant:

- `shuffle_questions=0` → mengikuti `sort_order` Bank;
- `shuffle_questions=1` → urutan peserta dapat berbeda tetapi stabil setelah prepared;
- `shuffle_options=1` → urutan opsi PG/PG Kompleks/PG Bertingkat stabil per participant;
- Menjodohkan menyimpan urutan kiri/kanan tampilan tanpa menyimpan jawaban benar
  ke payload participant.

Isian Singkat dan Uraian tidak diacak oleh konfigurasi Bank V1.

## Media manifest

Semua media yang terhubung ke revisi soal terpilih disalin sebagai referensi ke
`prepared_assignment_media`. Gambar ditandai critical/prefetch lebih awal;
audio/video Google Drive tetap berupa referensi asset yang sama.

## Preflight dasar

Status Preparation juga memeriksa target mempunyai:

- Nomor Peserta;
- username;
- password hash;
- `credential_status=READY`.

Prepared Assignment dapat selesai dibuat walaupun identitas login belum lengkap,
tetapi `can_start=false` sampai preflight peserta lulus.

## API

```text
GET  /manager/api/jadwal/{id}/preparation
POST /manager/api/jadwal/{id}/prepare
POST /manager/api/jadwal/{id}/prepare/rebuild

GET  /manager/api/jadwal/{id}/prepared-assignments
GET  /manager/api/prepared-assignments/{assignmentId}
```

POST Preparation memakai `Idempotency-Key`. Satu request memproses maksimal 100
target. UI mengulang request secara berurutan sampai `has_more=false`. Jika proses
terputus, Preparation dapat dijalankan kembali dan assignment READY yang fingerprint-
nya masih sesuai tidak dibuat ulang.

## Acceptance tersimpan

| ID | Langkah | Hasil yang diharapkan |
|---|---|---|
| P01 | Buka Preparation Jadwal MAIN. | Total target sama dengan peserta aktif Kegiatan. |
| P02 | Klik Siapkan Semua pada 1500 target. | Diproses bertahap maksimal 100 per request sampai selesai, tanpa START participant. |
| P03 | Bank memiliki 40 PG, Jadwal memilih 20. | Setiap assignment mempunyai tepat 20 PG. |
| P04 | Bank multi-tipe. | Jumlah tiap tipe persis mengikuti `jadwal_type_selection`. |
| P05 | `shuffle_questions=0`. | Soal terpilih mengikuti urutan Bank dan stabil. |
| P06 | `shuffle_questions=1`. | Peserta dapat memperoleh urutan/selection berbeda; assignment yang sama tetap stabil. |
| P07 | `shuffle_options=1` pada PG. | `option_order_json` tersimpan dan stabil per assignment. |
| P08 | Menjodohkan dengan pengacakan. | `mapping_json` menyimpan urutan tampilan kiri/kanan tanpa menaruh kunci jawaban pada payload assignment. |
| P09 | Edit soal setelah Bank dipakai Jadwal. | Diblok oleh lifecycle Bank/Jadwal; revision pinned tidak berubah diam-diam. |
| P10 | Ubah struktur Jadwal sebelum START setelah preparation. | Status assignment lama menjadi STALE berdasarkan fingerprint. |
| P11 | Jalankan Bangun Ulang Terdampak. | Hanya STALE/FAILED yang dibuat ulang; READY yang valid tidak diubah. |
| P12 | Periksa `soal_revision_id`. | Setiap item menunjuk revisi soal yang dipakai saat Preparation. |
| P13 | Soal mempunyai gambar/audio/video. | Manifest media berisi asset terkait; gambar critical, media tidak diduplikasi. |
| P14 | Ulangi POST dengan Idempotency-Key + payload sama. | Chunk tidak dibuat ganda. |
| P15 | Idempotency-Key sama dengan payload berbeda. | Ditolak `IDEMPOTENCY_CONFLICT`. |
| P16 | Putus proses setelah beberapa chunk lalu jalankan lagi. | READY valid dilewati; proses melanjutkan target yang belum siap. |
| P17 | Peserta belum mempunyai kredensial READY/Nomor Peserta. | Assignment boleh READY tetapi preflight gagal dan `can_start=false`. |
| P18 | Semua assignment READY dan preflight peserta lulus. | `can_start=true`. |
| P19 | Preparation Susulan. | Hanya target TARGETED pada Susulan yang dibuatkan assignment. |
| P20 | Replacement Susulan. | Fingerprint menyertakan mode replacement dan assignment baru terpisah dari histori lama. |
| P21 | Buka detail Prepared Assignment. | Manager melihat item/revisi, konten stimulus/soal, urutan opsi, sisi dan pasangan Menjodohkan, serta media untuk troubleshooting; API participant tidak membuka answer key. |
| P22 | Audit Log. | Prepare/Rebuild tercatat dengan jumlah target yang diproses. |
| P23 | Target FIRST_ATTEMPT dibuat, lalu peserta START pada MAIN sebelum Preparation Susulan. | Target terdeteksi invalid, tidak dibuatkan assignment, jumlah dan identitas/alasan invalid tampil, dan Jadwal tidak READY/can_start. |
| P24 | Target REPLACEMENT dibuat, lalu Attempt yang ditunjuk tidak lagi menjadi Attempt FINISHED terbaru. | Target terdeteksi invalid dan tidak dibuatkan assignment; START tetap menolak bila operator belum membatalkan/memperbaiki target. |
| P25 | Preparation dijalankan saat ada target valid dan invalid. | Assignment hanya dibuat untuk target valid; progress memperhitungkan target invalid dan can_start tetap false sampai target invalid ditangani. |
| P26 | Semua target Susulan sudah invalid, lalu operator mencoba Siapkan Semua. | API menolak dengan INVALID_SUSULAN_TARGET; tidak membuat assignment untuk target invalid. |
| P27 | Scope SELECTED memuat satu target invalid. | Seluruh request ditolak INVALID_SUSULAN_TARGET; tidak ada assignment parsial yang dibuat. |
| P28 | Peserta sudah START pada Susulan itu sendiri; Attempt masih ACTIVE atau sudah FINISHED. | Target tidak dihitung invalid hanya karena Attempt pada Susulan tersebut sudah ada; assignment terpakai tetap dipertahankan dan status target tidak menghambat peserta lain. |
| P29 | Satu media asset dipakai pada beberapa soal dengan sort_order relasi berbeda. | Manifest hanya menyimpan satu asset dan prefetch_order memakai sequence soal paling awal yang menggunakannya. |

## Eksekusi CI — 12 Desember 2026

**PASS — subset service/database yang benar-benar dijalankan.**

Workflow MariaDB 10.4 disposable GitHub Actions:
- Run: `48957920325`
- Commit: `c54e62213ea92814a5731d3adca73c8c7d9d12f3`
- PHP lint + PHPUnit: PASS pada PHP 8.2 dan 8.3.
- MariaDB schema/constraint smoke: PASS.
- `MariaDbBatch5cPreparationTest`: **2 tests, 58 assertions PASS**.

Skenario yang terbukti:
- P02: 101 target diproses per chunk maksimal 100; respons pertama `has_more=true`, chunk kedua menyelesaikan 1 target tersisa, dan replay key chunk pertama tidak menggandakan assignment.
- P12: assignment menyimpan `soal_revision_id` yang dipin.
- P14/P15: replay Preparation dengan key/payload sama idempotent; key sama dengan payload berbeda ditolak.
- P10/P11: perubahan waktu Jadwal membuat assignment STALE; Bangun Ulang Terdampak membuat sequence baru dan mempertahankan histori STALE.
- P17/P18: kredensial dan nomor peserta READY membuat preflight lulus serta `can_start=true`.
- P23/P26: FIRST_ATTEMPT yang sudah mempunyai histori Attempt MAIN terdeteksi invalid; Preparation Susulan menolak target invalid tanpa membuat assignment.
- Force rebuild menolak scope lebih dari 100 assignment belum terpakai; force rebuild tidak mengganti assignment yang sudah dipakai.
- Constraint database menolak target Susulan duplikat dan idempotency key Preparation duplikat.

**Masih DEFERRED:** acceptance yang tidak tercakup oleh skenario di atas, termasuk variasi Susulan REPLACEMENT dan target aktif lintas jadwal, kombinasi multi-tipe dan shuffle, media manifest P13/P29, HTTP/API manager, browser UI, fault injection, dan race/concurrency. PASS subset tidak berarti seluruh P01–P29 selesai.
