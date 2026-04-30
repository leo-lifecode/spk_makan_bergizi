<?php
// ============================================================
//  perhitungan.php — Form & Proses Hitung Fuzzy Mamdani
// ============================================================
require_once 'config.php';
require_once 'FuzzyMamdani.php';
requireLogin();
$db = getDB();

$hasil    = null;
$error    = '';
$menuList = $db->query("SELECT m.id, m.nama_menu, k.nama AS kategori FROM menu m JOIN kategori_menu k ON k.id=m.kategori_id WHERE m.aktif=1 ORDER BY m.nama_menu")->fetchAll();

// ── Pre-fill dari query string (dari halaman menu)
$preMenuId = (int)($_GET['menu_id'] ?? 0);

// ── Ambil data agregat dari DB jika menu & periode dipilih
$autoData = null;
if ($preMenuId && isset($_GET['periode'])) {
    $periode = $_GET['periode'];
    $row = $db->prepare("SELECT avg_skor_hedonik, skor_gizi, kalori_kkal, protein_gram FROM v_input_fuzzy WHERE menu_id=? AND periode=?");
    $row->execute([$preMenuId, $periode]);
    $autoData = $row->fetch();
}

// ── Proses POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $menuId  = (int)$_POST['menu_id'];
    $periode = $_POST['periode'];
    $hedonik = (float)$_POST['hedonik'];
    $kalori  = (float)$_POST['kalori'];
    $protein = (float)$_POST['protein'];
    $mode    = $_POST['mode'] ?? 'manual';   // 'manual' | 'auto'

    // Jika mode auto, ambil dari view
    if ($mode === 'auto') {
        $row = $db->prepare("SELECT avg_skor_hedonik, kalori_kkal, protein_gram FROM v_input_fuzzy WHERE menu_id=? AND periode=?");
        $row->execute([$menuId, $periode]);
        $autoRow = $row->fetch();
        if ($autoRow) {
            $hedonik = (float)$autoRow['avg_skor_hedonik'];
            $kalori  = (float)$autoRow['kalori_kkal'];
            $protein = (float)$autoRow['protein_gram'];
        } else {
            $error = 'Data kuesioner atau gizi untuk menu & periode tersebut belum tersedia.';
        }
    }

    if (!$error) {
        try {
            $fuzzy = new FuzzyMamdani();
            $hasil = $fuzzy->hitung($hedonik, $kalori, $protein);

            // Simpan ke DB
            $mu = $hasil['fuzzifikasi'];
            $al = $hasil['defuzzifikasi']['alpha_max'];
            $db->prepare("
                INSERT INTO hasil_fuzzy
                  (menu_id,periode,input_hedonik,input_gizi,
                   mu_rasa_kurang,mu_rasa_sedang,mu_rasa_enak,
                   mu_gizi_rendah,mu_gizi_sedang,mu_gizi_tinggi,
                   rules_json,nilai_kelayakan,status_menu,dihitung_oleh)
                VALUES (?,?,?,?, ?,?,?, ?,?,?, ?,?,?,?)
                ON DUPLICATE KEY UPDATE
                  input_hedonik=VALUES(input_hedonik), input_gizi=VALUES(input_gizi),
                  mu_rasa_kurang=VALUES(mu_rasa_kurang), mu_rasa_sedang=VALUES(mu_rasa_sedang),
                  mu_rasa_enak=VALUES(mu_rasa_enak), mu_gizi_rendah=VALUES(mu_gizi_rendah),
                  mu_gizi_sedang=VALUES(mu_gizi_sedang), mu_gizi_tinggi=VALUES(mu_gizi_tinggi),
                  rules_json=VALUES(rules_json), nilai_kelayakan=VALUES(nilai_kelayakan),
                  status_menu=VALUES(status_menu), dihitung_oleh=VALUES(dihitung_oleh),
                  dihitung_pada=CURRENT_TIMESTAMP
            ")->execute([
                $menuId, $periode, $hedonik, $hasil['gizi']['skor_komposit'],
                $mu['rasa']['kurang'], $mu['rasa']['sedang'], $mu['rasa']['enak'],
                $mu['gizi']['rendah'], $mu['gizi']['sedang'], $mu['gizi']['tinggi'],
                json_encode($hasil['inferensi']),
                $hasil['output']['nilai'],
                $hasil['output']['status'],
                currentUser()['id'],
            ]);

            // Nama menu untuk tampilan
            $nm = $db->prepare("SELECT nama_menu FROM menu WHERE id=?");
            $nm->execute([$menuId]);
            $hasil['_menu_nama']   = $nm->fetchColumn();
            $hasil['_menu_id']     = $menuId;
            $hasil['_periode']     = $periode;
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}

