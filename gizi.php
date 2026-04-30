<?php
// ============================================================
//  gizi.php — Input & Kelola Data Gizi per Menu per Periode
// ============================================================
require_once 'config.php';
requireLogin();
$db = getDB();

// ────────────────────────────────────────────────────────────
//  PROSES POST
// ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Simpan / Update data gizi
    if ($action === 'simpan') {
        $menuId  = (int)$_POST['menu_id'];
        $periode = trim($_POST['periode']);
        $kalori  = (float)$_POST['kalori_kkal'];
        $protein = (float)$_POST['protein_gram'];
        $lemak   = $_POST['lemak_gram']       !== '' ? (float)$_POST['lemak_gram']       : null;
        $karbo   = $_POST['karbohidrat_gram'] !== '' ? (float)$_POST['karbohidrat_gram'] : null;
        $sumber  = trim($_POST['sumber_data'] ?? 'TKPI 2017');
        $catatan = trim($_POST['catatan']     ?? '');

        if (!$menuId || !$periode || $kalori <= 0 || $protein <= 0) {
            setFlash('error', 'Menu, periode, kalori, dan protein wajib diisi dengan nilai valid.');
        } else {
            $db->prepare("
                INSERT INTO data_gizi
                  (menu_id, periode, kalori_kkal, protein_gram,
                   lemak_gram, karbohidrat_gram, sumber_data, catatan)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE
                  kalori_kkal      = VALUES(kalori_kkal),
                  protein_gram     = VALUES(protein_gram),
                  lemak_gram       = VALUES(lemak_gram),
                  karbohidrat_gram = VALUES(karbohidrat_gram),
                  sumber_data      = VALUES(sumber_data),
                  catatan          = VALUES(catatan)
            ")->execute([$menuId, $periode, $kalori, $protein,
                          $lemak, $karbo, $sumber, $catatan]);

            $nm = $db->prepare("SELECT nama_menu FROM menu WHERE id=?");
            $nm->execute([$menuId]);
            $nm = $nm->fetchColumn();
            setFlash('success', "Data gizi «{$nm}» periode ".date('d F Y', strtotime($periode))." berhasil disimpan.");
            header('Location: gizi.php?periode='.urlencode($periode));
            exit;
        }
    }

    // ── Hapus data gizi
    if ($action === 'hapus') {
        $db->prepare("DELETE FROM data_gizi WHERE id=?")->execute([(int)$_POST['gizi_id']]);
        setFlash('success', 'Data gizi berhasil dihapus.');
        header('Location: gizi.php?periode='.urlencode($_POST['periode'] ?? ''));
        exit;
    }
}

