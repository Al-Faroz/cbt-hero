# CBT-HERO — Acceptance Evidence OP-03 sampai OP-07

Tanggal: 12 Desember 2026

## Batas pengujian

Seluruh pengujian database pada PR ini hanya berjalan pada service MariaDB disposable milik GitHub Actions. Tidak ada database lokal maupun produksi yang diubah.

## Status per skenario

| Skenario | Pemeriksaan | Status bukti |
|---|---|---|
| OP-03 — Live Edit media pada Attempt ACTIVE | Source review confirms Live Edit locks root/child Jadwal rows and ACTIVE Attempt rows before changing revision/assignment media mappings. A new independent-session MariaDB test now proves a second connection blocks on the same root Jadwal InnoDB row until the first transaction commits. | Shared lock primitive PASS; full Live Edit request + browser delta race remains unproven. |
| OP-04 — Media IDOR lintas peserta/Attempt | Integration test memeriksa media Psychology milik Attempt, peserta lain, dan asset yang tidak direferensikan assignment. | Menunggu CI. |
| OP-05 — MAIN + beberapa Susulan dan pointer monotonic | Integration fixture menjalankan MAIN, dua Susulan replacement, Rescore, lalu finalisasi. Memastikan pointer tetap pada Attempt Susulan terbaru dan snapshot historis Attempt lama tidak menjadi pointer. | Cakupan integration yang ada; menunggu CI setelah penggabungan tes baru. |
| OP-06 — Finalisasi vs koreksi/rescore | Integration test confirms post-FINAL correction/Rescore are rejected without snapshot or pointer mutation. Independent MariaDB sessions also prove the root Jadwal lock used by Finalization, ManualOverride, and Rescore is mutually blocking. | Post-FINAL guards and shared lock primitive PASS; two full competing service requests are not yet exercised end-to-end. |
| OP-07 — Media Psikologi sampai snapshot versi | Integration test menghubungkan media ke psych_item_revision, mempersiapkan assignment, bootstrap Attempt Psikologi, memverifikasi manifest dan akses media, lalu memastikan hasil memakai result_type PSYCHOLOGY dan snapshot versi/pointer tetap konsisten. | Menunggu CI. |

## Temuan source yang menjadi dasar

- Live Edit mengunci jadwal root lalu Susulan dan Attempt ACTIVE sebelum mengubah revisi.
- Refresh assignment mengecualikan assignment historis yang Attempt-nya sudah selesai; hanya assignment belum dipakai atau masih ACTIVE yang disegarkan.
- Manifest delta Live Edit dibatasi oleh irisan referensi revisi aktif dan prepared_assignment_media, serta membentuk ulang URL media lokal/Google Drive secara kanonis.
- Endpoint media Attempt memeriksa ownership, status ACTIVE, referensi revisi, dan allowlist assignment.
- Snapshot Psikologi menyimpan hasil item/dimensi dan versi snapshot secara append-only; media bukan bagian dari payload hasil scoring saat ini.

## Batas klaim

OP-03 dan OP-06 belum boleh dinyatakan lulus uji konkurensi hanya berdasarkan source review atau uji pasca-FINAL berurutan. Untuk menutupnya diperlukan dua sesi DB independen yang benar-benar berlomba pada lock Jadwal/Attempt. Load 1.500–2.000 peserta dan lifecycle media browser penuh juga tetap di luar cakupan PR ini.
