# CBT-HERO — Audit Risiko Penghapusan Media pada Assignment dan Attempt

Tanggal: 10 Desember 2026
Branch: `feat/psychology-report-exports-spec`

## Gap ditemukan

`QuestionMediaService::discardImport()` sebelumnya hanya memeriksa referensi pada:
- `soal_revision_media` dan `psych_item_revision_media`;
- payload staging impor Akademik dan Psikologi.

Pemeriksaan itu belum mencakup `prepared_assignment_media`. Akibatnya, bila referensi sumber/staging sudah hilang tetapi media masih dipakai assignment yang pernah dipersiapkan, proses cleanup dapat mencoba menghapus record dan file media tersebut. Mapping assignment merupakan manifest media untuk Attempt dan dapat tetap dibutuhkan oleh histori ujian/hasil.

## Perbaikan

- Tambahkan pemeriksaan `prepared_assignment_media` sebelum transaksi penghapusan.
- Ulangi pemeriksaan tersebut setelah row `media_assets` dikunci, bersama pemeriksaan referensi lain.
- Jika masih ada satu mapping assignment, record dan file fisik tidak dihapus.
- Berlaku untuk assignment Akademik maupun Psikologi karena keduanya menggunakan tabel mapping yang sama.

## Alur cleanup Psikologi

`PsychologyImportService::discard()` mengumpulkan token media dari payload staging, menghapus job/staging dalam transaksi, lalu memanggil `discardImport()`. Dengan guard assignment yang diperkuat, cleanup tidak menghapus media yang masih digunakan assignment historis.

## Batas audit

- Tidak ada penghapusan mapping assignment pada perubahan ini.
- Tidak menjalankan PHPUnit, fixture DB, uji konkurensi, atau uji browser; pengujian menyeluruh tetap ditunda sampai implementasi selesai.