// ────────────────────────────────────────────────────────────
//  DATA PENDUKUNG
// ────────────────────────────────────────────────────────────
$menuList = $db->query("
    SELECT m.id, m.nama_menu, k.nama AS kategori, i.nama AS institusi
    FROM menu m
    JOIN kategori_menu k ON k.id = m.kategori_id
    JOIN institusi     i ON i.id = m.institusi_id
    WHERE m.aktif = 1
    ORDER BY k.nama, m.nama_menu
")->fetchAll();

$periodeList = $db->query(
    "SELECT DISTINCT periode FROM data_gizi ORDER BY periode DESC"
)->fetchAll(PDO::FETCH_COLUMN);

$kategoriList = $db->query("SELECT * FROM kategori_menu ORDER BY nama")->fetchAll();

// ── Filter
$filterPeriode  = $_GET['periode']    ?? ($periodeList[0] ?? '');
$filterKategori = (int)($_GET['kategori_id'] ?? 0);

// ── Ambil data gizi
$sqlT = "
    SELECT dg.*, m.nama_menu, m.id AS menu_id,
           k.nama AS kategori, k.id AS kategori_id
    FROM data_gizi dg
    JOIN menu          m ON m.id  = dg.menu_id
    JOIN kategori_menu k ON k.id  = m.kategori_id
    WHERE 1=1
";
$paramsT = [];
if ($filterPeriode)  { $sqlT .= " AND dg.periode=?"; $paramsT[] = $filterPeriode; }
if ($filterKategori) { $sqlT .= " AND k.id=?";       $paramsT[] = $filterKategori; }
$sqlT .= " ORDER BY k.nama, m.nama_menu";
$stmtT = $db->prepare($sqlT);
$stmtT->execute($paramsT);
$dataGizi = $stmtT->fetchAll();

// ── Menu yang belum ada data gizi periode ini
$menuBelumAda = [];
if ($filterPeriode) {
    $sudahAda     = array_column($dataGizi, 'menu_id');
    $menuBelumAda = array_filter($menuList, fn($m) => !in_array($m['id'], $sudahAda));
}

// ── Statistik
$stats = null;
if ($filterPeriode) {
    $st = $db->prepare("
        SELECT COUNT(*)                           AS total_menu,
               ROUND(AVG(kalori_kkal),1)          AS avg_kalori,
               ROUND(AVG(protein_gram),2)         AS avg_protein,
               ROUND(AVG(persen_akg_kalori),1)    AS avg_akg_kal,
               ROUND(AVG(persen_akg_protein),1)   AS avg_akg_pro,
               ROUND(AVG(skor_gizi),2)            AS avg_skor,
               MAX(skor_gizi)                     AS max_skor,
               MIN(skor_gizi)                     AS min_skor
        FROM data_gizi WHERE periode=?
    ");
    $st->execute([$filterPeriode]);
    $stats = $st->fetch();
}

$AKG_KALORI  = 600;
$AKG_PROTEIN = 16;

$pageTitle  = 'Data Gizi';
$activePage = 'gizi';
require_once 'layout.php';

function giziBadge(float $skor): string {
    if ($skor >= 70) return "<span class='badge badge-green'>Tinggi</span>";
    if ($skor >= 40) return "<span class='badge badge-amber'>Sedang</span>";
    return "<span class='badge badge-red'>Rendah</span>";
}
function akgBar(float $p, string $col): string {
    $p = min($p, 100);
    return "<div style='display:flex;align-items:center;gap:5px'>
        <div style='width:50px;height:6px;background:#F3F4F6;border-radius:99px;flex-shrink:0'>
          <div style='width:{$p}%;height:100%;background:var(--{$col});border-radius:99px'></div>
        </div>
        <span style='font-size:12px;font-weight:600'>{$p}%</span></div>";
}
?>

<div class="page-head">
    <div>
        <h2>Data Gizi Menu</h2>
        <p>Input dan kelola kandungan kalori &amp; protein — sebagai input objektif fuzzy</p>
    </div>
    <button class="btn btn-primary" onclick="openForm()">+ Input Data Gizi</button>
</div>

<!-- AKG banner -->
<div style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:10px;
            padding:12px 18px;margin-bottom:20px;display:flex;gap:24px;align-items:center;flex-wrap:wrap">
    <span style="font-size:12px;font-weight:600;color:#1E40AF">📋 Standar AKG Makan Siang — Anak 7–12 Tahun</span>
    <span style="font-size:13px;color:#1E40AF">⚡ Kalori: <strong><?= $AKG_KALORI ?> kkal</strong></span>
    <span style="font-size:13px;color:#1E40AF">💪 Protein: <strong><?= $AKG_PROTEIN ?> gram</strong></span>
    <span style="font-size:11px;color:#3B82F6">(±30% AKG harian — Permenkes No.28/2019)</span>
</div>

<div style="display:grid;grid-template-columns:1fr 360px;gap:20px;align-items:start">

<!-- ══ KIRI: Tabel ══ -->
<div style="display:flex;flex-direction:column;gap:16px">

    <!-- Filter -->
    <div class="card">
        <div class="card-body" style="padding:14px 16px">
            <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                <div style="flex:1;min-width:170px">
                    <label style="font-size:11px;font-weight:600;color:var(--muted);display:block;margin-bottom:4px">PERIODE</label>
                    <select name="periode" class="form-control" style="padding:7px 12px">
                        <option value="">Semua periode</option>
                        <?php foreach ($periodeList as $p): ?>
                            <option value="<?= $p ?>" <?= $filterPeriode===$p?'selected':'' ?>>
                                <?= date('d F Y', strtotime($p)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex:1;min-width:150px">
                    <label style="font-size:11px;font-weight:600;color:var(--muted);display:block;margin-bottom:4px">KATEGORI</label>
                    <select name="kategori_id" class="form-control" style="padding:7px 12px">
                        <option value="">Semua kategori</option>
                        <?php foreach ($kategoriList as $k): ?>
                            <option value="<?= $k['id'] ?>" <?= $filterKategori==$k['id']?'selected':'' ?>>
                                <?= htmlspecialchars($k['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-outline" type="submit" style="align-self:flex-end">Filter</button>
                <?php if ($filterPeriode || $filterKategori): ?>
                    <a href="gizi.php" class="btn btn-outline" style="color:var(--red);align-self:flex-end">Reset</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Stat cards -->
    <?php if ($stats && $stats['total_menu'] > 0): ?>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px">
        <?php foreach ([
            ['Menu Tercatat', $stats['total_menu'],  'buah',  'blue'],
            ['Rata-rata Kal', $stats['avg_kalori'],  'kkal',  'amber'],
            ['Rata-rata Pro', $stats['avg_protein'], 'gram',  'green'],
            ['Skor Gizi Avg', $stats['avg_skor'],    '%',     'green'],
        ] as [$lbl,$val,$sat,$col]): ?>
        <div class="stat-card <?= $col ?>">
            <div class="label"><?= $lbl ?></div>
            <div class="value"><?= $val ?></div>
            <div class="sub"><?= $sat ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Warning: menu belum ada data gizi -->
    <?php if ($filterPeriode && !empty($menuBelumAda)): ?>
    <div style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:12px 16px">
        <div style="font-size:12px;font-weight:600;color:#92400E;margin-bottom:8px">
            ⚠ <?= count($menuBelumAda) ?> menu belum punya data gizi periode ini:
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px">
            <?php foreach ($menuBelumAda as $mb): ?>
                <button onclick="prefillMenu(<?= $mb['id'] ?>, '<?= addslashes($mb['nama_menu']) ?>')"
                    style="background:#FEF3C7;border:1px solid #FDE68A;border-radius:6px;
                           padding:4px 10px;font-size:12px;cursor:pointer;
                           color:#92400E;font-family:inherit">
                    + <?= htmlspecialchars($mb['nama_menu']) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Tabel utama -->
    <div class="card">
        <div class="card-header">
            <h3>
                Data Gizi
                <?= $filterPeriode ? '&mdash; '.date('d F Y', strtotime($filterPeriode)) : '' ?>
            </h3>
            <span style="font-size:12px;color:var(--muted)"><?= count($dataGizi) ?> record</span>
        </div>
        <div class="tbl-wrap">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Menu</th>
                        <th>Periode</th>
                        <th>Kalori</th>
                        <th>% AKG Kal</th>
                        <th>Protein</th>
                        <th>% AKG Pro</th>
                        <th>Lemak</th>
                        <th>Karbo</th>
                        <th>Skor Gizi</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($dataGizi)): ?>
                    <tr>
                        <td colspan="12" class="text-center text-muted" style="padding:40px">
                            Belum ada data gizi.
                            <button onclick="openForm()"
                                style="background:none;border:none;color:var(--green);
                                       cursor:pointer;font-family:inherit;font-size:13px;
                                       text-decoration:underline">
                                Input sekarang →
                            </button>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($dataGizi as $i => $g):
                    $akgKal = round($g['persen_akg_kalori'],  1);
                    $akgPro = round($g['persen_akg_protein'], 1);
                    $skor   = round($g['skor_gizi'], 2);
                    $cKal   = $akgKal >= 70 ? 'green' : ($akgKal >= 40 ? 'amber' : 'red');
                    $cPro   = $akgPro >= 70 ? 'green' : ($akgPro >= 40 ? 'amber' : 'red');
                ?>
                    <tr>
                        <td style="color:var(--muted)"><?= $i+1 ?></td>
                        <td>
                            <strong><?= htmlspecialchars($g['nama_menu']) ?></strong>
                            <div style="font-size:11px;color:var(--muted)"><?= $g['kategori'] ?></div>
                        </td>
                        <td style="font-size:12px;white-space:nowrap">
                            <?= date('d M Y', strtotime($g['periode'])) ?>
                        </td>
                        <td><strong><?= number_format($g['kalori_kkal'],1) ?></strong>
                            <span style="font-size:10px;color:var(--muted)"> kkal</span>
                        </td>
                        <td><?= akgBar($akgKal, $cKal) ?></td>
                        <td><strong><?= number_format($g['protein_gram'],2) ?></strong>
                            <span style="font-size:10px;color:var(--muted)"> g</span>
                        </td>
                        <td><?= akgBar($akgPro, $cPro) ?></td>
                        <td style="color:var(--muted);font-size:12px">
                            <?= $g['lemak_gram'] !== null ? number_format($g['lemak_gram'],1).'g' : '—' ?>
                        </td>
                        <td style="color:var(--muted);font-size:12px">
                            <?= $g['karbohidrat_gram'] !== null ? number_format($g['karbohidrat_gram'],1).'g' : '—' ?>
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:5px">
                                <div style="width:48px;height:6px;background:#F3F4F6;border-radius:99px">
                                    <div style="width:<?= min($skor,100) ?>%;height:100%;
                                        background:<?= $skor>=70?'var(--green)':($skor>=40?'var(--amber)':'var(--red)') ?>;
                                        border-radius:99px"></div>
                                </div>
                                <strong style="font-size:12px"><?= $skor ?>%</strong>
                            </div>
                        </td>
                        <td><?= giziBadge($skor) ?></td>
                        <td>
                            <div style="display:flex;gap:5px">
                                <button onclick="editRow(<?= htmlspecialchars(json_encode($g)) ?>)"
                                        class="btn btn-outline btn-sm">Edit</button>
                                <form method="POST"
                                      onsubmit="return confirm('Hapus data gizi ini?')">
                                    <input type="hidden" name="action"   value="hapus">
                                    <input type="hidden" name="gizi_id" value="<?= $g['id'] ?>">
                                    <input type="hidden" name="periode"  value="<?= $g['periode'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">✕</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Referensi fungsi keanggotaan -->
    <div class="card">
        <div class="card-header">
            <h3>Referensi Fungsi Keanggotaan Gizi (Input Fuzzy)</h3>
        </div>
        <div class="card-body">
            <p style="font-size:13px;color:var(--muted);margin-bottom:14px">
                Skor gizi komposit = rata-rata % AKG kalori dan protein, dipetakan ke himpunan linguistik:
            </p>
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px">
                <?php foreach ([
                    ['Rendah', 'red',   'Skor 0–55%',  'Trapesium kiri',  'Turun dari titik 30 ke 55'],
                    ['Sedang', 'amber', 'Skor 30–80%', 'Segitiga',        'Puncak di titik 55'],
                    ['Tinggi', 'green', 'Skor 60–100%','Trapesium kanan', 'Naik dari titik 60 ke 80'],
                ] as [$lbl,$col,$range,$shape,$desc]): ?>
                <div style="border:1px solid var(--border);border-radius:10px;padding:14px">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
                        <div style="width:10px;height:10px;border-radius:50%;background:var(--<?= $col ?>)"></div>
                        <strong style="color:var(--<?= $col ?>)"><?= $lbl ?></strong>
                    </div>
                    <div style="font-size:12px;color:var(--muted)">
                        <div>📐 <?= $shape ?></div>
                        <div>📏 <?= $range ?></div>
                        <div style="margin-top:4px;font-size:11px"><?= $desc ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

</div>
<!-- ══ END KIRI ══ -->

<!-- ══ KANAN: Form ══ -->
<div id="form-panel" style="position:sticky;top:76px">
    <div class="card" id="form-card">
        <div class="card-header" style="background:var(--green-lt)">
            <h3 style="color:var(--green)" id="form-title">Input Data Gizi</h3>
            <span id="form-badge"
                  style="font-size:11px;background:var(--green);color:#fff;
                         padding:2px 8px;border-radius:99px">Baru</span>
        </div>
        <div class="card-body">
            <form method="POST" id="form-gizi">
                <input type="hidden" name="action"  value="simpan">
                <input type="hidden" name="gizi_id" id="f-gizi-id" value="">

                <div class="form-group">
                    <label>Menu <span style="color:var(--red)">*</span></label>
                    <select name="menu_id" id="f-menu-id" class="form-control" required>
                        <option value="">— Pilih menu —</option>
                        <?php
                        $lastKat = '';
                        foreach ($menuList as $m):
                            if ($m['kategori'] !== $lastKat):
                                if ($lastKat) echo '</optgroup>';
                                echo '<optgroup label="'.htmlspecialchars($m['kategori']).'">';
                                $lastKat = $m['kategori'];
                            endif;
                        ?>
                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nama_menu']) ?></option>
                        <?php endforeach;
                        if ($lastKat) echo '</optgroup>'; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Periode <span style="color:var(--red)">*</span></label>
                    <input type="date" name="periode" id="f-periode" class="form-control"
                           value="<?= htmlspecialchars($filterPeriode ?: date('Y-m-d')) ?>" required>
                </div>

                <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">

                <!-- Input utama fuzzy -->
                <div style="background:var(--green-lt);border-radius:8px;padding:12px;margin-bottom:14px">
                    <div style="font-size:11px;font-weight:600;color:var(--green);
                                margin-bottom:10px;text-transform:uppercase;letter-spacing:.05em">
                        Input Utama Fuzzy
                    </div>
                    <div class="form-group" style="margin-bottom:10px">
                        <label>Kalori per Porsi (kkal) <span style="color:var(--red)">*</span></label>
                        <input type="number" name="kalori_kkal" id="f-kalori" class="form-control"
                               min="0" step="0.1" placeholder="cth. 285.0"
                               required oninput="hitungPreview()">
                        <div style="font-size:11px;color:var(--muted);margin-top:3px">
                            AKG <?= $AKG_KALORI ?> kkal →
                            <span id="prev-akg-kal" style="font-weight:600;color:var(--green)">0%</span>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom:0">
                        <label>Protein per Porsi (gram) <span style="color:var(--red)">*</span></label>
                        <input type="number" name="protein_gram" id="f-protein" class="form-control"
                               min="0" step="0.1" placeholder="cth. 18.5"
                               required oninput="hitungPreview()">
                        <div style="font-size:11px;color:var(--muted);margin-top:3px">
                            AKG <?= $AKG_PROTEIN ?> gram →
                            <span id="prev-akg-pro" style="font-weight:600;color:var(--green)">0%</span>
                        </div>
                    </div>
                </div>

                <!-- Preview real-time -->
                <div style="background:var(--bg);border:1px solid var(--border);
                            border-radius:10px;padding:12px;margin-bottom:14px">
                    <div style="font-size:11px;font-weight:600;color:var(--muted);margin-bottom:8px;
                                text-transform:uppercase;letter-spacing:.04em">
                        Preview Skor Gizi Komposit
                    </div>
                    <div style="display:flex;align-items:center;gap:10px">
                        <div style="flex:1;height:8px;background:#E5E7EB;border-radius:99px">
                            <div id="prev-bar" style="height:100%;width:0%;
                                 background:var(--green);border-radius:99px;transition:.3s"></div>
                        </div>
                        <span id="prev-skor"
                              style="font-size:18px;font-weight:700;color:var(--green);
                                     min-width:48px;text-align:right">0%</span>
                    </div>
                    <div id="prev-label"
                         style="font-size:12px;color:var(--muted);margin-top:6px">
                        Isi kalori dan protein untuk melihat preview
                    </div>
                </div>

                <!-- Opsional -->
                <details style="margin-bottom:14px">
                    <summary style="font-size:12px;font-weight:600;color:var(--muted);
                                    cursor:pointer;padding:6px 0;list-style:none;
                                    display:flex;align-items:center;gap:6px">
                        <span id="arr">▶</span> Makronutrien Tambahan (Opsional)
                    </summary>
                    <div style="margin-top:10px">
                        <div class="form-row cols-2">
                            <div class="form-group" style="margin-bottom:10px">
                                <label>Lemak (gram)</label>
                                <input type="number" name="lemak_gram" id="f-lemak"
                                       class="form-control" min="0" step="0.1" placeholder="—">
                            </div>
                            <div class="form-group" style="margin-bottom:10px">
                                <label>Karbohidrat (gram)</label>
                                <input type="number" name="karbohidrat_gram" id="f-karbo"
                                       class="form-control" min="0" step="0.1" placeholder="—">
                            </div>
                        </div>
                    </div>
                </details>

                <div class="form-group">
                    <label>Sumber Data</label>
                    <select name="sumber_data" id="f-sumber" class="form-control">
                        <option value="TKPI 2017">TKPI 2017 (Tabel Komposisi Pangan Indonesia)</option>
                        <option value="Label Produk">Label Produk / Kemasan</option>
                        <option value="Analisis Lab Gizi">Analisis Lab Gizi</option>
                        <option value="USDA FoodData">USDA FoodData Central</option>
                        <option value="Manual">Input Manual Ahli Gizi</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Catatan</label>
                    <textarea name="catatan" id="f-catatan" class="form-control" rows="2"
                              placeholder="Opsional…"></textarea>
                </div>

                <div style="display:flex;gap:8px">
                    <button type="button" class="btn btn-outline"
                            style="flex:1;justify-content:center"
                            onclick="resetForm()">Reset</button>
                    <button type="submit" class="btn btn-primary"
                            style="flex:2;justify-content:center"
                            id="btn-submit">Simpan Data Gizi</button>
                </div>

                <p style="font-size:11px;color:var(--muted);text-align:center;margin-top:8px">
                    Data existing otomatis diperbarui (upsert)
                </p>
            </form>
        </div>
    </div>
</div>
<!-- ══ END KANAN ══ -->

</div><!-- grid -->

<script>
const AKG_KAL = <?= $AKG_KALORI ?>;
const AKG_PRO = <?= $AKG_PROTEIN ?>;

function hitungPreview() {
    const kal  = parseFloat(document.getElementById('f-kalori').value)  || 0;
    const pro  = parseFloat(document.getElementById('f-protein').value) || 0;
    const pKal = Math.min((kal / AKG_KAL) * 100, 100);
    const pPro = Math.min((pro / AKG_PRO) * 100, 100);
    const skor = (pKal + pPro) / 2;

    document.getElementById('prev-akg-kal').textContent = pKal.toFixed(1) + '%';
    document.getElementById('prev-akg-pro').textContent = pPro.toFixed(1) + '%';
    document.getElementById('prev-skor').textContent    = skor.toFixed(1) + '%';
    document.getElementById('prev-bar').style.width     = Math.min(skor, 100).toFixed(1) + '%';

    let col, lbl;
    if (skor >= 70)      { col = 'var(--green)'; lbl = 'Tinggi — himpunan Tinggi (μ trapesium kanan)'; }
    else if (skor >= 40) { col = 'var(--amber)'; lbl = 'Sedang — himpunan Sedang (μ segitiga)'; }
    else                 { col = 'var(--red)';   lbl = 'Rendah — himpunan Rendah (μ trapesium kiri)'; }

    document.getElementById('prev-bar').style.background   = col;
    document.getElementById('prev-skor').style.color       = col;
    document.getElementById('prev-label').textContent      = lbl;
    document.getElementById('prev-label').style.color      = col;
}

function prefillMenu(menuId, menuNama) {
    document.getElementById('f-menu-id').value = menuId;
    document.getElementById('form-card').scrollIntoView({ behavior:'smooth' });
    document.getElementById('f-kalori').focus();
}

function openForm() {
    resetForm();
    document.getElementById('form-card').scrollIntoView({ behavior:'smooth' });
}

function editRow(data) {
    document.getElementById('f-gizi-id').value = data.id       ?? '';
    document.getElementById('f-menu-id').value = data.menu_id  ?? '';
    document.getElementById('f-periode').value = data.periode  ?? '';
    document.getElementById('f-kalori').value  = data.kalori_kkal   ?? '';
    document.getElementById('f-protein').value = data.protein_gram  ?? '';
    document.getElementById('f-lemak').value   = data.lemak_gram    ?? '';
    document.getElementById('f-karbo').value   = data.karbohidrat_gram ?? '';
    document.getElementById('f-catatan').value = data.catatan ?? '';
    if (data.sumber_data) document.getElementById('f-sumber').value = data.sumber_data;

    document.getElementById('form-title').textContent  = 'Edit Data Gizi';
    document.getElementById('form-badge').textContent  = 'Mode Edit';
    document.getElementById('btn-submit').textContent  = '💾 Perbarui Data Gizi';
    hitungPreview();
    document.getElementById('form-card').scrollIntoView({ behavior:'smooth' });
}

function resetForm() {
    document.getElementById('form-gizi').reset();
    document.getElementById('f-gizi-id').value         = '';
    document.getElementById('f-periode').value         = '<?= htmlspecialchars($filterPeriode ?: date('Y-m-d')) ?>';
    document.getElementById('form-title').textContent  = 'Input Data Gizi';
    document.getElementById('form-badge').textContent  = 'Baru';
    document.getElementById('btn-submit').textContent  = 'Simpan Data Gizi';
    document.getElementById('prev-akg-kal').textContent= '0%';
    document.getElementById('prev-akg-pro').textContent= '0%';
    document.getElementById('prev-skor').textContent   = '0%';
    document.getElementById('prev-bar').style.width    = '0%';
    document.getElementById('prev-bar').style.background = 'var(--green)';
    document.getElementById('prev-skor').style.color   = 'var(--green)';
    document.getElementById('prev-label').textContent  = 'Isi kalori dan protein untuk melihat preview';
    document.getElementById('prev-label').style.color  = 'var(--muted)';
}

document.querySelector('details').addEventListener('toggle', function () {
    document.getElementById('arr').textContent = this.open ? '▼' : '▶';
});
</script>

</div></main></div>
</body>
</html>
