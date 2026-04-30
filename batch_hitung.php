<?php
// ============================================================
//  batch_hitung.php — Hitung Semua Menu 1 Periode Sekaligus
// ============================================================
require_once 'config.php';
require_once 'FuzzyMamdani.php';
requireLogin();
$db = getDB();

// ============================================================
//  HANDLE POST — Jalankan Batch
// ============================================================
$batchHasil = [];
$batchError = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'batch_hitung') {
        $periode     = trim($_POST['periode']);
        $institusiId = (int)($_POST['institusi_id'] ?? 0);

        if (!$periode) {
            setFlash('error', 'Pilih periode terlebih dahulu.');
            header('Location: batch_hitung.php'); exit;
        }

        // Ambil semua menu yang punya data gizi DAN kuesioner di periode ini
        $sql = "
            SELECT
                m.id AS menu_id,
                m.nama_menu,
                k.nama AS kategori,
                ROUND(AVG(kh.skor_hedonik), 4) AS avg_hedonik,
                COUNT(kh.id)                   AS jml_responden,
                dg.kalori_kkal,
                dg.protein_gram,
                dg.skor_gizi
            FROM menu m
            JOIN kategori_menu k  ON k.id  = m.kategori_id
            JOIN data_gizi     dg ON dg.menu_id = m.id  AND dg.periode = :periode
            JOIN kuesioner_hedonik kh ON kh.menu_id = m.id AND kh.periode = :periode2
            WHERE m.aktif = 1
        ";
        $params = [':periode' => $periode, ':periode2' => $periode];

        if ($institusiId) {
            $sql .= " AND m.institusi_id = :inst";
            $params[':inst'] = $institusiId;
        }
        $sql .= " GROUP BY m.id, dg.kalori_kkal, dg.protein_gram, dg.skor_gizi
                  ORDER BY k.nama, m.nama_menu";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $menuSiap = $stmt->fetchAll();

        if (empty($menuSiap)) {
            setFlash('error', 'Tidak ada menu yang memiliki data gizi DAN kuesioner lengkap untuk periode ini.');
            header('Location: batch_hitung.php?periode='.$periode); exit;
        }

        $fuzzy   = new FuzzyMamdani();
        $sukses  = 0;
        $gagal   = 0;

        foreach ($menuSiap as $menu) {
            try {
                $hasil = $fuzzy->hitung(
                    (float)$menu['avg_hedonik'],
                    (float)$menu['kalori_kkal'],
                    (float)$menu['protein_gram']
                );

                $mu = $hasil['fuzzifikasi'];
                $al = $hasil['defuzzifikasi']['alpha_max'];

                $db->prepare("
                    INSERT INTO hasil_fuzzy
                      (menu_id, periode, input_hedonik, input_gizi,
                       mu_rasa_kurang, mu_rasa_sedang, mu_rasa_enak,
                       mu_gizi_rendah, mu_gizi_sedang, mu_gizi_tinggi,
                       rules_json, nilai_kelayakan, status_menu, dihitung_oleh)
                    VALUES (?,?,?,?, ?,?,?, ?,?,?, ?,?,?,?)
                    ON DUPLICATE KEY UPDATE
                      input_hedonik    = VALUES(input_hedonik),
                      input_gizi       = VALUES(input_gizi),
                      mu_rasa_kurang   = VALUES(mu_rasa_kurang),
                      mu_rasa_sedang   = VALUES(mu_rasa_sedang),
                      mu_rasa_enak     = VALUES(mu_rasa_enak),
                      mu_gizi_rendah   = VALUES(mu_gizi_rendah),
                      mu_gizi_sedang   = VALUES(mu_gizi_sedang),
                      mu_gizi_tinggi   = VALUES(mu_gizi_tinggi),
                      rules_json       = VALUES(rules_json),
                      nilai_kelayakan  = VALUES(nilai_kelayakan),
                      status_menu      = VALUES(status_menu),
                      dihitung_oleh    = VALUES(dihitung_oleh),
                      dihitung_pada    = CURRENT_TIMESTAMP
                ")->execute([
                    $menu['menu_id'], $periode,
                    $hasil['input']['skor_hedonik'],
                    $hasil['gizi']['skor_komposit'],
                    $mu['rasa']['kurang'], $mu['rasa']['sedang'], $mu['rasa']['enak'],
                    $mu['gizi']['rendah'], $mu['gizi']['sedang'], $mu['gizi']['tinggi'],
                    json_encode($hasil['inferensi']),
                    $hasil['output']['nilai'],
                    $hasil['output']['status'],
                    currentUser()['id'],
                ]);

                $batchHasil[] = [
                    'menu_id'      => $menu['menu_id'],
                    'nama_menu'    => $menu['nama_menu'],
                    'kategori'     => $menu['kategori'],
                    'jml_resp'     => $menu['jml_responden'],
                    'hedonik'      => $hasil['input']['skor_hedonik'],
                    'kalori'       => $hasil['input']['kalori_kkal'],
                    'protein'      => $hasil['input']['protein_gram'],
                    'skor_gizi'    => $hasil['gizi']['skor_komposit'],
                    'nilai'        => $hasil['output']['nilai'],
                    'persentase'   => $hasil['output']['persentase'],
                    'status'       => $hasil['output']['status'],
                    'mu_rasa'      => $mu['rasa'],
                    'mu_gizi'      => $mu['gizi'],
                    'alpha'        => $al,
                ];
                $sukses++;

            } catch (\Exception $e) {
                $batchError[] = $menu['nama_menu'] . ': ' . $e->getMessage();
                $gagal++;
            }
        }

        // Log
        $db->prepare("
            INSERT INTO log_aktivitas (user_id, aksi, keterangan, ip_address)
            VALUES (?, 'hitung_fuzzy', ?, ?)
        ")->execute([
            currentUser()['id'],
            "Batch hitung {$sukses} menu periode {$periode} — {$gagal} gagal",
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);

        // Simpan hasil ke session untuk ditampilkan
        $_SESSION['batch_hasil']  = $batchHasil;
        $_SESSION['batch_error']  = $batchError;
        $_SESSION['batch_sukses'] = $sukses;
        $_SESSION['batch_gagal']  = $gagal;
        $_SESSION['batch_periode']= $periode;

        header('Location: batch_hitung.php?done=1&periode='.urlencode($periode));
        exit;
    }
}

