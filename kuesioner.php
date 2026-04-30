<?php
// ============================================================
//  kuesioner.php — Input Kuesioner Hedonik
// ============================================================
require_once 'config.php';
requireLogin();
$db = getDB();

// ── Proses POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $menuId      = (int)$_POST['menu_id'];
    $respondenId = (int)$_POST['responden_id'];
    $periode     = $_POST['periode'];
    $rasa        = (int)$_POST['rasa'];
    $aroma       = (int)$_POST['aroma'];
    $tekstur     = (int)$_POST['tekstur'];
    $warna       = (int)$_POST['warna'];
    $penampilan  = (int)$_POST['penampilan'];

    $valid = true;
    foreach ([$rasa, $aroma, $tekstur, $warna, $penampilan] as $s) {
        if ($s < 1 || $s > 9) { $valid = false; break; }
    }

    if ($valid) {
        try {
            $db->prepare("
                INSERT INTO kuesioner_hedonik
                  (menu_id, responden_id, periode, rasa, aroma, tekstur, warna, penampilan)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE
                  rasa=VALUES(rasa), aroma=VALUES(aroma), tekstur=VALUES(tekstur),
                  warna=VALUES(warna), penampilan=VALUES(penampilan)
            ")->execute([$menuId, $respondenId, $periode, $rasa, $aroma, $tekstur, $warna, $penampilan]);
            $avg = round(($rasa+$aroma+$tekstur+$warna+$penampilan)/5, 2);
            setFlash('success', "Kuesioner berhasil disimpan. Skor hedonik rata-rata: {$avg}/9");
            header('Location: kuesioner.php?menu_id='.$menuId.'&periode='.$periode);
            exit;
        } catch (\Exception $e) {
            setFlash('error', 'Gagal menyimpan: '.$e->getMessage());
        }
    } else {
        setFlash('error', 'Semua skor harus antara 1–9.');
    }
    header('Location: kuesioner.php');
    exit;
}

// ── Data pendukung
$menuList      = $db->query("SELECT m.id, m.nama_menu, k.nama AS kategori FROM menu m JOIN kategori_menu k ON k.id=m.kategori_id WHERE m.aktif=1 ORDER BY m.nama_menu")->fetchAll();
$respondenList = $db->query("SELECT id, kode_anonim, kelas, jenis_kelamin FROM responden ORDER BY kode_anonim")->fetchAll();
$periodeList   = $db->query("SELECT DISTINCT periode FROM data_gizi ORDER BY periode DESC")->fetchAll(PDO::FETCH_COLUMN);

// ── Data kuesioner yang sudah ada (per menu & periode)
$filterMenu    = (int)($_GET['menu_id'] ?? 0);
$filterPeriode = $_GET['periode'] ?? '';

