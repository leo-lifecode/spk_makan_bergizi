<?php
// ============================================================
//  hasil.php — Tabel Hasil Fuzzy & Rekomendasi
// ============================================================
require_once 'config.php';
requireLogin();
$db = getDB();

// ── Filter
$filterPeriode = $_GET['periode'] ?? '';
$filterStatus  = $_GET['status']  ?? '';

$sql = "
  SELECT hf.*, m.nama_menu, k.nama AS kategori, i.nama AS institusi,
         u.nama AS dihitung_oleh_nama
  FROM hasil_fuzzy hf
  JOIN menu m ON m.id = hf.menu_id
  JOIN kategori_menu k ON k.id = m.kategori_id
  JOIN institusi i ON i.id = m.institusi_id
  LEFT JOIN users u ON u.id = hf.dihitung_oleh
  WHERE 1=1
";
$params = [];
if ($filterPeriode) { $sql .= " AND hf.periode = ?"; $params[] = $filterPeriode; }
if ($filterStatus)  { $sql .= " AND hf.status_menu = ?"; $params[] = $filterStatus; }
$sql .= " ORDER BY hf.periode DESC, hf.nilai_kelayakan DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ── Periode list
$periodeList = $db->query("SELECT DISTINCT periode FROM hasil_fuzzy ORDER BY periode DESC")->fetchAll(PDO::FETCH_COLUMN);