// ── Periode list dari data_gizi
$periodeList = $db->query("SELECT DISTINCT periode FROM data_gizi ORDER BY periode DESC")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle  = 'Hitung Fuzzy Mamdani';
$activePage = 'perhitungan';
require_once 'layout.php';

$statusColor = [
    'Direkomendasikan' => ['bg'=>'#E8F5EE','text'=>'#1B6B3A','border'=>'#A7D7B8'],
    'Dipertimbangkan'  => ['bg'=>'#FFFBEB','text'=>'#92400E','border'=>'#FDE68A'],
    'Ditolak'          => ['bg'=>'#FEF2F2','text'=>'#991B1B','border'=>'#FECACA'],
];
?>

<div class="page-head">
  <div>
    <h2>Hitung Kelayakan Menu</h2>
    <p>Jalankan algoritma Fuzzy Mamdani untuk satu menu</p>
  </div>
  <a href="hasil.php" class="btn btn-outline">Lihat Semua Hasil →</a>
</div>

<?php if ($error): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:<?= $hasil ? '1fr 1.6fr' : '1fr' ?>;gap:18px;align-items:start">

<!-- ── Form Input ── -->
<div class="card">
  <div class="card-header"><h3>Parameter Input</h3></div>
  <div class="card-body">
    <form method="POST" id="form-hitung">

      <div class="form-group">
        <label>Pilih Menu *</label>
        <select name="menu_id" id="sel-menu" class="form-control" required>
          <option value="">— Pilih menu —</option>
          <?php foreach ($menuList as $m): ?>
            <option value="<?= $m['id'] ?>"
              <?= (isset($_POST['menu_id']) && $_POST['menu_id']==$m['id'] || $preMenuId==$m['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($m['nama_menu']) ?> (<?= $m['kategori'] ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Periode *</label>
        <select name="periode" class="form-control" required>
          <option value="">— Pilih periode —</option>
          <?php foreach ($periodeList as $p): ?>
            <option value="<?= $p ?>"
              <?= (isset($_POST['periode']) && $_POST['periode']===$p) ? 'selected' : '' ?>>
              <?= date('d F Y', strtotime($p)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="background:var(--bg);border-radius:8px;padding:12px;margin-bottom:16px">
        <label style="font-size:12px;font-weight:600;color:var(--muted);margin-bottom:8px;display:block">MODE INPUT</label>
        <div style="display:flex;gap:8px">
          <label style="flex:1;display:flex;align-items:center;gap:8px;cursor:pointer;
            background:#fff;border:1px solid var(--border);border-radius:6px;padding:8px 12px;font-size:13px">
            <input type="radio" name="mode" value="auto" checked onchange="toggleMode('auto')">
            <span><strong>Otomatis</strong><br><small style="color:var(--muted)">Dari data kuesioner & gizi</small></span>
          </label>
          <label style="flex:1;display:flex;align-items:center;gap:8px;cursor:pointer;
            background:#fff;border:1px solid var(--border);border-radius:6px;padding:8px 12px;font-size:13px">
            <input type="radio" name="mode" value="manual" onchange="toggleMode('manual')">
            <span><strong>Manual</strong><br><small style="color:var(--muted)">Masukkan nilai sendiri</small></span>
          </label>
        </div>
      </div>

      <!-- Input manual -->
      <div id="inputs-manual" style="display:none">
        <hr style="border:none;border-top:1px solid var(--border);margin-bottom:14px">
        <div class="form-group">
          <label>Rata-rata Skor Hedonik
            <span style="font-weight:400;color:var(--muted)">(1 – 9)</span>
          </label>
          <input type="number" name="hedonik" id="inp-hedonik" class="form-control"
                 min="1" max="9" step="0.01" placeholder="cth. 7.50"
                 value="<?= htmlspecialchars($_POST['hedonik'] ?? '') ?>">
          <div style="font-size:11px;color:var(--muted);margin-top:4px">
            Dari rata-rata kuesioner uji hedonik responden
          </div>
        </div>
        <div class="form-row cols-2">
          <div class="form-group">
            <label>Kalori per Porsi <span style="font-weight:400;color:var(--muted)">(kkal)</span></label>
            <input type="number" name="kalori" id="inp-kalori" class="form-control"
                   min="0" step="0.5" placeholder="cth. 285"
                   value="<?= htmlspecialchars($_POST['kalori'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label>Protein per Porsi <span style="font-weight:400;color:var(--muted)">(gram)</span></label>
            <input type="number" name="protein" id="inp-protein" class="form-control"
                   min="0" step="0.1" placeholder="cth. 18.5"
                   value="<?= htmlspecialchars($_POST['protein'] ?? '') ?>">
          </div>
        </div>
        <div style="background:var(--blue-lt);border-radius:8px;padding:10px 12px;font-size:12px;color:var(--blue);margin-bottom:12px">
          AKG Makan Siang: <strong>600 kkal</strong> &amp; <strong>16 gram protein</strong>
          (anak usia 7–12 tahun)
        </div>
      </div>

      <!-- Hidden fields untuk mode auto -->
      <input type="hidden" name="hedonik" id="h-hedonik" value="">
      <input type="hidden" name="kalori"  id="h-kalori"  value="">
      <input type="hidden" name="protein" id="h-protein" value="">

      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:10px">
        ⚙ Jalankan Perhitungan Fuzzy
      </button>
    </form>
  </div>
</div>

<?php if ($hasil): ?>
<!-- ── Hasil Perhitungan ── -->
<div style="display:flex;flex-direction:column;gap:14px">

  <!-- Status utama -->
  <?php $sc = $statusColor[$hasil['output']['status']] ?? $statusColor['Ditolak']; ?>
  <div style="background:<?= $sc['bg'] ?>;border:1.5px solid <?= $sc['border'] ?>;border-radius:14px;padding:20px 22px">
    <div style="font-size:12px;font-weight:600;color:<?= $sc['text'] ?>;opacity:.7;margin-bottom:8px;text-transform:uppercase;letter-spacing:.06em">
      Hasil Evaluasi — <?= htmlspecialchars($hasil['_menu_nama']) ?>
    </div>
    <div style="font-size:32px;font-weight:700;color:<?= $sc['text'] ?>"><?= $hasil['output']['persentase'] ?></div>
    <div style="font-size:18px;font-weight:600;color:<?= $sc['text'] ?>;margin-top:4px">
      <?= $hasil['output']['status'] ?>
    </div>
    <div style="margin-top:12px;height:8px;background:rgba(0,0,0,.08);border-radius:99px">
      <div style="width:<?= min($hasil['output']['nilai'],100) ?>%;height:100%;background:<?= $sc['text'] ?>;border-radius:99px;transition:.5s"></div>
    </div>
    <div style="font-size:12px;color:<?= $sc['text'] ?>;opacity:.7;margin-top:6px">
      <?php
      $saran = [
        'Direkomendasikan' => 'Gizinya bagus dan anak-anak menyukainya. Pertahankan menu ini dalam jadwal minggu depan.',
        'Dipertimbangkan'  => 'Kandungan gizi cukup, namun perlu perbaikan cita rasa. Konsultasikan resep dengan koki.',
        'Ditolak'          => 'Menu ini berisiko menjadi sisa makanan. Ganti menu atau reformulasi resep secara signifikan.',
      ];
      echo $saran[$hasil['output']['status']] ?? '';
      ?>
    </div>
  </div>

  <!-- Step 1: Input & Gizi -->
  <div class="card">
    <div class="card-header"><h3>Step 1 — Input & Skor Gizi</h3></div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:12px">
        <div style="background:var(--bg);border-radius:8px;padding:10px;text-align:center">
          <div style="font-size:18px;font-weight:700"><?= $hasil['input']['skor_hedonik'] ?></div>
          <div style="font-size:11px;color:var(--muted)">Skor Hedonik (/9)</div>
        </div>
        <div style="background:var(--bg);border-radius:8px;padding:10px;text-align:center">
          <div style="font-size:18px;font-weight:700"><?= $hasil['input']['kalori_kkal'] ?></div>
          <div style="font-size:11px;color:var(--muted)">Kalori (kkal)</div>
        </div>
        <div style="background:var(--bg);border-radius:8px;padding:10px;text-align:center">
          <div style="font-size:18px;font-weight:700"><?= $hasil['input']['protein_gram'] ?></div>
          <div style="font-size:11px;color:var(--muted)">Protein (gram)</div>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
        <?php foreach ([['% AKG Kalori',$hasil['gizi']['persen_kalori']],['% AKG Protein',$hasil['gizi']['persen_protein']],['Skor Gizi Komposit',$hasil['gizi']['skor_komposit']]] as [$lbl,$val]): ?>
          <div style="border:1px solid var(--border);border-radius:8px;padding:8px 10px">
            <div style="font-size:11px;color:var(--muted)"><?= $lbl ?></div>
            <div style="font-size:15px;font-weight:700;color:var(--green)"><?= $val ?>%</div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Step 2: Fuzzifikasi -->
  <div class="card">
    <div class="card-header"><h3>Step 2 — Fuzzifikasi</h3></div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <?php
        $fuzzGroups = [
          ['Derajat Keanggotaan Rasa', $hasil['fuzzifikasi']['rasa'],
           ['Kurang','Sedang','Enak'], ['#DC2626','#D97706','#1B6B3A'], 'rasa'],
          ['Derajat Keanggotaan Gizi', $hasil['fuzzifikasi']['gizi'],
           ['Rendah','Sedang','Tinggi'], ['#DC2626','#D97706','#1B6B3A'], 'gizi'],
        ];
        foreach ($fuzzGroups as [$head, $vals, $labels, $colors, $fid]):
        ?>
        <div>
          <div style="font-size:12px;font-weight:600;color:var(--muted);margin-bottom:8px"><?= $head ?></div>
          <?php foreach ($vals as $key => $mu):
            $idx = array_search($key, array_keys($vals));
            $lbl = $labels[$idx]; $col = $colors[$idx];
          ?>
          <div style="margin-bottom:7px">
            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:2px">
              <span><?= $lbl ?></span>
              <span style="font-weight:600;color:<?= $col ?>"><?= number_format($mu,5) ?></span>
            </div>
            <div style="height:5px;background:#F3F4F6;border-radius:99px">
              <div style="width:<?= round($mu*100,2) ?>%;height:100%;background:<?= $col ?>;border-radius:99px;transition:.5s"></div>
            </div>
          </div>
          <?php endforeach; ?>
          <!-- Mini Chart -->
          <div onclick="openFuzzModal('<?= $fid ?>')"
               style="cursor:pointer;border:1.5px solid #E5E7EB;border-radius:10px;padding:8px;margin-top:10px;
                      background:#FAFAFA;transition:box-shadow .2s"
               onmouseover="this.style.boxShadow='0 4px 14px rgba(0,0,0,.13)'"
               onmouseout="this.style.boxShadow='none'">
            <div style="font-size:10px;color:var(--muted);margin-bottom:4px;display:flex;justify-content:space-between">
              <span>📈 Lihat Chart &amp; Rumus</span>
              <span style="background:#E5E7EB;padding:1px 6px;border-radius:99px;font-size:9px">klik</span>
            </div>
            <div style="position:relative;height:80px"><canvas id="mini-<?= $fid ?>"></canvas></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Step 3: Inferensi -->
  <div class="card">
    <div class="card-header"><h3>Step 3 — Inferensi (9 Aturan)</h3></div>
    <div class="card-body" style="padding:12px 16px">
      <?php
      $outMap = ['ditolak'=>['label'=>'Ditolak','cls'=>'badge-red'],
                 'dipertimbangkan'=>['label'=>'Dipertimb.','cls'=>'badge-amber'],
                 'direkomendasikan'=>['label'=>'Direkomen.','cls'=>'badge-green']];
      foreach ($hasil['inferensi'] as $r):
        $alpha  = $r['alpha'];
        $outCfg = $outMap[$r['output']] ?? ['label'=>$r['output'],'cls'=>'badge-gray'];
      ?>
        <div style="display:flex;align-items:center;gap:8px;padding:6px 0;border-bottom:1px solid var(--border);font-size:12px">
          <span style="color:var(--muted);min-width:26px">R<?= array_search($r, $hasil['inferensi'])+1 ?></span>
          <span style="flex:1;color:var(--text)"><?= str_replace(['AND','→'], ['<span style="color:var(--muted)">∧</span>','<span style="color:var(--muted)">→</span>'], htmlspecialchars($r['label'])) ?></span>
          <span class="badge <?= $outCfg['cls'] ?>"><?= $outCfg['label'] ?></span>
          <span style="font-weight:700;min-width:50px;text-align:right;
            color:<?= $alpha>0?'var(--text)':'var(--muted)' ?>">α = <?= number_format($alpha,4) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Step 4: Defuzzifikasi -->
  <div class="card">
    <div class="card-header">
      <h3>Step 4 — Defuzzifikasi (Centroid)</h3>
      <span style="font-size:14px;font-weight:700;color:var(--green)"><?= $hasil['output']['persentase'] ?></span>
    </div>
    <div class="card-body">
      <?php $al = $hasil['defuzzifikasi']['alpha_max'];
      $alDefs = [
        ['Ditolak (0–35)',         'red',   $al['ditolak']],
        ['Dipertimbangkan (25–75)','amber', $al['dipertimbangkan']],
        ['Direkomendasikan (60–100)','green',$al['direkomendasikan']],
      ];
      foreach ($alDefs as [$lbl,$col,$v]): ?>
        <div style="margin-bottom:10px">
          <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px">
            <span><?= $lbl ?></span>
            <span style="font-weight:600;color:var(--<?= $col ?>)"><?= number_format($v,5) ?></span>
          </div>
          <div style="height:7px;background:#F3F4F6;border-radius:99px">
            <div style="width:<?= round($v*100,1) ?>%;height:100%;background:var(--<?= $col ?>);border-radius:99px;transition:.6s"></div>
          </div>
        </div>
      <?php endforeach; ?>
      <!-- Mini Chart Defuzzifikasi -->
      <div onclick="openDefuzzModal()"
           style="cursor:pointer;border:1.5px solid #E5E7EB;border-radius:10px;padding:8px;margin:8px 0;
                  background:#FAFAFA;transition:box-shadow .2s"
           onmouseover="this.style.boxShadow='0 4px 14px rgba(0,0,0,.13)'"
           onmouseout="this.style.boxShadow='none'">
        <div style="font-size:10px;color:var(--muted);margin-bottom:4px;display:flex;justify-content:space-between">
          <span>📊 Defuzzifikasi Mamdani (dipotong) — klik untuk detail</span>
          <span style="background:#E5E7EB;padding:1px 6px;border-radius:99px;font-size:9px">klik</span>
        </div>
        <div style="position:relative;height:90px"><canvas id="mini-defuzz"></canvas></div>
      </div>
      <div style="border-top:1px solid var(--border);padding-top:12px;margin-top:6px;
        display:flex;justify-content:space-between;align-items:center">
        <span style="font-size:13px;color:var(--muted)">Crisp output (Centroid)</span>
        <span style="font-size:20px;font-weight:700;color:<?= $sc['text'] ?>"><?= $hasil['output']['nilai'] ?>%</span>
      </div>
    </div>
  </div>

</div>
<?php endif; ?>
</div>

<?php if ($hasil): ?>
<script>
const FZ_DATA = <?= json_encode([
  'hedonik'  => $hasil['input']['skor_hedonik'],
  'gizi'     => $hasil['gizi']['skor_komposit'],
  'muRasa'   => $hasil['fuzzifikasi']['rasa'],
  'muGizi'   => $hasil['fuzzifikasi']['gizi'],
  'alpha'    => $hasil['defuzzifikasi']['alpha_max'],
  'centroid' => $hasil['output']['nilai'],
]) ?>;
</script>
<?php endif; ?>

<?php include __DIR__.'/fuzz_modal.php'; ?>

<script>
function toggleMode(mode) {
  const manual = document.getElementById('inputs-manual');
  const hH = document.getElementById('h-hedonik');
  const hK = document.getElementById('h-kalori');
  const hP = document.getElementById('h-protein');
  const iH = document.getElementById('inp-hedonik');
  const iK = document.getElementById('inp-kalori');
  const iP = document.getElementById('inp-protein');
  if (mode === 'manual') {
    manual.style.display = 'block';
    hH.disabled = true; hK.disabled = true; hP.disabled = true;
    iH.required = true; iK.required = true; iP.required = true;
  } else {
    manual.style.display = 'none';
    hH.disabled = false; hK.disabled = false; hP.disabled = false;
    iH.required = false; iK.required = false; iP.required = false;
  }
}
toggleMode('auto');
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="fuzz_charts.js"></script>

</div></main></div>
</body></html>
