<?php
// ============================================================
//  dashboard.php
// ============================================================
require_once 'config.php';
requireLogin();
$pageTitle  = 'Dasbor';
$activePage = 'dashboard';

$db = getDB();

// ── Stats
$stats = [];
$stats['total_menu'] = $db->query("SELECT COUNT(*) FROM menu WHERE aktif=1")->fetchColumn();
$stats['rekomen']    = $db->query("SELECT COUNT(*) FROM hasil_fuzzy WHERE status_menu='Direkomendasikan'")->fetchColumn();
$stats['pertimb']    = $db->query("SELECT COUNT(*) FROM hasil_fuzzy WHERE status_menu='Dipertimbangkan'")->fetchColumn();
$stats['ditolak']    = $db->query("SELECT COUNT(*) FROM hasil_fuzzy WHERE status_menu='Ditolak'")->fetchColumn();

// ── Rata-rata hedonik keseluruhan
$avgHed = $db->query("SELECT ROUND(AVG(skor_hedonik),2) FROM kuesioner_hedonik")->fetchColumn();

// ── Total responden
$totalResp = $db->query("SELECT COUNT(*) FROM responden")->fetchColumn();

// ── Hasil terbaru (limit 8)
$recent = $db->query("
  SELECT hf.*, m.nama_menu, hf.dihitung_pada,
         k.nama AS kategori
  FROM hasil_fuzzy hf
  JOIN menu m ON m.id = hf.menu_id
  JOIN kategori_menu k ON k.id = m.kategori_id
  ORDER BY hf.dihitung_pada DESC
  LIMIT 8
")->fetchAll();

// ── Distribusi status per periode (chart data)
$periodeStats = $db->query("
  SELECT periode,
    SUM(status_menu='Direkomendasikan') AS rekomen,
    SUM(status_menu='Dipertimbangkan')  AS pertimb,
    SUM(status_menu='Ditolak')          AS ditolak
  FROM hasil_fuzzy
  GROUP BY periode
  ORDER BY periode
")->fetchAll();

// ── Top menu (nilai tertinggi)
$topMenu = $db->query("
  SELECT m.nama_menu, hf.nilai_kelayakan, hf.status_menu, hf.periode,
         hf.input_hedonik, hf.input_gizi
  FROM hasil_fuzzy hf
  JOIN menu m ON m.id = hf.menu_id
  ORDER BY hf.nilai_kelayakan DESC
  LIMIT 5
")->fetchAll();

require_once 'layout.php';

function statusBadge(string $s): string {
    $map = [
        'Direkomendasikan' => 'green',
        'Dipertimbangkan'  => 'amber',
        'Ditolak'          => 'red',
    ];
    $cls = $map[$s] ?? 'gray';
    return "<span class='badge badge-{$cls}'>{$s}</span>";
}
?>

<!-- STAT CARDS -->
<div class="stat-grid">
  <div class="stat-card">
    <div class="label">Total Menu Aktif</div>
    <div class="value"><?= $stats['total_menu'] ?></div>
    <div class="sub"><?= $totalResp ?> responden terdaftar</div>
  </div>
  <div class="stat-card green">
    <div class="label"><span class="dot dot-green"></span> Direkomendasikan</div>
    <div class="value"><?= $stats['rekomen'] ?></div>
    <div class="sub">dari <?= $stats['rekomen'] + $stats['pertimb'] + $stats['ditolak'] ?> evaluasi</div>
  </div>
  <div class="stat-card amber">
    <div class="label"><span class="dot dot-amber"></span> Dipertimbangkan</div>
    <div class="value"><?= $stats['pertimb'] ?></div>
    <div class="sub">perlu perbaikan resep</div>
  </div>
  <div class="stat-card red">
    <div class="label"><span class="dot dot-red"></span> Ditolak</div>
    <div class="value"><?= $stats['ditolak'] ?></div>
    <div class="sub">risiko sisa makanan tinggi</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:18px">

  <!-- Tabel hasil terbaru -->
  <div class="card">
    <div class="card-header">
      <h3>Evaluasi Terbaru</h3>
      <a href="hasil.php" class="btn btn-outline btn-sm">Lihat semua →</a>
    </div>
    <div class="tbl-wrap">
      <table>
        <thead><tr>
          <th>Menu</th><th>Periode</th>
          <th>Hedonik</th><th>Gizi</th>
          <th>Kelayakan</th><th>Status</th>
        </tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td>
              <strong><?= htmlspecialchars($r['nama_menu']) ?></strong>
              <div style="font-size:11px;color:var(--muted)"><?= $r['kategori'] ?></div>
            </td>
            <td><?= date('d M Y', strtotime($r['periode'])) ?></td>
            <td><?= number_format($r['input_hedonik'],2) ?> <span style="color:var(--muted);font-size:11px">/9</span></td>
            <td><?= number_format($r['input_gizi'],1) ?><span style="color:var(--muted);font-size:11px">%</span></td>
            <td>
              <div style="display:flex;align-items:center;gap:6px">
                <div style="flex:1;height:6px;background:#F3F4F6;border-radius:99px;max-width:70px">
                  <div style="width:<?= min($r['nilai_kelayakan'],100) ?>%;height:100%;
                    background:<?= $r['nilai_kelayakan']>=60?'var(--green)':($r['nilai_kelayakan']>=40?'var(--amber)':'var(--red)') ?>;
                    border-radius:99px"></div>
                </div>
                <span style="font-size:12px;font-weight:600"><?= number_format($r['nilai_kelayakan'],1) ?>%</span>
              </div>
            </td>
            <td><?= statusBadge($r['status_menu']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Sidebar kanan -->
  <div style="display:flex;flex-direction:column;gap:16px">

    <!-- Top 5 menu -->
    <div class="card">
      <div class="card-header"><h3>Top 5 Menu Terbaik</h3></div>
      <div class="card-body" style="padding:12px 16px">
        <?php foreach ($topMenu as $i => $t): ?>
        <div style="display:flex;align-items:center;gap:10px;padding:7px 0;
          <?= $i < count($topMenu)-1 ? 'border-bottom:1px solid var(--border)' : '' ?>">
          <div style="width:22px;height:22px;border-radius:50%;background:var(--green-lt);
            display:flex;align-items:center;justify-content:center;font-size:11px;
            font-weight:700;color:var(--green);flex-shrink:0"><?= $i+1 ?></div>
          <div style="flex:1;min-width:0">
            <div style="font-size:12px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              <?= htmlspecialchars($t['nama_menu']) ?></div>
            <div style="font-size:11px;color:var(--muted)"><?= date('d M', strtotime($t['periode'])) ?></div>
          </div>
          <div style="font-size:13px;font-weight:700;color:var(--green);flex-shrink:0">
            <?= number_format($t['nilai_kelayakan'],0) ?>%
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Ringkasan hedonik -->
    <div class="card">
      <div class="card-header"><h3>Ringkasan Responden</h3></div>
      <div class="card-body">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div style="background:var(--bg);border-radius:8px;padding:12px;text-align:center">
            <div style="font-size:22px;font-weight:700;color:var(--blue)"><?= $totalResp ?></div>
            <div style="font-size:11px;color:var(--muted)">Total Responden</div>
          </div>
          <div style="background:var(--bg);border-radius:8px;padding:12px;text-align:center">
            <div style="font-size:22px;font-weight:700;color:var(--green)"><?= $avgHed ?></div>
            <div style="font-size:11px;color:var(--muted)">Rata-rata Skor</div>
          </div>
        </div>
        <div style="margin-top:14px">
          <?php
          $dist = [
            ['Enak (≥6.5)',   'green', $db->query("SELECT COUNT(DISTINCT menu_id,periode) FROM hasil_fuzzy WHERE input_hedonik>=6.5")->fetchColumn()],
            ['Sedang (4–6.5)','amber', $db->query("SELECT COUNT(DISTINCT menu_id,periode) FROM hasil_fuzzy WHERE input_hedonik>=4 AND input_hedonik<6.5")->fetchColumn()],
            ['Kurang (<4)',    'red',   $db->query("SELECT COUNT(DISTINCT menu_id,periode) FROM hasil_fuzzy WHERE input_hedonik<4")->fetchColumn()],
          ];
          $total = array_sum(array_column($dist, 2)) ?: 1;
          foreach ($dist as [$lbl, $col, $cnt]): ?>
          <div style="margin-bottom:8px">
            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px">
              <span><?= $lbl ?></span>
              <span style="font-weight:600"><?= $cnt ?></span>
            </div>
            <div style="height:5px;background:#F3F4F6;border-radius:99px">
              <div style="width:<?= round($cnt/$total*100) ?>%;height:100%;
                background:var(--<?= $col ?>);border-radius:99px"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- Tabel per periode -->
<div class="card mt-3">
  <div class="card-header"><h3>Distribusi Status per Periode</h3></div>
  <div class="tbl-wrap">
    <table>
      <thead><tr>
        <th>Periode</th>
        <th style="color:var(--green)">Direkomendasikan</th>
        <th style="color:var(--amber)">Dipertimbangkan</th>
        <th style="color:var(--red)">Ditolak</th>
        <th>Total Evaluasi</th>
      </tr></thead>
      <tbody>
      <?php foreach ($periodeStats as $ps):
        $tot = $ps['rekomen'] + $ps['pertimb'] + $ps['ditolak'];
      ?>
        <tr>
          <td><strong><?= date('d F Y', strtotime($ps['periode'])) ?></strong></td>
          <td><span class="badge badge-green"><?= $ps['rekomen'] ?> menu</span></td>
          <td><span class="badge badge-amber"><?= $ps['pertimb'] ?> menu</span></td>
          <td><span class="badge badge-red"><?= $ps['ditolak'] ?> menu</span></td>
          <td><?= $tot ?> evaluasi</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

</div></main></div>
</body></html>
