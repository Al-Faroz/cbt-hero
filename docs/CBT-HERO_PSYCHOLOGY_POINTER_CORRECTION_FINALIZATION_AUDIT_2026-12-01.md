# CBT-HERO — Audit Pointer Hasil, Koreksi, dan Finalisasi Psikologi

Tanggal: 2026-12-01  
Branch: `feat/batch-5h-psychology-authoring`  
Status: audit statis; bukan PASS pengujian database atau end-to-end.

## Ruang lingkup

- `ManualOverrideService::apply`
- `ResultSnapshotService::create`
- `ResultFinalizationService::finalize`
- `PsychologyResultService::index/detail/exportCsv`

## Hasil pemeriksaan

### 1. Koreksi manual sebelum FINAL

- Koreksi mengunci Jadwal root terlebih dahulu, kemudian Jadwal Susulan bila relevan, sebelum mengunci response dan Attempt.
- Koreksi hanya dapat dilakukan pada Attempt berstatus FINISHED.
- Koreksi ditolak bila root atau Jadwal Susulan sudah FINAL.
- Untuk Psikologi, domain dan versi instrumen Susulan harus sama dengan root.
- Perubahan nilai, adjustment log, snapshot hasil baru, dan audit log berada dalam transaksi yang sama.
- Snapshot baru memperbarui pointer untuk Attempt yang sama; pointer tidak boleh mundur ke Attempt dengan ID lebih rendah.

### 2. Finalisasi root

- Finalisasi mengunci root lalu seluruh Jadwal anak Susulan. START dan perubahan Susulan juga mengunci root sebelum child schedule, sehingga perubahan jadwal/Attempt tidak dapat menyelinap selama finalisasi.
- Finalisasi ditolak bila masih ada Attempt ACTIVE.
- Hanya Attempt FINISHED yang diproses; SUPERSEDED tidak ikut difinalkan.
- Seluruh Attempt dalam grup harus konsisten domain dan versi instrumen.
- Seluruh snapshot harus COMPLETE dan memiliki final_score sebelum root ditandai FINAL.
- Penulisan snapshot final, pointer, status FINAL root/child, operasi idempotensi, dan audit berada dalam satu transaksi.

### 3. Pointer hasil resmi

- Pointer adalah satu hasil terpilih per root + membership peserta.
- Snapshot dari Attempt lebih baru menggantikan pointer Attempt lebih lama.
- Snapshot koreksi untuk Attempt yang sama memperbarui snapshot terpilih.
- Koreksi Attempt lama yang telah digantikan ditolak karena status Attempt bukan lagi FINISHED.
- Detail, daftar, dan ekspor kini memvalidasi hubungan pointer → Attempt → snapshot; detail snapshot lama yang bukan target pointer ditolak.
- Jika pointer atau relasi sumber tidak konsisten, data tersebut tidak boleh diperlakukan sebagai hasil resmi.

## Perubahan terkait

Perbaikan PSY-SC-04 di `PsychologyResultService.php` mengunci detail, daftar, dan ekspor pada relasi pointer yang tepat. Lihat juga `CBT-HERO_PSYCHOLOGY_SCORING_CONSISTENCY_AUDIT_2026-12-01.md`.

## Kesimpulan audit statis

Tidak ditemukan cacat tambahan yang terkonfirmasi pada urutan koreksi/finalisasi dan pemilihan pointer dalam alur normal. Perilaku ini konsisten dengan kontrak satu hasil resmi per peserta dalam grup Jadwal root.

## Batas pengujian yang tersisa

Belum dilakukan:
- SQL integration test untuk unique key pointer root + membership.
- Uji transaksi dan deadlock/lock contention koreksi vs START vs finalisasi.
- Uji koreksi beberapa kali pada Attempt yang sama dan pemeriksaan snapshot_version.
- Uji replacement diikuti koreksi pada Attempt terbaru, lalu finalisasi.
- Uji replay idempotensi finalisasi dan verifikasi pointer tetap sama.
- PHP lint dan regresi API/browser end-to-end.

Audit statis ini tidak menggantikan tahap Ujicoba Menyeluruh.
