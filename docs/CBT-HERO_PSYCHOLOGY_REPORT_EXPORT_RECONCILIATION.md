# Rekonsiliasi Laporan dan Ekspor Psikologi

**Baseline:** Master Dokumen CBT-HERO v1.6 dan source `main` setelah Batch 5J.  
**Status:** ditahan sampai PR authoring #14 selesai dan di-merge.

## Batas integrasi

Pekerjaan laporan tidak boleh mengubah:
- kontrak Answer Sync dan scoring Batch 5J;
- finalisasi Attempt;
- snapshot hasil FINAL;
- official result pointer;
- relasi Attempt utama dan Susulan;
- audit koreksi/rescore/manual score;
- akses peserta (hasil Psikologi tetap tidak ditampilkan kepada peserta).

## Sumber data resmi

Laporan hanya boleh membaca hasil resmi dari pointer hasil yang sah dan snapshot FINAL. Attempt DRAFT, IN_PROGRESS, ABANDONED, SUPERSEDED, atau hasil yang belum ditetapkan sebagai official tidak boleh diperlakukan sebagai hasil resmi. Relasi root/Susulan harus direkonsiliasi sebelum agregasi agar tidak terjadi hitung ganda.

## Cakupan output yang harus diverifikasi

1. Ringkasan instrumen dan versi.
2. Profil skor per dimensi dan normalisasi sesuai norma yang memang tersedia.
3. Interpretasi hanya jika definisi dan norma disediakan instrumen; sistem tidak mengarang diagnosis.
4. Ekspor CSV/XLSX dengan angka, label, dan identitas versi yang konsisten dengan snapshot.
5. PDF laporan kelompok dan PDF individual.
6. Print browser harus tetap terbaca dan tidak mengubah nilai sumber.
7. Audit akses, filter Jadwal, pagination, dan batas data antar-kegiatan.

## Acceptance sebelum merge

- Fixture dengan Attempt FINISHED resmi, Attempt belum selesai, Attempt SUPERSEDED, dan pointer yang diganti.
- Fixture Jadwal utama dengan Susulan; tidak ada duplikasi peserta atau skor.
- Snapshot FINAL cocok dengan data sumber dan hasil ekspor.
- Permission matrix untuk Admin/Operator dan larangan akses peserta.
- CSV/XLSX dibuka dan diverifikasi; PDF diuji pada renderer yang digunakan; browser print diuji.
- Pengujian query plan/pagination untuk skala kelas dan sekolah.
- Tidak ada perubahan skema/data database produksi.

## Aturan urutan kerja

PR #15 tetap Draft dan berbasis PR #14. Tidak ada implementasi report/export paralel sebelum authoring #14 selesai, lolos acceptance, dan masuk `main`. Setelah itu, branch ini dibandingkan ulang dengan `main` terbaru; hanya delta laporan yang benar-benar belum tersedia yang boleh dipindahkan dari branch arsip.