// ── Ambil hasil dari session (setelah redirect)
$doneMode = isset($_GET['done']);
if ($doneMode && isset($_SESSION['batch_hasil'])) {
    $batchHasil   = $_SESSION['batch_hasil'];
    $batchError   = $_SESSION['batch_error'];
    $sukses       = $_SESSION['batch_sukses'];
    $gagal        = $_SESSION['batch_gagal'];
    $filterPeriode= $_SESSION['batch_periode'];
    unset($_SESSION['batch_hasil'], $_SESSION['batch_error'],
          $_SESSION['batch_sukses'], $_SESSION['batch_gagal'],
          $_SESSION['batch_periode']);
} else {
    $sukses = $gagal = 0;
    $filterPeriode = $_GET['periode'] ?? '';
}

// ============================================================
//  DATA PENDUKUNG
// ============================================================
$periodeList   = $db->query("SELECT DISTINCT periode FROM data_gizi ORDER BY periode DESC")->fetchAll(PDO::FETCH_COLUMN);
$institusiList = $db->query("SELECT id, nama FROM institusi ORDER BY nama")->fetchAll();
$filterInstitusi = (int)($_GET['institusi_id'] ?? $_POST['institusi_id'] ?? 0);

// Cek kesiapan data per menu per periode
$kesiapan = [];
if ($filterPeriode) {
    $kesiapan = $db->prepare("
        SELECT
            m.id, m.nama_menu, k.nama AS kategori,
            (SELECT COUNT(*) FROM data_gizi dg
             WHERE dg.menu_id = m.id AND dg.periode = :p1) AS ada_gizi,
            (SELECT COUNT(*) FROM kuesioner_hedonik kh
             WHERE kh.menu_id = m.id AND kh.periode = :p2) AS ada_kuesioner,
            (SELECT ROUND(AVG(skor_hedonik),2) FROM kuesioner_hedonik
             WHERE menu_id = m.id AND periode = :p3) AS avg_hedonik,
            (SELECT skor_gizi FROM data_gizi
             WHERE menu_id = m.id AND periode = :p4 LIMIT 1) AS skor_gizi,
            (SELECT nilai_kelayakan FROM hasil_fuzzy
             WHERE menu_id = m.id AND periode = :p5 LIMIT 1) AS sudah_dihitung,
            (SELECT status_menu FROM hasil_fuzzy
             WHERE menu_id = m.id AND periode = :p6 LIMIT 1) AS status_fuzzy
        FROM menu m
        JOIN kategori_menu k ON k.id = m.kategori_id
        WHERE m.aktif = 1
        ORDER BY k.nama, m.nama_menu
    ");
    $kesiapan->execute([
        ':p1' => $filterPeriode, ':p2' => $filterPeriode,
        ':p3' => $filterPeriode, ':p4' => $filterPeriode,
        ':p5' => $filterPeriode, ':p6' => $filterPeriode,
    ]);
    $kesiapan = $kesiapan->fetchAll();
}

$menuSiap  = count(array_filter($kesiapan, fn($m) => $m['ada_gizi'] && $m['ada_kuesioner']));
$menuKurang= count($kesiapan) - $menuSiap;

$pageTitle  = 'Batch Hitung Fuzzy';
$activePage = 'batch_hitung';
require_once 'layout.php';

$statusCfg = [
    'Direkomendasikan' => ['cls'=>'badge-green', 'dot'=>'dot-green', 'color'=>'var(--green)'],
    'Dipertimbangkan'  => ['cls'=>'badge-amber', 'dot'=>'dot-amber', 'color'=>'var(--amber)'],
    'Ditolak'          => ['cls'=>'badge-red',   'dot'=>'dot-red',   'color'=>'var(--red)'],
];
?>

<style>
.ready-row   { background: var(--green-lt) !important; }
.partial-row { background: var(--amber-lt) !important; }
.empty-row   { background: var(--red-xl)   !important; }
.step-chip {
    display: inline-flex; align-items: center; justify-content: center;
    width: 24px; height: 24px; border-radius: 50%;
    font-size: 12px; font-weight: 700; flex-shrink: 0;
}
.step-chip.ok  { background: var(--green-lt); color: var(--green); }
.step-chip.err { background: var(--red-lt);   color: var(--red); }
.step-chip.mid { background: var(--amber-lt); color: var(--amber); }
.progress-ring { width: 80px; height: 80px; }
.mu-pill {
    display: inline-block; padding: 1px 6px; border-radius: 4px;
    font-size: 10px; font-weight: 600; margin: 1px;
}
</style>

<!-- PAGE HEADER -->
<div class="page-head">
    <div>
        <h2>Batch Hitung Fuzzy Mamdani</h2>
        <p>Hitung semua menu dalam satu periode sekaligus dengan satu klik</p>
    </div>
    <a href="hasil.php" class="btn btn-outline">Lihat Semua Hasil →</a>
</div>

<!-- PANDUAN LANGKAH -->
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:22px">
    <?php foreach ([
        ['1', 'Pilih Periode',    'Tentukan periode makan yang ingin dievaluasi',   'ok'],
        ['2', 'Cek Kesiapan',     'Sistem memeriksa kelengkapan data gizi & kuesioner', 'ok'],
        ['3', 'Jalankan Batch',   'Tekan tombol — semua menu dihitung sekaligus',   'ok'],
        ['4', 'Lihat Hasil',      'Rekap & rekomendasi muncul otomatis',             'ok'],
    ] as [$no, $judul, $ket, $st]): ?>
    <div style="background:var(--white);border:1px solid var(--border);border-radius:10px;
                padding:14px;display:flex;gap:10px;align-items:flex-start">
        <div class="step-chip <?= $st ?>"><?= $no ?></div>
        <div>
            <div style="font-size:13px;font-weight:600"><?= $judul ?></div>
            <div style="font-size:11px;color:var(--muted);margin-top:3px"><?= $ket ?></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:360px 1fr;gap:18px;align-items:start">

<!-- ═══ PANEL KIRI: FORM ═══ -->
<div style="display:flex;flex-direction:column;gap:14px">

    <!-- Form pilih periode -->
    <div class="card">
        <div class="card-header"><h3>⚙ Parameter Batch</h3></div>
        <div class="card-body">
            <form method="GET" id="form-cek" style="margin-bottom:0">
                <div class="form-group">
                    <label>Pilih Periode <span style="color:var(--red)">*</span></label>
                    <select name="periode" class="form-control" id="sel-periode"
                            onchange="document.getElementById('form-cek').submit()" required>
                        <option value="">— Pilih periode —</option>
                        <?php foreach ($periodeList as $p): ?>
                            <option value="<?= $p ?>" <?= $filterPeriode===$p?'selected':'' ?>>
                                <?= date('d F Y', strtotime($p)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0">
                    <label>Institusi</label>
                    <select name="institusi_id" class="form-control"
                            onchange="document.getElementById('form-cek').submit()">
                        <option value="0">Semua Institusi</option>
                        <?php foreach ($institusiList as $ins): ?>
                            <option value="<?= $ins['id'] ?>"
                                <?= $filterInstitusi==$ins['id']?'selected':'' ?>>
                                <?= htmlspecialchars($ins['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <?php if ($filterPeriode && !empty($kesiapan)): ?>
    <!-- Ringkasan kesiapan -->
    <div class="card">
        <div class="card-header"><h3>📋 Kesiapan Data</h3></div>
        <div class="card-body" style="padding:14px 16px">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px">
                <div style="background:var(--green-lt);border-radius:8px;padding:10px;text-align:center">
                    <div style="font-size:22px;font-weight:700;color:var(--green)"><?= $menuSiap ?></div>
                    <div style="font-size:11px;color:var(--green)">Siap Dihitung</div>
                </div>
                <div style="background:var(--amber-lt);border-radius:8px;padding:10px;text-align:center">
                    <div style="font-size:22px;font-weight:700;color:var(--amber)"><?= $menuKurang ?></div>
                    <div style="font-size:11px;color:var(--amber)">Data Kurang</div>
                </div>
            </div>

            <!-- Legenda -->
            <div style="font-size:11px;color:var(--muted);margin-bottom:8px">Keterangan status:</div>
            <?php foreach ([
                ['green','✓ Lengkap','Data gizi + kuesioner tersedia'],
                ['amber','⚠ Sebagian','Salah satu data belum ada'],
                ['red',  '✕ Kosong', 'Kedua data belum ada'],
            ] as [$c,$lbl,$ket]): ?>
            <div style="display:flex;align-items:center;gap:8px;font-size:12px;
                        padding:5px 0;border-bottom:1px solid var(--border)">
                <span class="dot dot-<?= $c ?>"></span>
                <strong style="color:var(--<?= $c ?>);min-width:70px"><?= $lbl ?></strong>
                <span style="color:var(--muted)"><?= $ket ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Tombol batch -->
    <?php if ($menuSiap > 0): ?>
    <div class="card" style="border:2px solid var(--green)">
        <div class="card-body" style="text-align:center;padding:20px">
            <div style="font-size:14px;font-weight:600;margin-bottom:6px">
                Siap menghitung <?= $menuSiap ?> menu
            </div>
            <div style="font-size:12px;color:var(--muted);margin-bottom:16px">
                Periode: <strong><?= date('d F Y', strtotime($filterPeriode)) ?></strong>
                <?php if ($menuKurang > 0): ?>
                <br><span style="color:var(--amber)">⚠ <?= $menuKurang ?> menu dilewati (data kurang)</span>
                <?php endif; ?>
            </div>
            <form method="POST" onsubmit="return konfirmasiBatch(<?= $menuSiap ?>)">
                <input type="hidden" name="action"       value="batch_hitung">
                <input type="hidden" name="periode"      value="<?= htmlspecialchars($filterPeriode) ?>">
                <input type="hidden" name="institusi_id" value="<?= $filterInstitusi ?>">
                <button type="submit" id="btn-batch"
                        class="btn btn-primary"
                        style="width:100%;padding:12px;font-size:15px;justify-content:center">
                    ⚡ Jalankan Batch Hitung
                </button>
            </form>
            <div style="font-size:11px;color:var(--muted);margin-top:10px">
                Data yang sudah ada akan ditimpa dengan perhitungan terbaru
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="alert alert-warning">
        Tidak ada menu yang memiliki data gizi dan kuesioner lengkap untuk periode ini.
        Lengkapi data di halaman <a href="gizi.php" style="color:var(--amber)">Data Gizi</a> dan
        <a href="kuesioner.php" style="color:var(--amber)">Kuesioner</a> terlebih dahulu.
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div><!-- /panel kiri -->

<!-- ═══ PANEL KANAN: TABEL KESIAPAN / HASIL ═══ -->
<div>

    <?php if ($doneMode && !empty($batchHasil)): ?>
    <!-- ── HASIL BATCH ── -->
    <?php
    $totalRekomen = count(array_filter($batchHasil, fn($h) => $h['status'] === 'Direkomendasikan'));
    $totalPertimb = count(array_filter($batchHasil, fn($h) => $h['status'] === 'Dipertimbangkan'));
    $totalDitolak = count(array_filter($batchHasil, fn($h) => $h['status'] === 'Ditolak'));
    $avgNilai = count($batchHasil) > 0
        ? round(array_sum(array_column($batchHasil,'nilai')) / count($batchHasil), 2) : 0;
    ?>

    <!-- Banner sukses -->
    <div style="background:var(--green-lt);border:1.5px solid #A7D7B8;border-radius:12px;
                padding:16px 20px;margin-bottom:16px;display:flex;align-items:center;gap:14px">
        <div style="width:48px;height:48px;border-radius:50%;background:var(--green);
                    display:flex;align-items:center;justify-content:center;font-size:22px;
                    flex-shrink:0;color:#fff">✓</div>
        <div>
            <div style="font-size:15px;font-weight:700;color:var(--green)">
                Batch berhasil! <?= $sukses ?> menu selesai dihitung
            </div>
            <div style="font-size:12px;color:var(--muted);margin-top:3px">
                Periode <?= date('d F Y', strtotime($_GET['periode'] ?? $filterPeriode)) ?> ·
                <?= $gagal > 0 ? "$gagal menu gagal" : 'Semua berhasil' ?>
            </div>
        </div>
        <div style="margin-left:auto;display:flex;gap:8px">
            <a href="hasil.php?periode=<?= urlencode($_GET['periode'] ?? '') ?>"
               class="btn btn-outline btn-sm">Lihat di Hasil →</a>
            <a href="laporan.php?periode=<?= urlencode($_GET['periode'] ?? '') ?>&cetak=1"
               target="_blank" class="btn btn-primary btn-sm">🖨 Cetak Laporan</a>
        </div>
    </div>

    <!-- Error jika ada -->
    <?php if (!empty($batchError)): ?>
    <div class="alert alert-danger" style="margin-bottom:14px">
        <strong><?= count($batchError) ?> menu gagal:</strong>
        <ul style="margin:6px 0 0 16px">
            <?php foreach ($batchError as $err): ?>
                <li style="font-size:12px"><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <!-- Stat hasil -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:16px">
        <div class="stat-card blue">
            <div class="label">Total Dihitung</div>
            <div class="value"><?= $sukses ?></div>
        </div>
        <div class="stat-card green">
            <div class="label">Direkomendasikan</div>
            <div class="value"><?= $totalRekomen ?></div>
        </div>
        <div class="stat-card amber">
            <div class="label">Dipertimbangkan</div>
            <div class="value"><?= $totalPertimb ?></div>
        </div>
        <div class="stat-card red">
            <div class="label">Ditolak</div>
            <div class="value"><?= $totalDitolak ?></div>
        </div>
    </div>

    <!-- Tabel hasil batch -->
    <div class="card">
        <div class="card-header">
            <h3>Hasil Perhitungan Batch</h3>
            <span style="font-size:12px;color:var(--muted)">Rata-rata kelayakan: <strong><?= $avgNilai ?>%</strong></span>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead><tr>
                    <th>#</th>
                    <th>Menu</th>
                    <th>Resp.</th>
                    <th>Hedonik</th>
                    <th>Skor Gizi</th>
                    <th>μ Rasa</th>
                    <th>μ Gizi</th>
                    <th>Nilai</th>
                    <th>Status</th>
                </tr></thead>
                <tbody>
                <?php foreach ($batchHasil as $i => $h):
                    $cfg = $statusCfg[$h['status']] ?? $statusCfg['Ditolak'];
                    $domRasa = $h['mu_rasa']['enak'] >= $h['mu_rasa']['sedang'] ? 'Enak' :
                               ($h['mu_rasa']['sedang'] >= $h['mu_rasa']['kurang'] ? 'Sedang' : 'Kurang');
                    $domGizi = $h['mu_gizi']['tinggi'] >= $h['mu_gizi']['sedang'] ? 'Tinggi' :
                               ($h['mu_gizi']['sedang'] >= $h['mu_gizi']['rendah'] ? 'Sedang' : 'Rendah');
                    $muColors = ['Kurang'=>'var(--red)','Sedang'=>'var(--amber)','Enak'=>'var(--green)',
                                 'Rendah'=>'var(--red)','Tinggi'=>'var(--green)'];
                ?>
                    <tr>
                        <td style="color:var(--muted)"><?= $i+1 ?></td>
                        <td>
                            <strong><?= htmlspecialchars($h['nama_menu']) ?></strong>
                            <div style="font-size:11px;color:var(--muted)"><?= $h['kategori'] ?></div>
                        </td>
                        <td style="text-align:center;font-size:12px"><?= $h['jml_resp'] ?></td>
                        <td style="text-align:center;font-weight:600"><?= number_format($h['hedonik'],2) ?></td>
                        <td style="text-align:center;font-weight:600"><?= number_format($h['skor_gizi'],1) ?></td>
                        <td>
                            <span class="mu-pill" style="background:var(--bg);border:1px solid var(--border);
                                color:<?= $muColors[$domRasa] ?? 'var(--muted)' ?>">
                                <?= $domRasa ?>
                            </span>
                        </td>
                        <td>
                            <span class="mu-pill" style="background:var(--bg);border:1px solid var(--border);
                                color:<?= $muColors[$domGizi] ?? 'var(--muted)' ?>">
                                <?= $domGizi ?>
                            </span>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:5px">
                                <div style="width:46px;height:5px;background:#F3F4F6;border-radius:99px">
                                    <div style="width:<?= min($h['nilai'],100) ?>%;height:100%;
                                        background:<?= $cfg['color'] ?>;border-radius:99px"></div>
                                </div>
                                <strong style="color:<?= $cfg['color'] ?>;font-size:12px">
                                    <?= $h['persentase'] ?>
                                </strong>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?= $cfg['cls'] ?>"><?= $h['status'] ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($filterPeriode && !empty($kesiapan)): ?>
    <!-- ── TABEL KESIAPAN (sebelum batch) ── -->
    <div class="card">
        <div class="card-header">
            <h3>Status Kesiapan Data — <?= date('d F Y', strtotime($filterPeriode)) ?></h3>
            <span style="font-size:12px;color:var(--muted)"><?= count($kesiapan) ?> menu aktif</span>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead><tr>
                    <th>#</th>
                    <th>Menu</th>
                    <th>Kategori</th>
                    <th style="text-align:center">Data Gizi</th>
                    <th style="text-align:center">Kuesioner</th>
                    <th>Hedonik</th>
                    <th>Skor Gizi</th>
                    <th>Sudah Dihitung</th>
                    <th>Status</th>
                </tr></thead>
                <tbody>
                <?php foreach ($kesiapan as $i => $m):
                    $adaGizi = (bool)$m['ada_gizi'];
                    $adaKues = (bool)$m['ada_kuesioner'];
                    $siap    = $adaGizi && $adaKues;
                    $rowCls  = $siap ? 'ready-row' : ($adaGizi || $adaKues ? 'partial-row' : 'empty-row');
                ?>
                    <tr class="<?= $rowCls ?>">
                        <td style="color:var(--muted)"><?= $i+1 ?></td>
                        <td><strong><?= htmlspecialchars($m['nama_menu']) ?></strong></td>
                        <td><span class="badge badge-blue" style="font-size:10px"><?= $m['kategori'] ?></span></td>
                        <td style="text-align:center">
                            <?php if ($adaGizi): ?>
                                <span style="color:var(--green);font-size:16px;font-weight:700">✓</span>
                            <?php else: ?>
                                <a href="gizi.php" style="color:var(--red);font-size:12px">✕ Tambah</a>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center">
                            <?php if ($adaKues): ?>
                                <span style="color:var(--green);font-size:16px;font-weight:700">✓</span>
                                <div style="font-size:10px;color:var(--muted)"><?= $m['ada_kuesioner'] ?> resp.</div>
                            <?php else: ?>
                                <a href="kuesioner.php" style="color:var(--red);font-size:12px">✕ Input</a>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;font-size:13px;font-weight:600">
                            <?= $m['avg_hedonik'] ? number_format($m['avg_hedonik'],2) : '<span style="color:var(--muted)">—</span>' ?>
                        </td>
                        <td style="text-align:center;font-size:13px;font-weight:600">
                            <?= $m['skor_gizi'] ? number_format($m['skor_gizi'],1) : '<span style="color:var(--muted)">—</span>' ?>
                        </td>
                        <td style="text-align:center">
                            <?php if ($m['sudah_dihitung']): ?>
                                <span style="font-size:12px;font-weight:700;color:var(--blue)">
                                    <?= number_format($m['sudah_dihitung'],1) ?>%
                                </span>
                            <?php else: ?>
                                <span style="color:var(--muted);font-size:11px">Belum</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($m['status_fuzzy']): ?>
                                <?php $cfg = $statusCfg[$m['status_fuzzy']] ?? []; ?>
                                <span class="badge <?= $cfg['cls'] ?? 'badge-gray' ?>">
                                    <?= $m['status_fuzzy'] ?>
                                </span>
                            <?php elseif ($siap): ?>
                                <span class="badge badge-gray">Siap hitung</span>
                            <?php else: ?>
                                <span class="badge badge-gray" style="color:var(--red)">Data kurang</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php else: ?>
    <!-- Placeholder belum pilih periode -->
    <div class="card">
        <div class="card-body text-center" style="padding:60px 20px">
            <div style="font-size:52px;margin-bottom:14px">⚡</div>
            <h3 style="margin-bottom:8px">Pilih Periode di Panel Kiri</h3>
            <p style="color:var(--muted);font-size:13px">
                Sistem akan memeriksa kelengkapan data gizi dan kuesioner
                untuk setiap menu secara otomatis.
            </p>
        </div>
    </div>
    <?php endif; ?>

</div><!-- /panel kanan -->
</div><!-- /grid -->

<script>
function konfirmasiBatch(n) {
    const btn = document.getElementById('btn-batch');
    const ok  = confirm(
        `Jalankan batch hitung untuk ${n} menu?\n\n` +
        `Data hasil yang sudah ada sebelumnya akan ditimpa ` +
        `dengan hasil perhitungan terbaru.\n\nLanjutkan?`
    );
    if (ok) {
        btn.disabled     = true;
        btn.textContent  = '⏳ Sedang menghitung...';
        btn.style.opacity = '.7';
    }
    return ok;
}
</script>

</div></main></div>
</body></html>