// ── Ringkasan
$summary = $db->query("
  SELECT status_menu, COUNT(*) AS jml, ROUND(AVG(nilai_kelayakan),2) AS avg_nilai
  FROM hasil_fuzzy GROUP BY status_menu
")->fetchAll();
$summaryMap = array_column($summary, null, 'status_menu');

$pageTitle  = 'Hasil & Rekomendasi';
$activePage = 'hasil';
require_once 'layout.php';

$statusCls = ['Direkomendasikan'=>'badge-green','Dipertimbangkan'=>'badge-amber','Ditolak'=>'badge-red'];
$statusDot = ['Direkomendasikan'=>'dot-green','Dipertimbangkan'=>'dot-amber','Ditolak'=>'dot-red'];
?>

<div class="page-head">
  <div>
    <h2>Hasil & Rekomendasi</h2>
    <p>Rekap seluruh evaluasi kelayakan menu berdasarkan Fuzzy Mamdani</p>
  </div>
  <a href="perhitungan.php" class="btn btn-primary">+ Hitung Baru</a>
</div>

<!-- Summary cards -->
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:22px">
  <?php foreach ([
    ['Direkomendasikan','green','Sajikan kembali minggu depan'],
    ['Dipertimbangkan', 'amber','Perbaiki resep atau porsi'],
    ['Ditolak',         'red',  'Ganti atau reformulasi menu'],
  ] as [$status,$col,$hint]): $s = $summaryMap[$status] ?? null; ?>
  <div class="card" style="border-left:4px solid var(--<?= $col ?>)">
    <div class="card-body" style="padding:16px">
      <div style="font-size:11px;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px">
        <?= $status ?>
      </div>
      <div style="display:flex;align-items:flex-end;gap:12px">
        <span style="font-size:36px;font-weight:700;color:var(--<?= $col ?>);line-height:1">
          <?= $s['jml'] ?? 0 ?>
        </span>
        <span style="font-size:13px;color:var(--muted);margin-bottom:4px">evaluasi</span>
      </div>
      <div style="font-size:12px;color:var(--muted);margin-top:4px">
        Rata-rata: <strong><?= $s ? $s['avg_nilai'].'%' : '—' ?></strong>
      </div>
      <div style="margin-top:8px;font-size:11px;background:var(--bg);border-radius:6px;padding:5px 8px;color:var(--muted)">
        💡 <?= $hint ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filter -->
<div style="display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap">
  <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap">
    <select name="periode" class="form-control" style="width:180px;padding:7px 12px">
      <option value="">Semua Periode</option>
      <?php foreach ($periodeList as $p): ?>
        <option value="<?= $p ?>" <?= $filterPeriode===$p?'selected':'' ?>>
          <?= date('d F Y', strtotime($p)) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select name="status" class="form-control" style="width:180px;padding:7px 12px">
      <option value="">Semua Status</option>
      <option value="Direkomendasikan" <?= $filterStatus==='Direkomendasikan'?'selected':'' ?>>Direkomendasikan</option>
      <option value="Dipertimbangkan"  <?= $filterStatus==='Dipertimbangkan' ?'selected':'' ?>>Dipertimbangkan</option>
      <option value="Ditolak"          <?= $filterStatus==='Ditolak'         ?'selected':'' ?>>Ditolak</option>
    </select>
    <button class="btn btn-outline" type="submit">Filter</button>
    <?php if ($filterPeriode || $filterStatus): ?>
      <a href="hasil.php" class="btn btn-outline" style="color:var(--red)">Reset</a>
    <?php endif; ?>
  </form>
  <div style="margin-left:auto;display:flex;gap:8px">
    <button onclick="window.print()" class="btn btn-outline">🖨 Cetak</button>
  </div>
</div>

<!-- Tabel utama -->
<div class="card">
  <div class="card-header">
    <h3>Rekap Evaluasi <?= count($rows) ?> Menu</h3>
    <span style="font-size:12px;color:var(--muted)"><?= $filterPeriode ? date('d F Y', strtotime($filterPeriode)) : 'Semua periode' ?></span>
  </div>
  <div class="tbl-wrap">
    <table>
      <thead><tr>
        <th>#</th>
        <th>Menu</th>
        <th>Kategori</th>
        <th>Periode</th>
        <th>Hedonik (/9)</th>
        <th>% Gizi</th>
        <th>μ Rasa</th>
        <th>μ Gizi</th>
        <th>Nilai Kelayakan</th>
        <th>Status</th>
        <th>Rekomendasi Tindakan</th>
      </tr></thead>
      <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="11" class="text-center text-muted" style="padding:40px">
          Belum ada data hasil perhitungan.
          <a href="perhitungan.php" style="color:var(--green)">Jalankan perhitungan pertama →</a>
        </td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $i => $r):
        $dominant_rasa = array_keys([$r['mu_rasa_kurang']=>0,$r['mu_rasa_sedang']=>0,$r['mu_rasa_enak']=>0],
          max($r['mu_rasa_kurang'],$r['mu_rasa_sedang'],$r['mu_rasa_enak']))[0];
        $labelRasa = ['mu_rasa_kurang'=>'Kurang','mu_rasa_sedang'=>'Sedang','mu_rasa_enak'=>'Enak'];
        $dominant_gizi = array_keys([$r['mu_gizi_rendah']=>0,$r['mu_gizi_sedang']=>0,$r['mu_gizi_tinggi']=>0],
          max($r['mu_gizi_rendah'],$r['mu_gizi_sedang'],$r['mu_gizi_tinggi']))[0];
        $labelGizi = ['mu_gizi_rendah'=>'Rendah','mu_gizi_sedang'=>'Sedang','mu_gizi_tinggi'=>'Tinggi'];
        $tindakan = [
          'Direkomendasikan'=>'Pertahankan dalam jadwal',
          'Dipertimbangkan' =>'Perbaiki cita rasa / porsi',
          'Ditolak'         =>'Ganti dengan menu alternatif',
        ];
      ?>
        <tr>
          <td style="color:var(--muted)"><?= $i+1 ?></td>
          <td>
            <strong><?= htmlspecialchars($r['nama_menu']) ?></strong>
            <div style="font-size:11px;color:var(--muted)"><?= htmlspecialchars($r['institusi']) ?></div>
          </td>
          <td><?= htmlspecialchars($r['kategori']) ?></td>
          <td style="font-size:12px"><?= date('d M Y', strtotime($r['periode'])) ?></td>
          <td>
            <span style="font-weight:700"><?= number_format($r['input_hedonik'],2) ?></span>
            <div style="font-size:10px;color:var(--muted)"><?= $labelRasa[$dominant_rasa] ?? '' ?></div>
          </td>
          <td>
            <span style="font-weight:700"><?= number_format($r['input_gizi'],1) ?>%</span>
            <div style="font-size:10px;color:var(--muted)"><?= $labelGizi[$dominant_gizi] ?? '' ?></div>
          </td>
          <td>
            <div style="font-size:11px">
              <?php foreach (['mu_rasa_kurang'=>'K','mu_rasa_sedang'=>'S','mu_rasa_enak'=>'E'] as $col=>$lbl): ?>
                <span title="<?= $lbl ?>" style="display:inline-block;padding:1px 5px;margin:1px;border-radius:4px;
                  background:<?= $r[$col]>0?($lbl==='K'?'var(--red-lt)':($lbl==='S'?'var(--amber-lt)':'var(--green-lt)')):'#f5f5f5' ?>;
                  color:<?= $r[$col]>0?($lbl==='K'?'var(--red)':($lbl==='S'?'var(--amber)':'var(--green)')):'var(--muted)' ?>">
                  <?= $lbl ?>:<?= number_format($r[$col],3) ?>
                </span>
              <?php endforeach; ?>
            </div>
          </td>
          <td>
            <div style="font-size:11px">
              <?php foreach (['mu_gizi_rendah'=>'R','mu_gizi_sedang'=>'S','mu_gizi_tinggi'=>'T'] as $col=>$lbl): ?>
                <span title="<?= $lbl ?>" style="display:inline-block;padding:1px 5px;margin:1px;border-radius:4px;
                  background:<?= $r[$col]>0?($lbl==='R'?'var(--red-lt)':($lbl==='S'?'var(--amber-lt)':'var(--green-lt)')):'#f5f5f5' ?>;
                  color:<?= $r[$col]>0?($lbl==='R'?'var(--red)':($lbl==='S'?'var(--amber)':'var(--green)')):'var(--muted)' ?>">
                  <?= $lbl ?>:<?= number_format($r[$col],3) ?>
                </span>
              <?php endforeach; ?>
            </div>
          </td>
          <td>
            <div style="display:flex;align-items:center;gap:6px">
              <div style="width:55px;height:7px;background:#F3F4F6;border-radius:99px">
                <div style="width:<?= min($r['nilai_kelayakan'],100) ?>%;height:100%;
                  background:<?= $r['nilai_kelayakan']>=60?'var(--green)':($r['nilai_kelayakan']>=40?'var(--amber)':'var(--red)') ?>;
                  border-radius:99px"></div>
              </div>
              <strong style="font-size:13px"><?= number_format($r['nilai_kelayakan'],1) ?>%</strong>
            </div>
          </td>
          <td>
            <span class="badge <?= $statusCls[$r['status_menu']] ?? 'badge-gray' ?>">
              <?= $r['status_menu'] ?>
            </span>
          </td>
          <td style="font-size:12px;color:var(--muted)">
            <?= $tindakan[$r['status_menu']] ?? '—' ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Legenda -->
<div style="margin-top:16px;display:flex;gap:20px;flex-wrap:wrap;font-size:12px;color:var(--muted)">
  <span>μ Rasa: <strong>K</strong>=Kurang, <strong>S</strong>=Sedang, <strong>E</strong>=Enak</span>
  <span>μ Gizi: <strong>R</strong>=Rendah, <strong>S</strong>=Sedang, <strong>T</strong>=Tinggi</span>
  <span>Threshold: <span style="color:var(--green)">≥60% Rekomen.</span> | <span style="color:var(--amber)">40–59% Pertimb.</span> | <span style="color:var(--red)">&lt;40% Ditolak</span></span>
</div>

<style>
@media print {
  .sidebar, .topbar, .page-head a, .btn, form { display:none !important; }
  .main { margin:0 !important; }
  .card { box-shadow:none !important; }
}
</style>

</div></main></div>
</body></html>