$existingData = [];
if ($filterMenu && $filterPeriode) {
    $stmt = $db->prepare("
        SELECT kh.*, r.kode_anonim, r.kelas
        FROM kuesioner_hedonik kh
        JOIN responden r ON r.id = kh.responden_id
        WHERE kh.menu_id = ? AND kh.periode = ?
        ORDER BY r.kode_anonim
    ");
    $stmt->execute([$filterMenu, $filterPeriode]);
    $existingData = $stmt->fetchAll();
}

// ── Statistik agregat
$avgStats = null;
if ($filterMenu && $filterPeriode) {
    $avgStats = $db->prepare("
        SELECT
          COUNT(*) AS total,
          ROUND(AVG(rasa),2) AS avg_rasa,
          ROUND(AVG(aroma),2) AS avg_aroma,
          ROUND(AVG(tekstur),2) AS avg_tekstur,
          ROUND(AVG(warna),2) AS avg_warna,
          ROUND(AVG(penampilan),2) AS avg_penampilan,
          ROUND(AVG(skor_hedonik),4) AS avg_total
        FROM kuesioner_hedonik
        WHERE menu_id=? AND periode=?
    ");
    $avgStats->execute([$filterMenu, $filterPeriode]);
    $avgStats = $avgStats->fetch();
}

$pageTitle  = 'Kuesioner Hedonik';
$activePage = 'kuesioner';
require_once 'layout.php';

$hedLabel = ['1'=>'Sangat Tidak Suka','2'=>'Tidak Suka','3'=>'Agak Tidak Suka',
             '4'=>'Netral','5'=>'Agak Suka','6'=>'Suka','7'=>'Suka','8'=>'Sangat Suka','9'=>'Sangat Suka Sekali'];
?>

<div class="page-head">
  <div>
    <h2>Kuesioner Hedonik</h2>
    <p>Input & rekapitulasi penilaian rasa dari responden</p>
  </div>
</div>

<div style="display:grid;grid-template-columns:380px 1fr;gap:18px;align-items:start">

<!-- Form input -->
<div class="card">
  <div class="card-header"><h3>Input Penilaian</h3></div>
  <div class="card-body">
    <form method="POST">

      <div class="form-group">
        <label>Menu</label>
        <select name="menu_id" class="form-control" required>
          <option value="">Pilih menu</option>
          <?php foreach ($menuList as $m): ?>
            <option value="<?= $m['id'] ?>" <?= (isset($_POST['menu_id'])&&$_POST['menu_id']==$m['id'])||$filterMenu==$m['id']?'selected':'' ?>>
              <?= htmlspecialchars($m['nama_menu']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Responden</label>
        <select name="responden_id" class="form-control" required>
          <option value="">Pilih responden</option>
          <?php foreach ($respondenList as $r): ?>
            <option value="<?= $r['id'] ?>"><?= $r['kode_anonim'] ?> (Kelas <?= $r['kelas'] ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Periode</label>
        <select name="periode" class="form-control" required>
          <option value="">Pilih periode</option>
          <?php foreach ($periodeList as $p): ?>
            <option value="<?= $p ?>" <?= (isset($_POST['periode'])&&$_POST['periode']===$p)||$filterPeriode===$p?'selected':'' ?>>
              <?= date('d F Y', strtotime($p)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin-bottom:14px">
      <p style="font-size:12px;color:var(--muted);margin-bottom:14px">
        Skala Hedonik 1–9 (SNI 01-2346-2006)
        <br>1=Sangat Tidak Suka … 9=Sangat Suka Sekali
      </p>

      <?php foreach (['rasa'=>'Rasa','aroma'=>'Aroma','tekstur'=>'Tekstur','warna'=>'Warna','penampilan'=>'Penampilan'] as $key=>$lbl): ?>
      <div class="form-group">
        <label><?= $lbl ?></label>
        <div style="display:flex;align-items:center;gap:8px">
          <input type="range" name="<?= $key ?>" id="r-<?= $key ?>"
                 min="1" max="9" step="1" value="5"
                 oninput="document.getElementById('v-<?= $key ?>').textContent=this.value"
                 style="flex:1">
          <span id="v-<?= $key ?>" style="min-width:20px;font-weight:700;font-size:15px;color:var(--green)">5</span>
        </div>
        <div style="font-size:11px;color:var(--muted);margin-top:3px" id="lbl-<?= $key ?>">
          Agak Suka
        </div>
      </div>
      <?php endforeach; ?>

      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">
        Simpan Penilaian
      </button>
    </form>
  </div>
</div>

<!-- Rekapitulasi -->
<div style="display:flex;flex-direction:column;gap:14px">

  <!-- Filter lihat rekapitulasi -->
  <div class="card">
    <div class="card-header"><h3>Filter Rekapitulasi</h3></div>
    <div class="card-body" style="padding:14px 16px">
      <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap">
        <select name="menu_id" class="form-control" style="flex:1;padding:7px 12px">
          <option value="">Pilih menu</option>
          <?php foreach ($menuList as $m): ?>
            <option value="<?= $m['id'] ?>" <?= $filterMenu==$m['id']?'selected':'' ?>>
              <?= htmlspecialchars($m['nama_menu']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="periode" class="form-control" style="flex:1;padding:7px 12px">
          <option value="">Pilih periode</option>
          <?php foreach ($periodeList as $p): ?>
            <option value="<?= $p ?>" <?= $filterPeriode===$p?'selected':'' ?>>
              <?= date('d F Y', strtotime($p)) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit">Tampilkan</button>
      </form>
    </div>
  </div>

  <?php if ($avgStats && $avgStats['total'] > 0): ?>
  <!-- Statistik agregat -->
  <div class="card">
    <div class="card-header">
      <h3>Statistik Agregat</h3>
      <span class="badge badge-blue"><?= $avgStats['total'] ?> Responden</span>
    </div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px">
        <div style="background:var(--green-lt);border-radius:10px;padding:12px;text-align:center;grid-column:span 3">
          <div style="font-size:11px;color:var(--green);font-weight:600;margin-bottom:4px">RATA-RATA SKOR HEDONIK (INPUT FUZZY)</div>
          <div style="font-size:34px;font-weight:700;color:var(--green)"><?= $avgStats['avg_total'] ?></div>
          <div style="font-size:12px;color:var(--green);opacity:.7">dari skala 9</div>
        </div>
        <?php foreach (['avg_rasa'=>'Rasa','avg_aroma'=>'Aroma','avg_tekstur'=>'Tekstur',
                        'avg_warna'=>'Warna','avg_penampilan'=>'Penampilan'] as $col=>$lbl): ?>
          <div style="background:var(--bg);border-radius:8px;padding:10px;text-align:center">
            <div style="font-size:18px;font-weight:700"><?= $avgStats[$col] ?></div>
            <div style="font-size:11px;color:var(--muted)"><?= $lbl ?></div>
            <div style="height:4px;background:#E5E7EB;border-radius:99px;margin-top:6px">
              <div style="width:<?= ($avgStats[$col]/9)*100 ?>%;height:100%;background:var(--green);border-radius:99px"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Tabel detail -->
  <div class="card">
    <div class="card-header"><h3>Detail Per Responden</h3></div>
    <div class="tbl-wrap">
      <table>
        <thead><tr>
          <th>Responden</th><th>Kelas</th>
          <th>Rasa</th><th>Aroma</th><th>Tekstur</th><th>Warna</th><th>Penampilan</th>
          <th>Rata-rata</th>
        </tr></thead>
        <tbody>
        <?php foreach ($existingData as $e):
          $avg = round(($e['rasa']+$e['aroma']+$e['tekstur']+$e['warna']+$e['penampilan'])/5,2);
          $col = $avg >= 6.5 ? 'var(--green)' : ($avg >= 4 ? 'var(--amber)' : 'var(--red)');
        ?>
          <tr>
            <td><?= $e['kode_anonim'] ?></td>
            <td><?= $e['kelas'] ?></td>
            <?php foreach (['rasa','aroma','tekstur','warna','penampilan'] as $asp):
              $v = (int)$e[$asp];
              $c = $v>=7?'var(--green)':($v>=5?'var(--amber)':'var(--red)');
            ?>
              <td><span style="font-weight:600;color:<?= $c ?>"><?= $v ?></span></td>
            <?php endforeach; ?>
            <td><strong style="color:<?= $col ?>"><?= $avg ?></strong></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php elseif ($filterMenu && $filterPeriode): ?>
    <div class="card">
      <div class="card-body text-center text-muted" style="padding:40px">
        Belum ada data kuesioner untuk menu & periode yang dipilih.
      </div>
    </div>
  <?php endif; ?>
</div>
</div>

<script>
const labels = <?= json_encode($hedLabel) ?>;
['rasa','aroma','tekstur','warna','penampilan'].forEach(k => {
  const input = document.getElementById('r-'+k);
  const lblEl = document.getElementById('lbl-'+k);
  input.addEventListener('input', () => {
    lblEl.textContent = labels[input.value] || '';
    document.getElementById('v-'+k).textContent = input.value;
  });
});
</script>

</div></main></div>
</body></html>
