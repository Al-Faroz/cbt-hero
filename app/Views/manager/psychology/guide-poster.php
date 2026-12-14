<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panduan Instrumen Psikologi - CBT-HERO</title>
    <style>
        :root{--ink:#17251f;--muted:#5d6b64;--green:#164c38;--mint:#eaf3ed;--gold:#d9a441;--line:#d8e1db;--paper:#fff}
        *{box-sizing:border-box}
        body{margin:0;background:#e8ede9;color:var(--ink);font-family:Arial,Helvetica,sans-serif}
        .toolbar{max-width:210mm;margin:14px auto 10px;display:flex;justify-content:space-between;align-items:center;gap:12px}
        .toolbar a,.toolbar button{border:0;border-radius:8px;padding:10px 14px;font-weight:700;text-decoration:none;cursor:pointer}
        .toolbar a{color:var(--green);background:#fff}.toolbar button{background:var(--green);color:#fff}
        .poster{width:210mm;min-height:297mm;margin:0 auto 20px;padding:12mm;background:var(--paper);box-shadow:0 8px 32px #1b382522;display:flex;flex-direction:column;gap:5mm}
        .hero{background:var(--green);color:#fff;border-radius:5mm;padding:8mm;position:relative;overflow:hidden}
        .eyebrow{font-size:8pt;letter-spacing:2px;text-transform:uppercase;color:#d9e9df;font-weight:700}
        h1{font-size:27pt;line-height:1.05;margin:3mm 0 2mm;max-width:155mm}
        .hero p{font-size:10pt;line-height:1.45;margin:0;max-width:160mm;color:#edf5ef}
        .hero-mark{position:absolute;right:8mm;top:8mm;border:1px solid #ffffff66;border-radius:50%;width:25mm;height:25mm;display:grid;place-items:center;font-size:21pt;font-weight:800;color:#f0d18d}
        .intro{display:grid;grid-template-columns:1fr 1fr;gap:4mm}
        .note{border:1px solid var(--line);border-radius:3mm;padding:3.5mm 4mm;font-size:8.4pt;line-height:1.4}
        .note strong{color:var(--green)}
        .section-title{display:flex;align-items:center;gap:2.5mm;margin:0 0 2.5mm;font-size:12pt;color:var(--green)}
        .num{width:7mm;height:7mm;border-radius:50%;background:var(--gold);color:#fff;display:inline-grid;place-items:center;font-size:9pt;font-weight:800;flex:none}
        .grid{display:grid;grid-template-columns:1fr 1fr;gap:3mm}
        .tile{border:1px solid var(--line);border-radius:3mm;padding:3mm 3.5mm}
        .tile h3{font-size:9pt;margin:0 0 1mm;color:var(--green)}
        .tile p{font-size:7.7pt;line-height:1.35;color:var(--muted);margin:0}
        .formats{display:grid;grid-template-columns:repeat(3,1fr);gap:2.5mm}
        .format{background:var(--mint);border-radius:2.5mm;padding:2.8mm}
        .format b{display:block;font-size:8.5pt;color:var(--green);margin-bottom:1mm}
        .format span{font-size:7.3pt;line-height:1.3;color:#46584e;display:block}
        .flow{display:grid;grid-template-columns:repeat(4,1fr);gap:2mm}
        .step{position:relative;border:1px solid var(--line);border-radius:3mm;padding:3mm 2.5mm 2.5mm;text-align:center;min-height:19mm}
        .step strong{display:block;color:var(--green);font-size:8pt;margin-bottom:1mm}
        .step span{font-size:6.8pt;color:var(--muted);line-height:1.2;display:block}
        .step em{position:absolute;left:2mm;top:1.5mm;font-style:normal;font-weight:800;font-size:7pt;color:#b07b1d}
        .rules{display:grid;grid-template-columns:1fr 1fr;gap:3mm}
        .rulebox{border:1px solid var(--line);border-radius:3mm;padding:3mm}.rulebox:last-child{grid-column:1/-1}
        .rulebox h3{margin:0 0 2mm;color:var(--green);font-size:9pt}
        ul{padding-left:4mm;margin:0}
        li{font-size:7.3pt;line-height:1.35;margin:0 0 1.2mm}
        .warning{background:#fff7e7;border-left:3px solid var(--gold);padding:3mm 3.5mm;border-radius:2mm;font-size:7.5pt;line-height:1.4}
        .footer{margin-top:auto;border-top:1px solid var(--line);padding-top:2.5mm;display:flex;justify-content:space-between;gap:5mm;color:var(--muted);font-size:7pt}
        .footer strong{color:var(--green)}
        @page{size:A4 portrait;margin:0}
        @media print{body{background:#fff}.toolbar{display:none}.poster{margin:0;box-shadow:none;width:210mm;min-height:297mm;height:297mm;page-break-after:avoid;break-after:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
        @media screen and (max-width:800px){.toolbar{margin:10px;padding:0 10px}.poster{width:100%;min-height:0;padding:22px;gap:14px}.hero{padding:24px}.hero-mark{display:none}h1{font-size:28px}.intro,.grid,.rules{grid-template-columns:1fr}.formats{grid-template-columns:1fr 1fr}.flow{grid-template-columns:1fr 1fr}.footer{flex-direction:column}}
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?= esc(base_url('manager/master-ujian/psikologi'), 'attr') ?>">&#8592; Kembali ke Instrumen Psikologi</a>
        <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
    </div>
    <main class="poster">
        <header class="hero">
            <div class="eyebrow">CBT-HERO · Panduan Penyusun</div>
            <h1>Menyusun Instrumen Psikologi</h1>
            <p>Panduan ringkas menyiapkan bagian, dimensi, butir, pilihan respons, dan aturan penskoran sebelum instrumen digunakan.</p>
            <div class="hero-mark">Ψ</div>
        </header>

        <div class="intro">
            <div class="note"><strong>Instrumen psikologi</strong> digunakan untuk mengumpulkan respons peserta berdasarkan tujuan pengukuran. Kategori V1: Kepribadian, Minat, Sikap, Motivasi, dan Gaya dan Kebiasaan Belajar.</div>
            <div class="note"><strong>Catatan aplikasi:</strong> pilih kategori yang sesuai, lalu tuliskan tujuan/kegunaan pengukuran secara jelas pada keterangan instrumen.</div>
        </div>

        <section>
            <h2 class="section-title"><span class="num">1</span> Kenali bagian penyusun instrumen</h2>
            <div class="grid">
                <div class="tile"><h3>Bagian</h3><p>Kelompok butir dalam instrumen. Setiap bagian menentukan jenis konten dan cara peserta menjawab.</p></div>
                <div class="tile"><h3>Dimensi Pengukuran</h3><p>Aspek yang diukur, misalnya Ketelitian atau Motivasi. Kode dimensi dipakai dalam matriks skor.</p></div>
                <div class="tile"><h3>Butir</h3><p>Pernyataan atau pertanyaan yang dibaca dan dijawab peserta. Setiap butir memiliki kode, urutan, dan format.</p></div>
                <div class="tile"><h3>Pilihan Respons & Skor</h3><p>Pilihan yang tersedia bagi peserta beserta aturan skor per dimensi jika menggunakan penskoran Matriks.</p></div>
            </div>
        </section>

        <section>
            <h2 class="section-title"><span class="num">2</span> Pilih format butir sesuai cara menjawab</h2>
            <div class="formats">
                <div class="format"><b>Pilihan Tunggal</b><span>Peserta memilih satu jawaban dari pilihan yang tersedia.</span></div>
                <div class="format"><b>Likert</b><span>Peserta memilih tingkat respons, misalnya Sangat Tidak Sesuai hingga Sangat Sesuai.</span></div>
                <div class="format"><b>Forced-Choice</b><span>Versi saat ini: peserta memilih satu pernyataan dari beberapa pilihan; bukan pemeringkatan pasangan.</span></div>
                <div class="format"><b>Pilih Satu</b><span>Peserta memilih tepat satu pilihan jawaban.</span></div>
                <div class="format"><b>Sesuai / Tidak Sesuai</b><span>Peserta memilih satu pernyataan yang sesuai dan satu yang tidak sesuai; pilihan harus berbeda.</span></div>
                <div class="format"><b>Pilih Lebih dari Satu</b><span>Peserta dapat memilih lebih dari satu jawaban.</span></div>
                <div class="format"><b>Isian</b><span>Peserta mengisi jawaban dalam bentuk teks. Bagian isian/uraian menggunakan format ini.</span></div>
            </div>
        </section>

        <section>
            <h2 class="section-title"><span class="num">3</span> Ikuti wizard penyusunan di CBT-HERO</h2>
            <div class="flow">
                <div class="step"><em>01</em><strong>Identitas Instrumen</strong><span>Pilih Kegiatan Psikologi, isi nama, kategori, tujuan/kegunaan, lalu buat versi DRAFT.</span></div>
                <div class="step"><em>02</em><strong>Susunan Bagian</strong><span>Atur nama, urutan, petunjuk, jenis respons, dan jumlah butir rencana setiap Bagian.</span></div>
                <div class="step"><em>03</em><strong>Dimensi</strong><span>Tambahkan kode, nama, definisi, dan urutan Dimensi Pengukuran.</span></div>
                <div class="step"><em>04</em><strong>Penskoran</strong><span>Pilih MATRIX atau MANUAL. Nilai matriks ditentukan penyusun, bukan ditebak aplikasi.</span></div>
                <div class="step"><em>05</em><strong>Ringkasan</strong><span>Periksa identitas, bagian, jumlah butir, dimensi, tipe respons, model skor, dan kelengkapan.</span></div>
                <div class="step"><em>06</em><strong>Template Word</strong><span>Unduh DOCX dari versi DRAFT. Kerangka mengikuti Bagian, Dimensi, model, dan jumlah butir.</span></div>
                <div class="step"><em>07</em><strong>Isi & Impor Butir</strong><span>Gunakan Editor Manual atau unggah DOCX ke staging, validasi, preview, lalu commit.</span></div>
                <div class="step"><em>08</em><strong>Preflight & Publikasi</strong><span>Selesaikan temuan wajib. Publikasikan hanya jika preflight domain dan scoring lulus.</span></div>
            </div>
        </section>

        <section>
            <h2 class="section-title"><span class="num">4</span> Pahami model penskoran dan impor</h2>
            <div class="rules">
                <div class="rulebox">
                    <h3>Kecocokan bagian dan format</h3>
                    <ul>
                        <li><strong>Bagian Pilihan Respons + Pilih satu:</strong> Pilihan Tunggal, Likert, Forced-Choice, SELECT_ONE, atau MOST_LEAST (Sesuai / Tidak Sesuai).</li>
                        <li><strong>Bagian Pilihan Respons + Pilih lebih dari satu:</strong> format MULTIPLE_CHOICE.</li>
                        <li><strong>Bagian Isian / Uraian + Isian teks:</strong> format TEXT/Isian.</li>
                    </ul>
                </div>
                <div class="rulebox">
                    <h3>Model penskoran</h3>
                    <ul>
                        <li><strong>Matriks:</strong> pilihan respons dinilai otomatis menggunakan matriks skor pada dimensi. Matriks harus lengkap sesuai aturan validasi aplikasi.</li>
                        <li><strong>Manual:</strong> skor butir dinilai manual; model ini tidak menggunakan matriks skor otomatis.</li>
                        <li><strong>Pembalikan skor:</strong> hanya untuk tipe butir yang mendukungnya. MOST_LEAST tidak menggunakan reverse scoring.</li>
                        <li><strong>Alokasi dimensi:</strong> opsional untuk pembagian skor butir manual; jika diisi, total bobot harus 100%.</li>
                    </ul>
                </div>
                <div class="rulebox">
                    <h3>Template & proses impor</h3>
                    <ul>
                        <li><strong>Word (.docx) saja:</strong> template mengikuti Bagian, Dimensi, dan jumlah butir yang direncanakan pada versi DRAFT yang dipilih.</li>
                        <li>Buat minimal satu Bagian dan satu Dimensi sebelum mengunduh template. Total rencana maksimal 200 butir per file.</li>
                        <li>Isi pernyataan, pilihan respons, matriks skor, dan alokasi dimensi. Jangan menebak atau meminta aplikasi membuat nilai psikometri.</li>
                        <li>Unggah DOCX maksimal 5 MB. Gambar pada Pernyataan: JPG/PNG/WebP, maksimal 20 gambar, 5 MB per gambar, total 10 MB.</li>
                        <li>Di Editor Manual, gambar dapat dipasang pada Pernyataan maupun Pilihan Respons. Di Word, gambar hanya boleh berada pada area Pernyataan.</li>
                        <li>Validasi, periksa pratinjau, perbaiki atau keluarkan baris bermasalah, lalu commit. Manual Editor tetap tersedia sebagai jalur alternatif.</li>
                    </ul>
                </div>
            </div>
        </section>

        <div class="warning"><strong>Ingat:</strong> membuat instrumen bukan sekadar menulis pertanyaan. Pastikan tujuan pengukuran, dimensi, format respons, dan aturan skor saling sesuai. Hasil validasi CBT-HERO harus diperiksa sebelum data di-commit. Publikasi versi dan penggunaan pada Preparation akan membatasi perubahan.</div>

        <footer class="footer">
            <span><strong>CBT-HERO</strong> · Panduan penggunaan Instrumen Psikologi</span>
            <span>Ukuran A4 · Cetak atau pilih “Simpan sebagai PDF” pada dialog cetak browser</span>
        </footer>
    </main>
</body>
</html>
