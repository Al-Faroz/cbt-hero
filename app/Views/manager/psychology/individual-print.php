<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= esc($pageTitle ?? 'Laporan Individu Psikologis') ?> | CBT-HERO</title>
<style>
*{box-sizing:border-box}body{font:12px/1.5 Arial,sans-serif;color:#17202a;margin:24px}.toolbar{display:flex;gap:8px;margin-bottom:18px}.toolbar button{padding:8px 12px;border:1px solid #98a2b3;background:#fff;border-radius:4px}h1{font-size:21px;margin:0 0 4px}.muted{color:#667085}.meta,.panel{border:1px solid #d0d5dd;border-radius:6px;padding:12px;margin:12px 0}.meta-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}.label{color:#667085;font-size:10px;text-transform:uppercase}.value{font-weight:600}h2{font-size:14px;margin:0 0 8px}table{border-collapse:collapse;width:100%;margin-top:8px}th,td{border:1px solid #d0d5dd;padding:7px;text-align:left;vertical-align:top}th{background:#f2f4f7}.num{text-align:right}.profile{display:grid;gap:7px;margin-top:10px}.profile-row{display:grid;grid-template-columns:150px 1fr 48px;gap:8px;align-items:center}.track{height:9px;background:#eaecf0;border-radius:20px;overflow:hidden}.bar{height:9px;background:#475467;border-radius:20px}.note{margin-top:16px;color:#475467;font-size:10px}@media print{body{margin:0}.toolbar{display:none}.panel,.meta{break-inside:avoid}@page{size:A4 portrait;margin:14mm}}
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button><button type="button" onclick="window.close()">Tutup</button></div>
<?php $result = $data['result'] ?? []; $payload = $data['payload'] ?? []; ?>
<h1>Laporan Individu Hasil Psikologis</h1>
<div class="muted"><?= esc($result['instrument_name'] ?? 'Instrumen Psikologi') ?> · <?= esc($result['version_label'] ?? '') ?></div>
<section class="meta">
 <div class="meta-grid">
  <div><div class="label">Nama Peserta</div><div class="value"><?= esc($result['nama_snapshot'] ?? '-') ?></div></div>
  <div><div class="label">Nomor Peserta</div><div class="value"><?= esc($result['nomor_peserta_snapshot'] ?? '-') ?></div></div>
  <div><div class="label">Rombel</div><div class="value"><?= esc($result['rombel_snapshot'] ?? '-') ?></div></div>
  <div><div class="label">Status Hasil</div><div class="value"><?= !empty($result['is_final']) ? 'FINAL' : 'PROVISIONAL' ?></div></div>
  <div><div class="label">Tanggal Finalisasi</div><div class="value"><?= esc($result['finalized_at'] ?? '-') ?></div></div>
  <div><div class="label">Status Scoring</div><div class="value"><?= esc($result['scoring_status'] ?? '-') ?></div></div>
 </div>
</section>
<section class="panel">
 <h2>Ringkasan Skor</h2>
 <div class="meta-grid">
  <div><div class="label">Skor Mentah</div><div class="value"><?= esc($result['final_score'] ?? '-') ?></div></div>
  <div><div class="label">Skor Normalisasi</div><div class="value"><?= esc($payload['total_normalized_score'] ?? '-') ?><?= isset($payload['total_normalized_score']) ? ' / 100' : '' ?></div></div>
  <div><div class="label">Status Normalisasi</div><div class="value"><?= esc($payload['normalization_status'] ?? 'NOT_CONFIGURED') ?></div></div>
  <div><div class="label">Kunci Populasi</div><div class="value"><?= esc($payload['population_key_snapshot'] ?? '-') ?></div></div>
 </div>
 <?php if (!empty($payload['total_norm']) && is_array($payload['total_norm'])): ?>
 <p><strong><?= esc($payload['total_norm']['category'] ?? '') ?></strong><br><?= esc($payload['total_norm']['interpretation'] ?? '') ?></p>
 <?php endif; ?>
</section>
<section class="panel">
 <h2>Hasil per Dimensi</h2>
 <table><thead><tr><th>Dimensi</th><th>Skor Mentah</th><th>Skor Normalisasi</th><th>Kategori</th><th>Interpretasi</th></tr></thead><tbody>
 <?php foreach (($data['dimensions'] ?? []) as $dimension): ?>
 <tr><td><?= esc(($dimension['code'] ?? '') . ' · ' . ($dimension['name'] ?? '')) ?></td><td class="num"><?= esc($dimension['raw_score'] ?? '-') ?></td><td class="num"><?= esc($dimension['normalized_score'] ?? '-') ?></td><td><?= esc($dimension['category'] ?? '-') ?></td><td><?= esc($dimension['interpretation'] ?? '-') ?></td></tr>
 <?php endforeach; ?>
 <?php if (empty($data['dimensions'])): ?><tr><td colspan="5">Data dimensi tidak tersedia.</td></tr><?php endif; ?>
 </tbody></table>
 <div class="profile" aria-label="Profil skor normalisasi per dimensi">
 <?php foreach (($data['dimensions'] ?? []) as $dimension): ?>
  <?php if (isset($dimension['normalized_score']) && is_numeric($dimension['normalized_score'])): $width = max(0, min(100, (float) $dimension['normalized_score'])); ?>
  <div class="profile-row"><span><?= esc($dimension['code'] ?? '') ?></span><div class="track"><div class="bar" style="width:<?= esc((string) $width) ?>%"></div></div><strong><?= esc((string) $dimension['normalized_score']) ?></strong></div>
  <?php endif; ?>
 <?php endforeach; ?>
 </div>
</section>
<section class="panel">
 <h2>Ringkasan Respons per Butir</h2>
 <table><thead><tr><th>No.</th><th>Tipe Butir</th><th>Skor</th><th>Status</th></tr></thead><tbody>
 <?php foreach (($data['items'] ?? []) as $item): ?>
 <tr><td><?= esc($item['sequence_no'] ?? '-') ?></td><td><?= esc($item['item_type'] ?? '-') ?></td><td class="num"><?= esc($item['raw_score'] ?? '-') ?></td><td><?= esc($item['scoring_state'] ?? '-') ?></td></tr>
 <?php endforeach; ?>
 <?php if (empty($data['items'])): ?><tr><td colspan="4">Detail butir tidak tersedia.</td></tr><?php endif; ?>
 </tbody></table>
</section>
<p class="note">Laporan ini merupakan ringkasan hasil instrumen dan norma yang disediakan penyusun. Skor dan kategori tidak dengan sendirinya merupakan diagnosis atau kesimpulan klinis. Hasil tidak ditampilkan kepada peserta.</p>
</body></html>
