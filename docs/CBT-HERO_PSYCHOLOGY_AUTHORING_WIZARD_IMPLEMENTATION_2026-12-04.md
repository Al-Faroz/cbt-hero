# CBT-HERO — Catatan Implementasi Wizard Authoring Psikologi

**Tanggal:** 4 Desember 2026  
**Batch:** 5O — Fondasi Wizard Authoring  
**Baseline:** Master Dokumen v1.6 dan `CBT-HERO_PSYCHOLOGY_AUTHORING_REDESIGN_SPEC.md`  
**Status:** IN PROGRESS — dua sub-langkah authoring telah diimplementasikan; generator/import backend masih tersisa

Dokumen ini mencatat implementasi aktual agar pekerjaan lanjutan dapat diteruskan tanpa mengulang audit atau menganggap bagian yang belum dibuat sudah selesai.

## 1. Posisi branch

- Branch: `feat/psychology-authoring-wizard`
- Parent: `feat/psychology-authoring-redesign-spec` (PR #13)
- Stack tetap mengikuti PR #9 → #10 → #11 → #12 → #13 → Batch 5O.
- PR #13 dan seluruh parent tetap Draft/belum merge; jangan merge Batch 5O mendahului parent.

## 2. Perubahan yang sudah dibuat

### 2.1 Identitas instrumen

Form pembuatan instrumen sekarang meminta:
- Nama Instrumen;
- Kategori Instrumen;
- Tujuan/Kegunaan Instrumen;
- Model Penskoran;
- Catatan opsional.

Kategori yang diterima service:
- `KEPRIBADIAN` — Kepribadian;
- `MINAT` — Minat;
- `SIKAP` — Sikap;
- `MOTIVASI` — Motivasi;
- `GAYA_KEBIASAAN_BELAJAR` — Gaya dan Kebiasaan Belajar.

Service menolak kategori di luar daftar tersebut dan mewajibkan tujuan instrumen. Kategori dan tujuan disimpan pada `psych_instrument_version.config_json.identity`, bukan kolom baru, sehingga tidak memerlukan migration. Metadata berada pada versi dan mengikuti mekanisme copy `config_json` saat membuat versi baru.

Daftar instrumen menampilkan label kategori. Detail versi mengembalikan metadata identitas terurai untuk dipakai UI lanjutan.

### 2.2 Wizard struktur dan ringkasan

UI authoring kini memiliki navigasi empat tahap pada halaman yang sama:
1. Bagian — memakai form dan service penyimpanan bagian yang sudah ada.
2. Dimensi — memakai form dan service dimensi yang sudah ada.
3. Penskoran — menampilkan pengaturan normalisasi versi; pilihan model MATRIX/MANUAL tetap ditetapkan saat membuat instrumen.
4. Ringkasan — menampilkan identitas, jumlah bagian/dimensi, rencana butir, jumlah item yang telah dibuat, model penskoran, serta checklist struktur dasar.

Panel impor Word dan Editor Manual baru ditampilkan pada tahap Ringkasan, setelah pengguna menyelesaikan pengaturan struktur. Navigasi tahap tidak mengganti API/service atau mengubah kontrak scoring.

### 2.3 Word-only pada antarmuka

- Menghapus tautan Template Excel dari UI authoring Psikologi.
- Menghapus panel penjelasan teknis Excel/JSON dari halaman operator.
- File picker hanya menerima `.docx`, dan JavaScript menolak ekstensi selain `.docx`.
- Ini baru penutupan jalur pada UI/client. Endpoint XLSX server-side masih harus ditutup pada langkah backend tersendiri; jangan menganggap endpoint sudah dinonaktifkan.

### 2.4 File yang berubah

- `app/Services/PsychologyInstrumentService.php`
- `app/Views/manager/psychology/instruments.php`
- `assets/js/manager-psychology-instruments.js`
- `docs/CBT-HERO_PSYCHOLOGY_AUTHORING_WIZARD_IMPLEMENTATION_2026-12-04.md`

## 3. Batas status — belum boleh dianggap selesai

Perubahan di atas baru menyelesaikan fondasi identitas. Belum berarti seluruh Wizard 8 tahap selesai.

Belum selesai:
- edit identitas yang aman pada versi DRAFT/unlocked;
- konfigurasi scoring lanjutan yang lebih lengkap (saat ini tahap Penskoran mengatur normalisasi; MATRIX/MANUAL dipilih saat pembuatan instrumen);
- ringkasan kesiapan yang menautkan setiap masalah langsung ke tahap perbaikan;
- Template Word dinamis berdasarkan konfigurasi;
- penutupan endpoint Excel Psikologi di sisi server (UI/client sudah Word-only);
- parity Manual Editor;
- acceptance operator/guru.

## 4. Pemeriksaan yang masih wajib

Sebelum menyatakan Batch 5O selesai:
1. PHP lint untuk service dan controller terkait.
2. JavaScript syntax check.
3. Verifikasi `config_json` memang tersedia pada tabel `psych_instrument_version` di baseline schema dan SQL aktual.
4. Uji create dengan setiap kategori valid.
5. Uji penolakan kategori tidak dikenal dan tujuan kosong.
6. Uji list/detail menampilkan metadata dengan benar.
7. Uji createVersion mempertahankan metadata identity dan konfigurasi scoring yang sudah ada.
8. Pastikan versi lama yang belum memiliki `identity` tetap dapat dibaca tanpa error.
9. Pastikan versi terkunci tidak dapat diubah oleh langkah edit identitas yang akan ditambahkan.

Pemeriksaan source yang dilakukan belum merupakan runtime test atau acceptance test.

## 5. Urutan pengerjaan berikutnya

1. Tambahkan edit identitas yang hanya menerima versi DRAFT/unlocked.
2. Tingkatkan ringkasan agar setiap masalah dapat mengarahkan operator ke tahap perbaikannya.
3. Implementasikan generator Template Word MATRIX/MANUAL sesuai struktur Bagian dan Dimensi.
4. Tutup endpoint XLSX Psikologi di server dan audit parser agar Word menjadi satu-satunya import V1.
5. Lanjutkan parity Manual Editor, preflight, dan acceptance sesuai dokumen redesign.

**Prinsip:** jangan mengubah scoring engine, Answer Sync, Attempt, Preparation, result snapshot, official result pointer, atau aturan finalisasi sebagai bagian dari pekerjaan UI wizard ini.

## Lanjutan Batch 5O — dua pekerjaan berikutnya

### Identitas versi DRAFT
- Endpoint `PUT /manager/api/psychology/versions/{id}/identity` tersedia untuk memperbarui kategori resmi dan tujuan/kegunaan instrumen.
- Service mengunci baris versi saat transaksi, hanya menerima status `DRAFT` dengan `locked_at IS NULL`, mempertahankan konfigurasi lain di `config_json`, dan mencatat audit.
- Ringkasan wizard menampilkan form edit identitas selama versi masih dapat diedit.

### Ringkasan dan perbaikan terarah
- Setiap pemeriksaan struktur yang belum terpenuhi memiliki aksi **Perbaiki**.
- Aksi diarahkan ke tahap Bagian atau Dimensi yang tepat; identitas diarahkan ke form edit identitas.
- Ringkasan tetap menyatakan kesiapan struktur dasar, bukan klaim bahwa seluruh instrumen sudah lolos preflight/publikasi.

### Template Word dinamis
- Blok per butir tetap mengikuti jumlah rencana pada setiap Bagian dan batas 200 butir.
- Kode Bagian, Kode Butir, format awal berdasarkan cara menjawab Bagian, urutan, dan skor awal diisi otomatis sebagai nilai awal yang dapat diedit.
- Konteks versi, bagian, dimensi, serta petunjuk MATRIX/MANUAL disesuaikan dengan konfigurasi versi.
- Petunjuk MOST_LEAST menegaskan matriks diisi untuk Most; skor Least dihitung engine sebagai komplemen. Model MANUAL mengosongkan matriks.
- Nilai matriks tidak pernah ditebak atau diisi otomatis oleh generator.

### Status verifikasi
- Perubahan sudah ditulis ke branch PR #14 dan diperiksa secara statis pada potongan sumber.
- PHP lint, JavaScript syntax check, DOCX generation/round-trip parsing, pengujian transaksi identitas, dan acceptance UI belum dijalankan. PR tetap Draft.

## Batch 5O — Word-only backend dan audit parser awal

### Penutupan XLSX server-side
- Upload Psychology V1 hanya menerima ekstensi `.docx`; validasi ukuran dan staging tetap berlaku.
- Parser Office menolak format selain DOCX sebelum parsing.
- Generator template hanya menerima format `docx`; permintaan format lain mengembalikan 404.
- Route generik `psychology/import-template/{format}` dihapus. Route khusus versi `.../import-template/docx` tetap tersedia.
- Dukungan Excel Akademik dan ekspor laporan tidak disentuh.

### Temuan audit parser Word
- Parser mengenali tujuh label format: Pilihan Tunggal, Pilih Lebih dari Satu, Likert, Forced-Choice, Pilih Satu, Sesuai/Tidak Sesuai (MOST_LEAST), dan Isian.
- Parser membaca pilihan respons per baris, matriks per pilihan/dimensi, alokasi dimensi, urutan, skor maksimum, dan flag pembalikan.
- Parser Word saat ini mengekstrak teks paragraf dari tabel DOCX dan mengubahnya menjadi HTML teks aman. Format rich text, gambar embedded, dan pemeliharaan RTL/Arabic belum terbukti dipertahankan; ini perlu pekerjaan lanjutan, bukan dianggap sudah didukung.
- Validasi silang kode Bagian/Dimensi, duplikasi kode pilihan, kompatibilitas tipe butir dengan response mode, dan aturan matriks masih harus diperiksa pada lapisan validasi staging.

### Status
- Perubahan Word-only server-side dan penghapusan route generik telah ditulis pada branch PR #14.
- Belum menjalankan PHP lint, JS check, uji upload DOCX/XLSX, dan round-trip parser. PR tetap Draft.

## Batch 5O — penguatan validasi matriks dan alokasi dimensi

- Validasi staging sekarang mewajibkan grid MATRIX lengkap: setiap pilihan harus memiliki aturan untuk setiap dimensi versi, bukan hanya pada MOST_LEAST.
- Butir MATRIX wajib memiliki alokasi dimensi.
- Butir Isian pada model MANUAL wajib memiliki alokasi dimensi.
- Validasi jumlah bobot alokasi tetap mensyaratkan total 100% bila mapping disediakan.
- Kesesuaian tipe butir dengan section response mode, opsi unik, kode dimensi yang terdaftar, dan aturan MOST_LEAST tetap diperiksa sebelum commit.

### Batas audit format Word
Parser DOCX saat ini mengambil teks dari node Word `w:t` dan pemisah baris. Ia belum mengonversi run formatting (bold/italic/underline), hyperlink, gambar/media, atau properti bidi/RTL menjadi representasi HTML yang dipertahankan. Konten sel selanjutnya dilewatkan ke sanitasi teks, sehingga format kaya tidak boleh diklaim sudah didukung. Implementasi rich text/media memerlukan renderer DOCX terkontrol dan sanitasi allowlist sebelum masuk normalized item contract; belum diterapkan pada perubahan ini.

### Verifikasi
Source ditinjau statis; lint PHP, uji parser DOCX, dan uji database belum dijalankan.

## Batch 5O — penyelarasan Word-only dan preflight MATRIX

- Parser XLSX yang sudah tidak memiliki jalur pemanggil dihapus dari PsychologyImportService, termasuk helper khusus pembacaan kolom spreadsheet. Tidak mengubah Bank Soal Akademik maupun ekspor laporan.
- DOCX yang mengandung gambar tertanam sekarang ditolak dengan pesan eksplisit. Parser sebelumnya hanya mengambil teks sehingga gambar berisiko hilang tanpa pemberitahuan. Penolakan ini bersifat sementara sampai ekstraksi gambar, staging media, relasi revisi, dan rollback terintegrasi.
- Teks Unicode, termasuk huruf Arab, tetap dibaca sebagai teks. Namun styling Word, hyperlink, gambar, dan properti arah paragraf RTL belum dipertahankan; dukungan rich text/RTL belum boleh diklaim.
- Preflight Editor Manual kini mewajibkan kelengkapan grid MATRIX untuk setiap kombinasi opsi × dimensi, sejalan dengan validasi staging Word.
- Koreksi konsistensi: MATRIX menggunakan dimensi pada scoring matrix; tidak mewajibkan dimension allocation map terpisah. Map tersebut bukan jalur alokasi skor MATRIX.

### Verifikasi
Perubahan ditinjau statis. PHP lint, uji DOCX Arab/format, uji media, dan runtime database belum dijalankan.


## Pembaruan lanjutan — renderer teks Word aman (4 Desember 2026)

- Parser per-item DOCX sekarang membangun HTML terbatas untuk konten pernyataan/pertanyaan dari WordprocessingML, bukan menyalin HTML dari dokumen.
- Run teks di-escape menggunakan UTF-8 HTML escaping sebelum tag presentasi ditambahkan.
- Formatting yang dipertahankan pada konten utama: bold, italic, underline, superscript, subscript, line break, tab, serta arah RTL dari properti paragraph bidi atau run rtl.
- Paragraf RTL diberi atribut `dir="rtl"` dan alignment kanan.
- Konten sel non-konten (kode, format, matriks, alokasi) tetap dibaca sebagai teks biasa. Pilihan respons masih diproses sebagai teks biasa.
- Hyperlink tidak dijadikan link aktif; teks run yang dapat dibaca tetap dipertahankan. Gambar embedded tetap ditolak secara eksplisit sampai alur media staging/commit/rollback siap.
- HTML yang dibentuk hanya menggunakan tag/atribut yang ditentukan parser. Ini bukan dukungan penuh seluruh fitur Word.

### Batas yang masih tersisa
- Rich text untuk pilihan respons belum dipertahankan.
- Gambar, caption/alt text, dan media relationship belum diimpor.
- Hyperlink aktif tidak dipertahankan.
- Belum ada DOCX fixture test untuk kombinasi bold/italic/underline, Arabic RTL, superscript/subscript, atau round-trip hasil preview.
- PHP lint dan runtime acceptance tetap wajib sebelum perubahan dinyatakan PASS.

### Status teknis
Perubahan renderer ditulis pada branch PR #14. Status ini adalah implementasi source, bukan bukti bahwa parsing sudah lulus runtime.


## Penyetaraan kontrak Manual Editor dan impor Word

- Jalur create dan revise item pada Manual Editor kini memanggil pemeriksaan kontrak jenis-butir terhadap jenis Bagian dan response mode.
- Pemeriksaan yang sama dipakai preflight versi, sehingga item lama yang tidak sesuai tidak lolos hanya karena dibuat sebelum validasi diperketat.
- Kode pilihan respons diwajibkan unik (case-insensitive) pada create/revise; format pilihan yang bukan array ditolak.
- Bagian Isian/Uraian hanya menerima item TEXT dan harus memakai model MANUAL.
- Item TEXT tidak boleh ditempatkan pada Bagian Pilihan Respons.
- MOST_LEAST tetap hanya untuk MATRIX + SINGLE_CHOICE.
- MULTIPLE_CHOICE harus ditempatkan pada Bagian dengan response mode MULTIPLE_CHOICE; format item pilihan satu harus pada SINGLE_CHOICE.
- Butir Isian pada model MANUAL wajib memiliki alokasi dimensi; aturan bobot 100% dan keanggotaan dimensi tetap diperiksa oleh penyimpanan mapping.
- MATRIX tidak diwajibkan memakai dimension allocation map terpisah; dimensi MATRIX berasal dari scoring matrix.

### Batas dan verifikasi
- Import Word tetap melalui staging/validation dan commit yang memanggil jalur penyimpanan item; kontrak section/type kini diperiksa kembali saat penyimpanan.
- Belum dijalankan PHP lint, JS check, atau runtime acceptance. Pemeriksaan ini adalah perubahan source; perlu fixture untuk setiap kombinasi jenis Bagian, response mode, dan tipe butir sebelum dianggap PASS.

## Penguatan validasi scoring pada jalur create/revise Manual Editor

Pemeriksaan lanjutan menemukan bahwa kontrak section/type dan pemeriksaan opsi unik sebelumnya belum benar-benar simetris: jalur revise belum memanggil pemeriksaan kontrak yang sama, sementara create memiliki blok pemeriksaan yang terduplikasi. Keduanya telah dirapikan.

Kedua jalur create dan revise sekarang menjalankan validasi scoring sebelum menulis revisi:
- Model MANUAL menolak payload matriks agar matriks MATRIX tidak tersimpan sebagai konfigurasi yang tampak aktif tetapi diabaikan engine.
- Model MATRIX mensyaratkan pilihan respons dan minimal satu dimensi versi.
- Grid harus lengkap untuk setiap kombinasi pilihan × dimensi versi.
- Tuple pilihan-dimensi duplikat, pilihan/dimensi di luar versi, role yang tidak dikenal, serta nilai poin non-finite/negatif ditolak.
- MOST_LEAST hanya menerima role SELECT/IGNORE, tidak menerima reverse scoring, dan tetap memeriksa theoretical maximum sesuai kontrak.
- Reverse item-level hanya untuk SINGLE_CHOICE; reverse item-level dan role REVERSE tidak boleh digunakan bersamaan.
- MATRIX objective tidak menerima dimension allocation map terpisah karena dimensi scoring berasal dari matriks.
- Skor maksimum pada create/revise harus sama dengan theoretical maximum berdasarkan aturan scoring yang saat ini dipakai preflight/engine.

Validasi ini berjalan pada service bersama, sehingga jalur Manual Editor dan Word import yang menggunakan createItem/reviseItem memperoleh pemeriksaan domain yang sama. Preflight versi tetap menjadi pemeriksaan ulang atas data tersimpan sebelum publikasi.

### Catatan kontrak nilai negatif

Audit lama mencatat nilai negatif sebagai keputusan domain yang belum difinalkan, sedangkan scoring runtime saat ini menolak poin negatif. Implementasi authoring mengikuti perilaku runtime yang fail-closed dan menolak nilai negatif; ini bukan keputusan psikometri baru bahwa instrumen tidak boleh menggunakan penalti. Semantik nilai negatif tetap perlu keputusan eksplisit pada master scoring contract sebelum fitur tersebut diaktifkan.

### Verifikasi

Perubahan baru ditinjau statis melalui source PR. PHP lint, unit/contract test, fixture DOCX, transaksi DB, dan runtime acceptance belum dijalankan. Jangan menyebut validasi ini PASS sebelum pengujian tersebut dilakukan.

## Integrasi gambar tertanam dari Template Word

Parser DOCX kini mengekstrak gambar tertanam melalui relasi internal dokumen Word dan menyimpannya menggunakan `QuestionMediaService::importImage()`. Dukungan dibatasi secara sengaja:
- Gambar hanya diterima pada field **Pernyataan / Pertanyaan** di format template Word blok terbaru.
- Gambar pada Pilihan Respons, Matriks Skor, Alokasi Dimensi, tabel format lama, atau relasi gambar yang tidak dikenal ditolak dengan pesan validasi; tidak diabaikan diam-diam.
- Format gambar yang diterima mengikuti layanan media bersama: JPG, PNG, dan WebP; maksimal 5 MB per gambar, maksimal 20 gambar per dokumen, dan total byte gambar maksimal 10 MB.
- Konten pernyataan menyimpan token `[[media:id]]`; commit item memanggil `QuestionMediaService::attachPsychology()` sehingga relasi media masuk ke `psych_item_revision_media` dalam transaksi item.
- Jika parsing atau pembuatan staging gagal, aset yang sempat dibuat dibersihkan. Setelah staging berhasil, aset tetap terlindungi karena `discardImport()` kini memeriksa referensi pada staging Akademik maupun staging Psikologi, selain referensi revisi.
- Jika commit item gagal, transaksi item/import di-rollback dan staging tetap tersedia untuk diperiksa atau dicoba ulang; aset tidak dibuang selama token masih direferensikan staging.

### Batasan dan risiko yang masih terbuka

- Gambar pada opsi belum didukung oleh parser Word; pengguna perlu menempatkan gambar pada field pernyataan atau memakai Manual Editor.
- Gambar VML/format lama dan gambar di tabel template lama ditolak secara eksplisit.
- Job staging yang dikecualikan tetap mempertahankan token dan aset agar baris dapat dipulihkan. Belum ada alur purge job staging yang menghapus aset yatim secara otomatis; jangan menghapus token atau aset tanpa pemeriksaan referensi.
- Preview job menampilkan thumbnail gambar pada kolom Media untuk gambar yang tertanam di field pernyataan; gambar yang tidak ada ditandai dengan tanda pisah.

### Verifikasi integrasi media

Source dan alur transaksi ditinjau statis. Belum ada fixture DOCX dengan gambar nyata yang dijalankan; belum diverifikasi hasil ekstraksi, MIME, tampilan media, commit/rollback DB, serta pembersihan aset pada server. PHP lint dan runtime acceptance juga belum dijalankan. Statusnya **implementasi sumber tersedia, belum teruji runtime**.

### Pembatalan job staging dan pembersihan aset media

Endpoint DELETE job impor kini tersedia untuk job yang belum COMMITTED. Service mengunci versi dan job, menolak pembatalan jika versi sudah terkunci atau job sudah commit, mengumpulkan token media dari payload, lalu menghapus baris staging dan job dalam satu transaksi. Setelah transaksi berhasil, `QuestionMediaService::discardImport()` dipanggil untuk setiap aset unik; layanan tersebut hanya menghapus aset lokal jika tidak ada referensi pada revisi Akademik, revisi Psikologi, staging Akademik, maupun staging Psikologi.

UI preview menyediakan aksi **Batalkan dan hapus job impor** dengan konfirmasi. Job yang sudah COMMITTED tidak menampilkan aksi tersebut. Aset pada baris yang hanya dikecualikan tetap dipertahankan agar baris dapat dipulihkan; pembatalan seluruh job menjadi jalur pembersihan eksplisit. Belum ada purge otomatis berdasarkan umur job.

## Pengujian kontrak normalisasi kode opsi

- Jalur create dan revise menormalkan option_key pada daftar opsi dan score_map menjadi huruf kapital setelah trim whitespace.
- Tujuannya menyamakan referensi matriks sebelum validasi dan penyimpanan; parser Word yang sudah menghasilkan huruf kapital dan Manual Editor kini memakai bentuk kanonis yang sama.
- Payload yang bukan array tidak diubah oleh normalizer agar tetap dapat ditolak oleh validasi tipe pada pemanggil.
- Ditambahkan unit test tests/unit/PsychologyOptionKeyNormalizationTest.php untuk normalisasi opsi dan matriks, preservasi payload invalid, serta penyamaan kode duplikat setelah normalisasi.
- Unit test belum dijalankan pada lingkungan PHP/PHPUnit. Hasilnya belum boleh dianggap PASS.

## Koreksi parser gambar untuk dokumen satu butir

Audit statis menemukan guard yang tanpa sengaja menolak gambar ketika DOCX hanya berisi satu tabel blok butir. Parser sebelumnya mensyaratkan minimal dua tabel, padahal template sah dengan satu butir hanya memiliki satu tabel blok. Guard tersebut dihapus; validasi lokasi gambar tetap mensyaratkan gambar berada pada sel Pernyataan / Pertanyaan dalam baris/tabel yang benar. Kasus ini sudah diperbaiki pada source, tetapi perlu fixture DOCX satu butir bergambar untuk membuktikan hasilnya di runtime.


## Penyelarasan validasi reverse scoring pada staging Word

Audit konsistensi menemukan bahwa validator staging Word belum sepenuhnya mengikuti kontrak create/revise dan preflight untuk pembalikan skor:
- Sebelumnya staging belum menolak pembalikan tingkat butir pada cara menjawab selain Pilih Satu.
- Staging belum menolak penggunaan bersamaan antara pembalikan tingkat butir dan role REVERSE pada matriks pilihan.
- Perhitungan theoretical maximum staging untuk item-level reverse sebelumnya memakai maksimum normal, bukan rumus `sum(dimension maxima) - minimum(option totals)` yang digunakan kontrak create/revise dan preflight.

Perbaikan pada `PsychologyImportService::validate()` kini memeriksa ketiga aturan tersebut. MOST_LEAST tetap tidak boleh memakai item-level reverse maupun role REVERSE. Ini merupakan koreksi validasi sumber; fixture DOCX dengan reverse scoring dan runtime tests masih harus dijalankan sebelum dinyatakan lulus.


Validator staging juga diberi guard untuk baris invalid tanpa opsi: baris tetap masuk status REVIEW dan theoretical maximum sementara menjadi 0, tanpa memanggil `min([])`. Ini mencegah payload Word yang tidak lengkap mengubah kesalahan validasi menjadi kegagalan proses validasi secara keseluruhan.


## Hardening scoring runtime terhadap matriks yang rusak/tidak lengkap

Audit snapshot scoring menemukan bahwa runtime MATRIX sebelumnya masih dapat menjumlahkan baris matriks ganda dan tidak memastikan setiap opsi memiliki satu aturan untuk setiap dimensi versi. Preflight dan Answer Sync sudah memeriksa sebagian kontrak tersebut, tetapi snapshot akhir harus tetap fail-closed karena menjadi sumber hasil resmi.

Perbaikan pada `PsychologyScoringService`:
- Snapshot scoring meneruskan daftar dimensi versi instrumen ke perhitungan item.
- MATRIX biasa menolak opsi/dimensi di luar versi, tuple ganda, grid opsi × dimensi yang tidak lengkap, dan konflik antara item-level reverse dengan role REVERSE.
- MOST_LEAST juga memeriksa seluruh grid opsi × dimensi, menolak tuple ganda dan referensi di luar versi, serta tetap membatasi role pada SELECT/IGNORE.
- Perhitungan maksimum per dimensi hanya mengakumulasi role SELECT; IGNORE tetap nol kontribusi.
- Pemeriksaan dilakukan kembali pada saat pembentukan snapshot, bukan hanya mengandalkan preflight atau validasi saat jawaban masuk.

Ini adalah hardening sumber statis. Belum ada pengujian database dengan matriks rusak, PHPUnit, lint, atau uji angka scoring end-to-end.


## Penyelarasan kontrak matriks Answer Sync dan snapshot

Audit lintas jalur menemukan Answer Sync sebelumnya hanya memastikan setiap opsi memiliki setidaknya satu baris matriks. Pemeriksaan tersebut belum memastikan seluruh pasangan opsi × dimensi pada versi instrumen tersedia dan belum menolak referensi dimensi di luar versi. Akibatnya, respons dapat diterima/ACK tetapi snapshot final kemudian menolak matriks yang sama.

Perbaikan:
- Query item Psikologi pada Answer Sync kini membawa `psych_instrument_version_id` dari Prepared Assignment.
- Validator MATRIX Answer Sync mengambil seluruh dimensi dari `psych_version_dimension` pada versi assignment tersebut.
- Pemeriksaan grid mewajibkan tepat satu tuple untuk setiap pasangan opsi × dimensi; tuple ganda, opsi/dimensi di luar versi, serta sel yang hilang ditolak.
- Aturan role dan reverse tetap dibatasi: REVERSE hanya untuk SINGLE_CHOICE, tidak boleh digabung dengan item-level reverse, dan MOST_LEAST hanya SELECT/IGNORE.
- Ditambahkan unit test terarah untuk grid lengkap, sel hilang, tuple ganda, dan referensi di luar grid.

Perubahan ini menyelaraskan gerbang Answer Sync dengan validasi fail-closed pada snapshot. Unit test, PHP lint, dan uji DB/runtime tetap harus dijalankan sebelum dinyatakan lulus.


## Validasi ulang Max Point pada Answer Sync dan snapshot

Audit lanjutan menemukan bahwa grid lengkap saja belum cukup: sumber authoring mensyaratkan Max Point sama dengan maksimum teoretis matriks, tetapi Answer Sync dan snapshot sebelumnya hanya membatasi skor aktual agar tidak melebihi Max Point. Data matriks yang berubah/rusak dapat tetap lolos apabila skor peserta kebetulan masih di bawah batas yang salah.

Perbaikan:
- Answer Sync menghitung ulang maksimum teoretis dari seluruh opsi × dimensi dan membandingkannya dengan `metadata_json.max_point` menggunakan toleransi 0,0001.
- Rumus mengikuti kontrak authoring: SINGLE_CHOICE normal mengambil skor opsi maksimum; SINGLE_CHOICE item-level reverse memakai jumlah maksimum dimensi dikurangi skor opsi minimum; MULTIPLE_CHOICE menjumlahkan skor maksimum setiap opsi; MOST_LEAST memakai dua kali jumlah maksimum tiap dimensi.
- Snapshot scoring mengulangi pemeriksaan yang sama secara independen, termasuk MOST_LEAST, sehingga snapshot tetap menjadi gerbang terakhir bila data berubah setelah Answer Sync.
- MOST_LEAST juga wajib memiliki minimal dua opsi; batas ini diperiksa kembali oleh Answer Sync dan snapshot, bukan hanya authoring.
- Ditambahkan unit test untuk maksimum teoretis MULTIPLE_CHOICE dan SINGLE_CHOICE reverse.

Unit test dan runtime DB belum dijalankan; perubahan ini belum dinyatakan lulus.


## Validasi ulang alokasi dimensi untuk scoring MANUAL

Audit snapshot menemukan bahwa distribusi nilai MANUAL memakai `dimension_map`, tetapi runtime belum memeriksa ulang bahwa mapping tidak kosong, tidak memiliki dimensi ganda, seluruh dimensi termasuk versi instrumen, dan total bobot tepat 100%.

Perbaikan:
- Snapshot kini memvalidasi mapping sebelum mengalokasikan maksimum maupun skor aktual.
- Mapping kosong, dimensi di luar versi, ID dimensi duplikat, bobot non-numerik/tidak finite, bobot di luar 0–100%, atau total bobot berbeda lebih dari 0,0001 dari 100% akan menggagalkan snapshot secara fail-closed.
- Distribusi skor dan maksimum memakai hasil mapping yang sama agar penyebut normalisasi per dimensi konsisten.
- Ditambahkan empat unit test: mapping valid, total bukan 100%, dimensi duplikat, dan dimensi di luar versi.

PHP lint, PHPUnit, dan uji DB/runtime belum dijalankan.


## Audit lanjutan — fail-closed norma dan rentang skor (9 Desember 2026)

- Validasi penyimpanan norma sekarang menolak batas minimum/maksimum yang numerik tetapi menghasilkan nilai non-finite (misalnya overflow menjadi INF), selain tetap menolak rentang terbalik.
- Lookup norma pada scoring runtime tidak lagi mengambil baris pertama jika satu skor cocok dengan lebih dari satu rentang pada versi, dimensi, dan kunci populasi yang sama. Kondisi overlap legacy/korup sekarang menggagalkan snapshot secara eksplisit agar kategori interpretasi tidak dipilih secara ambigu.
- Rentang yang tidak mencakup skor tetap menghasilkan tidak ada kecocokan; sistem tidak membuat kategori norma otomatis.
- Pemeriksaan ini adalah hardening source-level. PHP lint, PHPUnit, fixture norma overlap/gap, dan runtime DB belum dijalankan.


## Audit lanjutan — keterbacaan riwayat koreksi manual (9 Desember 2026)

- Endpoint riwayat audit Psikologi kini menyertakan before_json dan after_json dari audit log.
- UI riwayat menampilkan nilai sebelum/sesudah dan alasan koreksi untuk aksi MANUAL_SCORE. Entri audit tetap ditampilkan apabila JSON historis tidak valid.
- Data audit dan score_adjustment_log tetap append-only; perubahan ini hanya memperjelas pembacaan riwayat, bukan mengubah skor.
- PHP lint, JS syntax, dan uji endpoint/UI belum dijalankan.


## Preflight norma — rentang overlap dan gap (9 Desember 2026)

- Preflight versi DRAFT kini memeriksa ulang seluruh baris norma yang tersimpan, termasuk data lama: batas non-finite/terbalik dan rentang overlap dalam scope kunci populasi + dimensi yang sama menjadi error dan menghalangi publikasi.
- Celah di antara rentang yang valid dilaporkan sebagai warning, bukan error. Cakupan norma dapat memang parsial; runtime tetap menghasilkan status NO_MATCH/PARTIAL jika skor tidak memiliki kategori norma.
- Pemeriksaan ini tidak membuat atau mengubah kategori norma, tidak menyimpulkan norma populasi, dan tidak menganggap satu kelompok populasi berlaku untuk kelompok lain.
- Source-level only; PHP lint, fixture norma, dan uji preflight/runtime DB belum dijalankan.


### Kunci populasi norma wajib eksplisit

- Karena runtime hanya menerapkan norma dengan exact match terhadap `psych_population_key_snapshot`, penyimpanan norma sekarang mewajibkan `norm_group` non-kosong dengan format kunci yang valid.
- Preflight menandai norma legacy dengan kunci populasi kosong sebagai error agar norma yang tidak mungkin dipakai tidak ikut dipublikasikan seolah-olah aktif.
- Tidak ada fallback antar-populasi dan tidak ada kategori norma default.

## Audit lanjutan — konsistensi UI pada versi terkunci

- Ditemukan gap pada fungsi toggleEditor: kontrol edit dan upload impor hanya memeriksa status DRAFT, sedangkan seluruh service authoring juga mensyaratkan locked_at kosong.
- Akibatnya, versi berstatus DRAFT tetapi sudah memiliki locked_at (misalnya data transisi/legacy yang tidak konsisten) masih menampilkan form aktif; server menolak simpan sehingga operator mendapat UI yang seolah-olah dapat diedit.
- UI kini memakai satu kondisi DRAFT dan locked_at kosong untuk form, upload, dan tombol publikasi. Preflight tetap dapat dijalankan sebagai pemeriksaan baca; pemilihan versi dan pembuatan versi baru tetap mengikuti ketersediaan instrumen.
- Perubahan ini hanya menyelaraskan affordance UI dengan guard service; tidak mengubah lifecycle atau aturan lock.

## Audit lanjutan — pembersihan media pada pembatalan impor

- Ditemukan bug pada pola regex pembersihan media di discard(): pola sebelumnya mengharuskan backslash sebelum token [[media:ID]], padahal token yang disimpan parser Word tidak memakai backslash.
- Akibatnya media hasil ekstraksi DOCX berpotensi tertinggal sebagai file impor yatim ketika operator membatalkan job staging.
- Regex diperbaiki agar mengenali token [[media:ID]] pada konten butir maupun opsi. Tidak menghapus media yang bukan bagian dari job impor.


## Audit lanjutan — kode opsi otomatis pada impor Word

- Parser pilihan respons Word sebelumnya membentuk kode otomatis dengan `chr(65 + jumlah opsi)`. Setelah opsi ke-26, hasilnya menjadi tanda baca (misalnya `[`) yang tidak memenuhi kontrak kode opsi dan menyebabkan baris impor ditolak.
- Kode otomatis kini memakai label gaya spreadsheet: A–Z, AA, AB, dan seterusnya. Kode eksplisit dari dokumen tetap dipertahankan; duplikasi tetap ditolak oleh validasi staging.
- Perubahan ini memperbaiki batas jumlah opsi tanpa mengubah format input Word atau aturan scoring.
- Verifikasi masih source-level; fixture DOCX dengan lebih dari 26 opsi dan runtime import belum dijalankan.

- Audit lanjutan pada parser yang sama menemukan campuran kode eksplisit dan otomatis dapat menghasilkan tabrakan (contoh: opsi pertama berkode B, opsi berikutnya tanpa kode juga otomatis B). Generator kini melacak kode yang sudah dipakai dan melewati kandidat yang bertabrakan; duplikasi eksplisit tetap ditolak validasi.


## Audit lanjutan — nilai non-finite pada validasi staging Word

- Validasi staging sebelumnya memakai `is_numeric()` dan pemeriksaan nilai negatif untuk Skor Maksimum serta bobot alokasi dimensi. Notasi numerik overflow seperti `1e999` dapat lolos pemeriksaan awal sebagai nilai non-finite.
- Validator kini mensyaratkan nilai maksimum dan bobot dimensi juga lolos `is_finite()`, sebelum baris dinyatakan VALID. Ini menyamakan gerbang staging dengan validasi domain yang fail-closed.
- Perubahan source-level; fixture payload overflow dan uji runtime database belum dijalankan.


## Audit lanjutan — integritas arsip DOCX dan race kondisi lock versi

Audit upload dan ekstraksi DOCX menemukan dua celah:
- Arsip ZIP dapat memuat nama entry duplikat. Parser mengambil entry berdasarkan nama (getFromName), sehingga arsip ambigu tidak semestinya diproses.
- Status DRAFT/locked diperiksa sebelum parsing. Versi dapat terkunci selama parsing berlangsung, tetapi job staging masih sempat dibuat.

Perbaikan:
- Parser menolak entry ZIP yang nama/path-nya kosong, absolut, memakai segmen traversal, mengandung NUL, atau berduplikasi setelah normalisasi separator.
- Pemeriksaan nama makro dibuat case-insensitive; batas jumlah entry dan total ukuran hasil ekstraksi tetap berlaku.
- Sebelum membuat job staging, transaksi mengunci ulang baris versi dengan SELECT ... FOR UPDATE dan memeriksa status DRAFT serta locked_at. Jika versi sudah terkunci, transaksi dibatalkan, media hasil ekstraksi dibersihkan, dan respons menjadi VERSION_LOCKED.

Verifikasi masih source-level. Belum dijalankan PHP lint, fixture ZIP/DOCX ber-entry duplikat/path traversal, maupun uji konkurensi penguncian versi.


## Audit lanjutan — batas dimensi gambar DOCX

Pemeriksaan media menemukan bahwa batas byte dan MIME saja belum membatasi dimensi gambar. File gambar terkompresi yang kecil dapat mendeklarasikan dimensi sangat besar dan membebani proses decode/tampilan.

Perbaikan pada QuestionMediaService::importImage():
- Validasi header gambar dilakukan sekali dan memastikan metadata dimensi serta MIME tersedia.
- Lebar dan tinggi masing-masing dibatasi maksimal 10.000 piksel; total area dibatasi maksimal 25 megapiksel dengan perhitungan overflow-safe.
- MIME dari finfo harus termasuk JPG/PNG/WebP dan harus cocok dengan MIME hasil identifikasi gambar.
- Batas ukuran file 5 MB tetap berlaku untuk gambar tertanam DOCX.

Belum dijalankan PHP lint, fixture gambar dengan dimensi ekstrem, maupun pengujian decode/render pada browser. Status perbaikan source-level.


## Audit lanjutan — konsistensi tulis dan pembersihan file media

- Penulisan gambar hasil ekstraksi DOCX sebelumnya hanya memeriksa `file_put_contents() !== false`; penulisan parsial masih dapat dianggap berhasil dan dibuatkan record `media_assets` dengan ukuran/hash yang menggambarkan byte sumber, bukan file yang benar-benar tersimpan.
- Penyimpanan impor kini mensyaratkan jumlah byte tertulis sama persis dengan panjang data. Jika tidak, file parsial dibersihkan dan proses dihentikan sebelum record database dibuat.
- Pembersihan file setelah kegagalan insert, kegagalan upload, atau penghapusan record media kini mencatat warning jika file fisik gagal dihapus, sehingga kegagalan cleanup tidak lagi senyap.
- `discardImport()` tetap memeriksa referensi revisi Akademik/Psikologi dan payload staging, lalu mengunci record media serta mengulang pemeriksaan sebelum menghapus record. File fisik baru dibersihkan setelah transaksi penghapusan record berhasil.
- Verifikasi masih source-level; PHP lint, simulasi disk penuh/short write, kegagalan unlink, serta uji konkurensi referensi media belum dijalankan.


## Audit lanjutan — keamanan penyajian file media peserta

- Endpoint media peserta sudah membatasi akses melalui kepemilikan Attempt aktif dan keanggotaan media pada `prepared_assignment_media`; pemeriksaan otorisasi ini dipertahankan.
- Respons file kini memvalidasi ekstensi dan MIME dengan allowlist JPG/PNG/WebP, memastikan MIME aktual melalui `finfo`, memeriksa `realpath` agar file berada tepat di direktori penyimpanan media, serta membatasi ukuran respons maksimal 10 MB.
- `Content-Type` tidak lagi langsung mempercayai nilai database; `Content-Length` dan pemeriksaan jumlah byte hasil baca ditambahkan. Header `nosniff` dan cache privat tetap dipakai.
- Verifikasi masih source-level; PHP lint, uji akses lintas peserta/assignment, file hilang, MIME mismatch, symlink, dan pengujian streaming belum dijalankan.


## Audit lanjutan — manifest dan rendering media Akademik/Psikologi

- Jalur integrasi peserta sudah memiliki rantai yang konsisten: Preparation Akademik mengumpulkan `soal_revision_media`, Preparation Psikologi mengumpulkan `psych_item_revision_media`, keduanya menyimpan ke `prepared_assignment_media`; Bootstrap membaca manifest assignment, lalu `exam-runtime-state.js` membangun `mediaMap` yang dipakai `question-renderer.js` untuk mengganti `[[media:ID]]` menjadi gambar/audio/video.
- `exam-bootstrap.js` menyimpan manifest dan cache media per Attempt; `exam-media.js` hanya mem-prefetch gambar kritis ke IndexedDB. Renderer memakai `mediaMap` yang sama untuk konten butir dan opsi, sehingga directive gambar pada opsi juga didukung.
- Gap yang ditemukan ada pada endpoint preview Manager: file lokal hanya diperiksa pola nama dan keberadaannya, sementara MIME dari database langsung dipakai dan path fisik belum dikonfirmasi. Endpoint kini memvalidasi ekstensi/MIME allowlist, MIME aktual, `realpath` direktori, ukuran maksimum 10 MB, dan jumlah byte hasil baca.
- Upload gambar manual sebelumnya hanya membatasi ukuran byte dan MIME; sekarang juga memvalidasi header gambar serta batas dimensi 10.000 × 10.000 dan luas maksimum 25 megapiksel, sama seperti gambar hasil ekstraksi DOCX.
- Pemeriksaan kode mengonfirmasi manifest Psikologi sudah tersedia; tidak dilakukan perubahan pada kontrak manifest. PHP lint, pemeriksaan syntax JavaScript, dan uji browser online/offline untuk gambar butir/opsi Akademik maupun Psikologi masih belum dijalankan.


## Audit lanjutan — cache media IndexedDB dan pemulihan offline

- Bootstrap menyimpan manifest per Attempt dan mem-prefetch gambar kritis dengan batas concurrency 4; media cache memakai kunci gabungan `attempt_id` + `media_id`, sehingga cache tidak bercampur antar-Attempt.
- Ditemukan dua gap pada jalur cache: Blob dari IndexedDB sebelumnya dipercaya tanpa pemeriksaan tipe/ukuran, dan object URL yang diganti saat pemuatan ulang tetap hidup sampai halaman ditutup.
- `exam-media.js` kini hanya menerima Blob JPEG/PNG/WebP dengan ukuran 1 byte–10 MB, menghapus cache Blob yang tidak valid, memvalidasi hasil unduhan sebelum menyimpan, dan mencabut object URL lama ketika URL untuk media yang sama diganti.
- `question-renderer.js` kini menampilkan pesan pemulihan yang jelas jika gambar gagal dimuat, bukan membiarkan ikon gambar rusak tanpa keterangan. Berlaku pada media yang dirender dari konten butir maupun opsi karena keduanya menggunakan renderer yang sama.
- Jalur offline tetap menggunakan cache per Attempt; bila gambar belum pernah berhasil di-cache, renderer menampilkan pesan gagal muat dan tidak menganggap paket media lengkap. Uji browser online/offline, quota IndexedDB, dan pemulihan setelah reload masih menunggu tahap pengujian terkontrol.
