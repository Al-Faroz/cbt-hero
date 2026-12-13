# Rekonsiliasi Implementasi Authoring Psikologi V1

**Baseline:** Master Dokumen CBT-HERO v1.6 di `main`  
**Status:** pekerjaan berjalan; belum dinyatakan PASS.

## Kontrak yang tidak boleh berubah

1. `MOST_LEAST` memakai dua respons berbeda: `most` dan `least`.
2. Matriks menyimpan role `MOST`, `LEAST`, atau `IGNORE` per kombinasi opsi dan dimensi.
3. Nilai poin pada role `LEAST` boleh negatif; validasi tidak boleh menolak nilai negatif hanya karena role-nya LEAST.
4. Skor dihitung dengan menjumlahkan poin role MOST pada opsi terpilih sebagai Most dan poin role LEAST pada opsi terpilih sebagai Least. Dilarang mengganti LEAST menjadi SELECT/IGNORE atau menghitungnya sebagai komplemen.
5. Answer Sync, validasi authoring, impor DOCX, dan Result Snapshot harus menggunakan kontrak matriks dan hasil skor yang identik.
6. MATRIX harus mencakup seluruh kombinasi opsi × dimensi × role yang diwajibkan; duplikasi tuple ditolak.
7. Template impor V1 hanya DOCX. Manual Editor tetap tersedia. XLSX tidak termasuk scope Psychology V1.

## Urutan porting yang diwajibkan

1. **Authoring service:** identitas instrumen, section, item, opsi, normalisasi option key, validasi grid, dan validasi scoring.
2. **DOCX import:** parser, staging, preflight, discard, commit, serta validasi gambar melalui relasi internal DOCX.
3. **Media lifecycle:** batas ukuran/jumlah/total, validasi MIME dan signature, staging ownership, attach saat commit, cleanup saat discard, serta larangan menghapus media yang sudah direferensikan.
4. **UI wizard:** alur setup → template → import/Manual Editor → preflight → commit; istilah dan petunjuk mengikuti Master Dokumen.
5. **Regression:** Answer Sync dan Result Snapshot harus menghasilkan nilai identik untuk fixture yang sama, termasuk LEAST negatif.
6. **Acceptance:** PHP lint, PHPUnit, JavaScript syntax, MariaDB 10.4 runtime/migrations, fixture DOCX asli dengan gambar, authorization, dan acceptance operator.

## Bukti minimum sebelum merge

- Unit test MOST_LEAST untuk MOST positif, LEAST positif, LEAST negatif, IGNORE, opsi Most=Least, matriks tidak lengkap, dan tuple duplikat.
- Regression test yang membandingkan nilai Answer Sync dengan Result Snapshot.
- DOCX fixture: valid, corrupt ZIP, relasi gambar invalid, MIME/signature mismatch, batas file, batas jumlah gambar, dan cleanup staging.
- Pemeriksaan role/permission untuk semua endpoint wizard dan import.
- Seluruh quality gate CI pada head PR yang akan di-merge berstatus sukses.

## Batasan

Tidak ada perubahan skema atau data database dalam rekonsiliasi ini. Tidak ada hasil uji yang boleh disebut PASS tanpa workflow/test output yang tercatat. Source dari branch bertumpuk lama hanya boleh dipindahkan setelah dibandingkan terhadap `main` dan kontrak di atas.
