<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= esc($pageTitle ?? 'Laporan Psikologis') ?> | CBT-HERO</title>
<style>
*{box-sizing:border-box}body{font:12px/1.5 Arial,sans-serif;color:#17202a;margin:20px}.toolbar{display:flex;gap:8px;margin-bottom:18px}.toolbar button{padding:8px 12px;border:1px solid #9aa4af;background:#fff;border-radius:4px}h1{font-size:21px;margin:0 0 4px}h2{font-size:15px;margin:22px 0 8px}.muted{color:#586575}.meta{margin:0 0 14px}.summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.metric{border:1px solid #d5dbe1;padding:8px;border-radius:4px}.metric strong{display:block;font-size:17px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;font-size:10px}th,td{border:1px solid #cbd2d9;padding:5px 6px;vertical-align:top}th{background:#eef2f6;text-align:left}.num{text-align:right}.profile{display:grid;gap:7px}.profile-row{display:grid;grid-template-columns:minmax(110px,180px) 1fr 45px;gap:8px;align-items:center}.track{height:12px;background:#edf0f3;border-radius:8px;overflow:hidden}.bar{height:100%;background:#527a67}.note{border-left:3px solid #8796a5;padding:8px 10px;background:#f5f7f9;margin-top:14px}.page-break{break-before:page}@media print{body{margin:0}.toolbar{display:none}.table-wrap{overflow:visible}thead{display:table-header-group}tr{break-inside:avoid}.metric,.note{break-inside:avoid}@page{size:A4 landscape;margin:10mm}}@media(max-width:650px){.summary{grid-template-columns:1fr 1fr}.profile-row{grid-template-columns:100px 1fr 40px}}
</style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button><button type="button" onclick="window.close()">Tutup</button></div>
<?php if (($report['type'] ?? '') === 'schedule'): ?>
<h1><?= esc($report['title']) ?></h1>
<p class="meta muted"><?= esc($report['subtitle'] ?? '') ?></p>
<div class="summary">
<div class="metric"><span class="muted">Peserta dengan hasil aktif</span><strong><?= (int) ($report['summary']['result_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Scoring lengkap</span><strong><?= (int) ($report['summary']['complete_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Belum lengkap / pending</span><strong><?= (int) ($report['summary']['pending_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Hasil FINAL</span><strong><?= (int) ($report['summary']['final_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Hasil PROVISIONAL</span><strong><?= (int) ($report['summary']['provisional_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Mismatch versi</span><strong><?= (int) ($report['summary']['version_mismatch_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Mismatch finalisasi</span><strong><?= (int) ($report['summary']['finalization_mismatch_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Pointer Attempt pengganti</span><strong><?= (int) ($report['summary']['attempt_replacement_mismatch_count'] ?? 0) ?></strong></div>
<div class="metric"><span class="muted">Pointer versi snapshot</span><strong><?= (int) ($report['summary']['snapshot_version_mismatch_count'] ?? 0) ?></strong></div>
</div>
<h2>Statistik skor total</h2>
<table><thead><tr><th>Jenis Skor</th><th>Jumlah (n)</th><th>Rata-rata</th><th>Median</th><th>Minimum</th><th>Maksimum</th><th>Standar Deviasi</th></tr></thead><tbody>
<?php foreach (['Skor Mentah' => 'raw_score', 'Skor Normalisasi' => 'normalized_score'] as $label => $key): $stat = $report['summary'][$key] ?? []; ?>
<tr><td><?= esc($label) ?></td><td><?= (int) ($stat['count'] ?? 0) ?></td><td><?= esc($stat['mean'] ?? '—') ?></td><td><?= esc($stat['median'] ?? '—') ?></td><td><?= esc($stat['min'] ?? '—') ?></td><td><?= esc($stat['max'] ?? '—') ?></td><td><?= esc($stat['standard_deviation'] ?? '—') ?></td></tr>
<?php endforeach ?>
</tbody></table>
<h2>Statistik per dimensi</h2>
<table><thead><tr><th>Dimensi</th><th>n mentah</th><th>Rata-rata mentah</th><th>Median</th><th>Min</th><th>Max</th><th>n normalisasi</th><th>Rata-rata normalisasi</th></tr></thead><tbody>
<?php foreach (($report['summary']['dimensions'] ?? []) as $dimension): ?>
<tr><td><?= esc(($dimension['code'] ?? '') . ' · ' . ($dimension['name'] ?? '')) ?></td><td><?= (int) ($dimension['raw_score']['count'] ?? 0) ?></td><td><?= esc($dimension['raw_score']['mean'] ?? '—') ?></td><td><?= esc($dimension['raw_score']['median'] ?? '—') ?></td><td><?= esc($dimension['raw_score']['min'] ?? '—') ?></td><td><?= esc($dimension['raw_score']['max'] ?? '—') ?></td><td><?= (int) ($dimension['normalized_score']['count'] ?? 0) ?></td><td><?= esc($dimension['normalized_score']['mean'] ?? '—') ?></td></tr>
<?php endforeach ?>
</tbody></table>
<h2>Daftar hasil aktif</h2>
<?php if (!empty($report['items_restricted'])): ?>
<p class="muted">Daftar identitas dan skor individual tidak disertakan karena akun ini tidak memiliki izin melihat detail respons Psikologi.</p>
<?php else: ?>
<div class="table-wrap"><table><thead><tr><?php foreach (($report['headers'] ?? []) as $header): ?><th><?= esc($header) ?></th><?php endforeach ?></tr></thead><tbody>
<?php if (empty($report['rows'])): ?><tr><td colspan="<?= max(1, count($report['headers'] ?? [])) ?>">Belum ada hasil aktif.</td></tr>
<?php else: foreach ($report['rows'] as $row): ?><tr><?php foreach ($row as $value): ?><td><?= esc((string) ($value === '' ? '—' : $value)) ?></td><?php endforeach ?></tr><?php endforeach; endif ?>
</tbody></table></div>
<?php endif ?>
<?php else: $result = $report['result'] ?? []; $payload = $report['payload'] ?? []; $scoresComplete = (string) ($result['scoring_status'] ?? '') === 'COMPLETE'; $resultStatus = $scoresComplete ? (!empty($result['is_final']) ? 'FINAL' : 'PROVISIONAL') : ((string) ($result['scoring_status'] ?? '') ?: 'PENDING'); ?>
<h1><?= esc($report['title'] ?? 'Laporan Individual Psikologis') ?></h1>
<p class="meta muted"><?= esc($result['instrument_name'] ?? '') ?> · <?= esc($result['version_label'] ?? '') ?></p>
<p class="meta muted">Snapshot: <?= esc($result['created_at'] ?? '—') ?> · Finalisasi: <?= esc($result['finalized_at'] ?? '—') ?></p>
<div class="summary">
<div class="metric"><span class="muted">Nama peserta</span><strong><?= esc($result['nama_snapshot'] ?? '—') ?></strong><span><?= esc($result['nomor_peserta_snapshot'] ?? '') ?></span></div>
<div class="metric"><span class="muted">Rombel</span><strong><?= esc($result['rombel_snapshot'] ?? '—') ?></strong></div>
<div class="metric"><span class="muted">Status hasil</span><strong><?= esc($resultStatus) ?></strong><span><?= esc($result['scoring_status'] ?? '') ?></span></div>
<div class="metric"><span class="muted">Skor mentah total</span><strong><?= esc($scoresComplete ? ($result['final_score'] ?? '—') : '—') ?></strong></div>
<div class="metric"><span class="muted">Skor normalisasi total</span><strong><?= esc($scoresComplete ? ($payload['total_normalized_score'] ?? '—') : '—') ?><?= $scoresComplete && isset($payload['total_normalized_score']) ? ' / 100' : '' ?></strong><span><?= esc($payload['normalization_status'] ?? 'NOT_CONFIGURED') ?></span></div>
<div class="metric"><span class="muted">Kunci populasi</span><strong><?= esc($payload['population_key_snapshot'] ?? '—') ?></strong></div>
</div>
<?php if ($scoresComplete && !empty($payload['total_norm'])): ?><h2>Norma total</h2><p><strong><?= esc($payload['total_norm']['category'] ?? '') ?></strong> <?= esc($payload['total_norm']['interpretation'] ?? '') ?></p><?php endif ?>
<h2>Profil dimensi</h2>
<?php $plottable = $scoresComplete ? array_values(array_filter(($report['dimensions'] ?? []), static fn($d) => isset($d['normalized_score']) && is_numeric($d['normalized_score']) && (float) $d['normalized_score'] >= 0 && (float) $d['normalized_score'] <= 100)) : []; ?>
<?php if ($plottable): ?><div class="profile"><?php foreach ($plottable as $dimension): ?><div class="profile-row"><span><?= esc(($dimension['code'] ?? '') . ' · ' . ($dimension['name'] ?? '')) ?></span><div class="track"><div class="bar" style="width:<?= (float) $dimension['normalized_score'] ?>%"></div></div><strong><?= esc($dimension['normalized_score']) ?></strong></div><?php endforeach ?></div><?php else: ?><p class="muted">Profil ternormalisasi belum tersedia. Skor mentah tidak digambarkan sebagai profil lintas dimensi karena skala maksimum dapat berbeda.</p><?php endif ?>
<div class="table-wrap"><table><thead><tr><th>Dimensi</th><th>Skor Mentah</th><th>Normalisasi</th><th>Kategori</th><th>Interpretasi</th></tr></thead><tbody>
<?php foreach (($report['dimensions'] ?? []) as $dimension): ?><tr><td><?= esc(($dimension['code'] ?? '') . ' · ' . ($dimension['name'] ?? '')) ?></td><td><?= esc($scoresComplete ? ($dimension['raw_score'] ?? '—') : '—') ?></td><td><?= esc($scoresComplete ? ($dimension['normalized_score'] ?? '—') : '—') ?></td><td><?= esc($scoresComplete ? ($dimension['category'] ?? '—') : '—') ?></td><td><?= esc($scoresComplete ? ($dimension['interpretation'] ?? '—') : '—') ?></td></tr><?php endforeach ?>
</tbody></table></div>
<h2>Detail respons</h2>
<div class="table-wrap"><table><thead><tr><th>No.</th><th>Jenis</th><th>Pernyataan</th><th>Respons</th><th>Skor</th><th>Status</th></tr></thead><tbody>
<?php foreach (($report['items'] ?? []) as $item): $answer = $item['payload'] ?? []; ?>
<tr><td><?= (int) ($item['sequence_no'] ?? 0) ?></td><td><?= esc($item['item_type'] ?? '') ?></td><td><?= esc(trim(strip_tags((string) ($item['content_html'] ?? '')))) ?></td><td><?= esc(is_array($answer) ? json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—') ?></td><td><?= esc(!$scoresComplete || in_array((string) ($item['scoring_state'] ?? ''), ['PENDING', 'PENDING_MANUAL', 'NEEDS_REVIEW'], true) ? '—' : ($item['raw_score'] ?? '—')) ?></td><td><?= esc($item['scoring_state'] ?? '') ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<div class="note">Laporan ini menyajikan hasil instrumen Psikologi untuk kebutuhan pendidikan. Skor, norma, dan interpretasi bukan diagnosis klinis dan tidak menggantikan penilaian profesional.</div>
</body></html>
