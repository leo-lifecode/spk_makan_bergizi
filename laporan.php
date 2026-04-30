<?php
// ============================================================
//  laporan.php — Laporan Resmi Evaluasi Menu (PDF-Ready)
// ============================================================
require_once 'config.php';
requireLogin();
$db = getDB();

// ── Parameter
$filterPeriode = $_GET['periode'] ?? '';
$filterInstitusi = (int)($_GET['institusi_id'] ?? 0);
$modeCetak = isset($_GET['cetak']);

// ── Data institusi
$institusiList = $db->query("SELECT * FROM institusi ORDER BY nama")->fetchAll();
$institusiNama = 'Semua Institusi';
if ($filterInstitusi) {
    $s = $db->prepare("SELECT nama, alamat, kontak FROM institusi WHERE id=?");
    $s->execute([$filterInstitusi]);
    $inst = $s->fetch();
    $institusiNama = $inst['nama'] ?? 'Semua Institusi';
}

// ── Periode list
$periodeList = $db->query("SELECT DISTINCT periode FROM hasil_fuzzy ORDER BY periode DESC")->fetchAll(PDO::FETCH_COLUMN);

// ── Data hasil fuzzy
$sql = "
    SELECT hf.*,
           m.nama_menu, m.berat_porsi_gr,
           k.nama  AS kategori,
           i.nama  AS institusi,
           i.alamat AS institusi_alamat,
           dg.kalori_kkal, dg.protein_gram,
           dg.persen_akg_kalori, dg.persen_akg_protein,
           u.nama  AS dihitung_oleh_nama,
           (SELECT ROUND(AVG(skor_hedonik),2)
            FROM kuesioner_hedonik kh
            WHERE kh.menu_id = hf.menu_id
              AND kh.periode = hf.periode) AS avg_hedonik_raw,
           (SELECT COUNT(*)
            FROM kuesioner_hedonik kh
            WHERE kh.menu_id = hf.menu_id
              AND kh.periode = hf.periode) AS jumlah_responden
    FROM hasil_fuzzy hf
    JOIN menu         m  ON m.id  = hf.menu_id
    JOIN kategori_menu k ON k.id  = m.kategori_id
    JOIN institusi     i  ON i.id  = m.institusi_id
    LEFT JOIN data_gizi dg ON dg.menu_id = hf.menu_id AND dg.periode = hf.periode
    LEFT JOIN users    u  ON u.id  = hf.dihitung_oleh
    WHERE 1=1
";
$params = [];
if ($filterPeriode)   { $sql .= " AND hf.periode = ?";       $params[] = $filterPeriode; }
if ($filterInstitusi) { $sql .= " AND i.id = ?";             $params[] = $filterInstitusi; }
$sql .= " ORDER BY hf.nilai_kelayakan DESC, m.nama_menu";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$hasilList = $stmt->fetchAll();

// ── Statistik ringkasan
$totalMenu  = count($hasilList);
$rekomen    = count(array_filter($hasilList, fn($h) => $h['status_menu'] === 'Direkomendasikan'));
$pertimb    = count(array_filter($hasilList, fn($h) => $h['status_menu'] === 'Dipertimbangkan'));
$ditolak    = count(array_filter($hasilList, fn($h) => $h['status_menu'] === 'Ditolak'));
$avgKelayakan = $totalMenu > 0
    ? round(array_sum(array_column($hasilList, 'nilai_kelayakan')) / $totalMenu, 2)
    : 0;
$avgHedonik  = $totalMenu > 0
    ? round(array_sum(array_column($hasilList, 'input_hedonik')) / $totalMenu, 2)
    : 0;
$avgGizi     = $totalMenu > 0
    ? round(array_sum(array_column($hasilList, 'input_gizi')) / $totalMenu, 2)
    : 0;

$periodeLabel = $filterPeriode ? date('d F Y', strtotime($filterPeriode)) : 'Semua Periode';
$tanggalCetak = date('d F Y');
$waktuCetak   = date('H:i') . ' WIB';

// Fungsi helper
function statusColor(string $s): string {
    return match($s) {
        'Direkomendasikan' => '#1B6B3A',
        'Dipertimbangkan'  => '#D97706',
        'Ditolak'          => '#DC2626',
        default            => '#6B7280',
    };
}
function statusBg(string $s): string {
    return match($s) {
        'Direkomendasikan' => '#E8F5EE',
        'Dipertimbangkan'  => '#FFFBEB',
        'Ditolak'          => '#FEF2F2',
        default            => '#F9FAFB',
    };
}
function tindakan(string $s): string {
    return match($s) {
        'Direkomendasikan' => 'Pertahankan dalam jadwal makan bergizi',
        'Dipertimbangkan'  => 'Perbaiki cita rasa atau komposisi gizi',
        'Ditolak'          => 'Ganti dengan menu alternatif yang lebih baik',
        default            => '—',
    };
}

$pageTitle  = 'Laporan Evaluasi Menu';
$activePage = 'laporan';

// Mode cetak: tampilkan halaman full-screen tanpa sidebar
if ($modeCetak):
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Evaluasi Menu — SPK Makan Bergizi</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
/* ── Reset & Base ── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: 'Plus Jakarta Sans', Arial, sans-serif;
    font-size: 12px;
    color: #111827;
    background: #fff;
    padding: 0;
}

/* ── Print Setup ── */
@page {
    size: A4;
    margin: 18mm 15mm 18mm 15mm;
}
@media print {
    .no-print { display: none !important; }
    .page-break { page-break-before: always; }
    body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
    .card { break-inside: avoid; }
}

/* ── Layout ── */
.page-wrap { max-width: 780px; margin: 0 auto; padding: 0 20px 40px; }

/* ── Kop Surat ── */
.kop { border-bottom: 3px solid #1B6B3A; padding-bottom: 14px; margin-bottom: 18px; }
.kop-inner { display: flex; align-items: center; gap: 16px; }
.kop-logo {
    width: 52px; height: 52px; border-radius: 12px;
    background: #1B6B3A; display: flex; align-items: center;
    justify-content: center; font-size: 26px; flex-shrink: 0;
}
.kop-text h1 { font-size: 16px; font-weight: 700; color: #1B6B3A; }
.kop-text h2 { font-size: 12px; font-weight: 500; color: #374151; margin-top: 2px; }
.kop-text p  { font-size: 10px; color: #6B7280; margin-top: 2px; }
.kop-meta { margin-left: auto; text-align: right; font-size: 10px; color: #6B7280; }
.kop-meta strong { color: #111827; }

/* ── Judul Laporan ── */
.judul-box {
    background: linear-gradient(135deg, #1B6B3A, #2E8A52);
    color: #fff; border-radius: 10px;
    padding: 16px 20px; margin-bottom: 18px; text-align: center;
}
.judul-box h2 { font-size: 15px; font-weight: 700; margin-bottom: 4px; }
.judul-box p  { font-size: 11px; opacity: .85; }

/* ── Stat Cards ── */
.stat-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 18px; }
.stat-card {
    border-radius: 8px; padding: 12px 14px;
    border: 1px solid #E5E7EB;
}
.stat-card .lbl { font-size: 10px; color: #6B7280; font-weight: 600;
                  text-transform: uppercase; letter-spacing: .04em; margin-bottom: 4px; }
.stat-card .val { font-size: 22px; font-weight: 700; }
.stat-card .sub { font-size: 10px; color: #9CA3AF; margin-top: 2px; }
.sc-green  { background: #E8F5EE; border-color: #A7D7B8; }
.sc-green  .val { color: #1B6B3A; }
.sc-amber  { background: #FFFBEB; border-color: #FDE68A; }
.sc-amber  .val { color: #D97706; }
.sc-red    { background: #FEF2F2; border-color: #FECACA; }
.sc-red    .val { color: #DC2626; }
.sc-blue   { background: #EFF6FF; border-color: #BFDBFE; }
.sc-blue   .val { color: #2563EB; }

/* ── Info Grid ── */
.info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 18px; }
.info-box {
    background: #F9FAFB; border: 1px solid #E5E7EB; border-radius: 8px; padding: 12px 14px;
}
.info-box h4 { font-size: 10px; font-weight: 700; color: #6B7280;
               text-transform: uppercase; letter-spacing:.04em; margin-bottom: 8px; }
.info-row { display: flex; justify-content: space-between; font-size: 11px;
            padding: 3px 0; border-bottom: 1px solid #F3F4F6; }
.info-row:last-child { border-bottom: none; }
.info-row .k { color: #6B7280; }
.info-row .v { font-weight: 600; color: #111827; }

/* ── Section header ── */
.sec-head {
    background: #1B6B3A; color: #fff; padding: 8px 14px;
    border-radius: 6px 6px 0 0; font-size: 11px; font-weight: 700;
    letter-spacing: .03em; margin-bottom: 0;
}

/* ── Tabel Utama ── */
.tbl-wrap { overflow: hidden; border: 1px solid #E5E7EB;
            border-radius: 0 0 8px 8px; margin-bottom: 18px; }
table { width: 100%; border-collapse: collapse; font-size: 11px; }
th {
    background: #F9FAFB; font-size: 10px; font-weight: 700; color: #374151;
    text-transform: uppercase; letter-spacing: .04em;
    padding: 8px 10px; text-align: left;
    border-bottom: 1px solid #E5E7EB;
}
td { padding: 9px 10px; border-bottom: 1px solid #F3F4F6; vertical-align: middle; }
tr:last-child td { border-bottom: none; }

/* ── Badge ── */
.badge {
    display: inline-block; padding: 2px 8px; border-radius: 99px;
    font-size: 10px; font-weight: 700;
}

/* ── Progress bar ── */
.prog-wrap { display: flex; align-items: center; gap: 6px; }
.prog-track { width: 50px; height: 5px; background: #F3F4F6; border-radius: 99px; }
.prog-fill  { height: 100%; border-radius: 99px; }

/* ── Grafik batang sederhana (CSS) ── */
.chart-wrap { margin-bottom: 18px; }
.chart-bar-row { display: flex; align-items: center; gap: 10px; margin-bottom: 7px; font-size: 11px; }
.chart-bar-label { width: 160px; flex-shrink: 0; overflow: hidden;
                   text-overflow: ellipsis; white-space: nowrap; }
.chart-bar-track { flex: 1; height: 14px; background: #F3F4F6; border-radius: 4px; position: relative; }
.chart-bar-fill  { height: 100%; border-radius: 4px; }
.chart-bar-val   { width: 50px; text-align: right; font-weight: 700; flex-shrink: 0; }

/* ── Distribusi donut (placeholder visual) ── */
.dist-row { display: flex; gap: 8px; margin-bottom: 18px; }
.dist-item {
    flex: 1; border-radius: 8px; padding: 12px; text-align: center; border: 1px solid;
}
.dist-item .pct { font-size: 24px; font-weight: 700; }
.dist-item .cnt { font-size: 10px; margin-top: 2px; }

/* ── Analisis per menu ── */
.menu-card {
    border: 1px solid #E5E7EB; border-radius: 8px;
    margin-bottom: 12px; overflow: hidden;
    break-inside: avoid;
}
.menu-card-head {
    display: flex; align-items: center; gap: 12px;
    padding: 10px 14px; border-bottom: 1px solid #F3F4F6;
}
.menu-card-body { padding: 10px 14px; background: #FAFAFA; }
.menu-rank {
    width: 28px; height: 28px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 13px; flex-shrink: 0;
}
.mini-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
.mini-item { text-align: center; }
.mini-item .m-val { font-size: 14px; font-weight: 700; }
.mini-item .m-lbl { font-size: 10px; color: #6B7280; margin-top: 2px; }

/* ── Rekomendasi ── */
.rek-section { margin-bottom: 18px; }
.rek-head {
    display: flex; align-items: center; gap: 8px;
    font-size: 12px; font-weight: 700; padding: 8px 12px;
    border-radius: 6px; margin-bottom: 8px;
}
.rek-item {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 8px 12px; border-radius: 6px; margin-bottom: 5px;
    border: 1px solid;
}
.rek-num {
    width: 20px; height: 20px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; flex-shrink: 0;
}
.rek-text { flex: 1; font-size: 11px; }
.rek-text strong { display: block; font-size: 12px; margin-bottom: 2px; }

/* ── Footer ── */
.footer-lap {
    border-top: 2px solid #E5E7EB; padding-top: 14px; margin-top: 24px;
    display: flex; justify-content: space-between; align-items: flex-start;
    font-size: 10px; color: #9CA3AF;
}
.ttd-box { text-align: center; }
.ttd-line { border-bottom: 1px solid #374151; width: 160px; margin: 40px auto 4px; }
.ttd-box p { font-size: 10px; color: #374151; }

/* ── Toolbar (no-print) ── */
.toolbar {
    position: fixed; top: 0; left: 0; right: 0; z-index: 999;
    background: #1B6B3A; padding: 10px 24px;
    display: flex; align-items: center; justify-content: space-between;
    box-shadow: 0 2px 8px rgba(0,0,0,.2);
}
.toolbar span { color: #fff; font-size: 13px; font-weight: 500; }
.toolbar-actions { display: flex; gap: 8px; }
.btn-print {
    background: #fff; color: #1B6B3A; border: none;
    padding: 7px 18px; border-radius: 6px; font-size: 13px;
    font-weight: 600; cursor: pointer;
}
.btn-back {
    background: rgba(255,255,255,.15); color: #fff; border: 1px solid rgba(255,255,255,.3);
    padding: 7px 16px; border-radius: 6px; font-size: 13px;
    font-weight: 500; cursor: pointer; text-decoration: none;
}
.print-spacer { height: 56px; }
</style>
</head>
<body>

<!-- Toolbar (hilang saat cetak) -->
<div class="toolbar no-print">
    <span>📄 Preview Laporan — <?= htmlspecialchars($institusiNama) ?> · <?= $periodeLabel ?></span>
    <div class="toolbar-actions">
        <a href="laporan.php?periode=<?= urlencode($filterPeriode) ?>&institusi_id=<?= $filterInstitusi ?>"
           class="btn-back">← Kembali</a>
        <button class="btn-print" onclick="window.print()">🖨 Cetak / Simpan PDF</button>
    </div>
</div>
<div class="print-spacer no-print"></div>

<div class="page-wrap">

<!-- ══ KOP SURAT ══ -->
<div class="kop">
    <div class="kop-inner">
        <div class="kop-logo">🌾</div>
        <div class="kop-text">
            <h1>SPK Makan Bergizi — Laporan Evaluasi Menu</h1>
            <h2>Sistem Pendukung Keputusan Berbasis Fuzzy Mamdani</h2>
            <p><?= htmlspecialchars($institusiNama) ?></p>
        </div>
        <div class="kop-meta">
            <div>Tanggal Cetak: <strong><?= $tanggalCetak ?></strong></div>
            <div>Pukul: <strong><?= $waktuCetak ?></strong></div>
            <div>Dicetak oleh: <strong><?= htmlspecialchars(currentUser()['nama'] ?? 'Admin') ?></strong></div>
        </div>
    </div>
</div>

<!-- ══ JUDUL ══ -->
<div class="judul-box">
    <h2>LAPORAN EVALUASI KELAYAKAN MENU PROGRAM MAKAN BERGIZI</h2>
    <p>
        Institusi: <?= htmlspecialchars($institusiNama) ?> &nbsp;|&nbsp;
        Periode: <?= $periodeLabel ?> &nbsp;|&nbsp;
        Metode: Fuzzy Mamdani (Defuzzifikasi Centroid)
    </p>
</div>

<!-- ══ STAT CARDS ══ -->
<div class="stat-row">
    <div class="stat-card sc-blue">
        <div class="lbl">Total Evaluasi</div>
        <div class="val"><?= $totalMenu ?></div>
        <div class="sub">menu dievaluasi</div>
    </div>
    <div class="stat-card sc-green">
        <div class="lbl">Direkomendasikan</div>
        <div class="val"><?= $rekomen ?></div>
        <div class="sub"><?= $totalMenu > 0 ? round($rekomen/$totalMenu*100) : 0 ?>% dari total</div>
    </div>
    <div class="stat-card sc-amber">
        <div class="lbl">Dipertimbangkan</div>
        <div class="val"><?= $pertimb ?></div>
        <div class="sub"><?= $totalMenu > 0 ? round($pertimb/$totalMenu*100) : 0 ?>% dari total</div>
    </div>
    <div class="stat-card sc-red">
        <div class="lbl">Ditolak</div>
        <div class="val"><?= $ditolak ?></div>
        <div class="sub"><?= $totalMenu > 0 ? round($ditolak/$totalMenu*100) : 0 ?>% dari total</div>
    </div>
</div>

<!-- ══ INFO & RINGKASAN ══ -->
<div class="info-grid">
    <div class="info-box">
        <h4>Parameter Evaluasi</h4>
        <div class="info-row"><span class="k">Institusi</span><span class="v"><?= htmlspecialchars($institusiNama) ?></span></div>
        <div class="info-row"><span class="k">Periode Evaluasi</span><span class="v"><?= $periodeLabel ?></span></div>
        <div class="info-row"><span class="k">Metode</span><span class="v">Fuzzy Mamdani</span></div>
        <div class="info-row"><span class="k">Defuzzifikasi</span><span class="v">Centroid (CoA)</span></div>
        <div class="info-row"><span class="k">Referensi AKG</span><span class="v">AKG 2019, Usia 7–12 Thn</span></div>
        <div class="info-row"><span class="k">Sumber Data Gizi</span><span class="v">TKPI 2017</span></div>
    </div>
    <div class="info-box">
        <h4>Statistik Rata-rata</h4>
        <div class="info-row"><span class="k">Rata-rata Nilai Kelayakan</span><span class="v"><?= $avgKelayakan ?>%</span></div>
        <div class="info-row"><span class="k">Rata-rata Skor Hedonik</span><span class="v"><?= $avgHedonik ?> / 9</span></div>
        <div class="info-row"><span class="k">Rata-rata Skor Gizi</span><span class="v"><?= $avgGizi ?> / 100</span></div>
        <div class="info-row"><span class="k">Target Threshold Rekomen.</span><span class="v">≥ 60%</span></div>
        <div class="info-row"><span class="k">Target Threshold Tolak</span><span class="v">< 40%</span></div>
        <div class="info-row"><span class="k">Potensi Food Waste</span>
            <span class="v" style="color:#DC2626"><?= $ditolak ?> dari <?= $totalMenu ?> menu</span>
        </div>
    </div>
</div>

<!-- ══ GRAFIK BATANG CSS ══ -->
<?php if (!empty($hasilList)): ?>
<div class="sec-head">Grafik Nilai Kelayakan Menu (Tertinggi → Terendah)</div>
<div class="tbl-wrap" style="border-radius:0 0 8px 8px;padding:14px 16px;margin-bottom:18px;border-top:none">
    <?php foreach ($hasilList as $h):
        $pct   = min($h['nilai_kelayakan'], 100);
        $color = statusColor($h['status_menu']);
        $bg    = statusBg($h['status_menu']);
    ?>
    <div class="chart-bar-row">
        <div class="chart-bar-label" title="<?= htmlspecialchars($h['nama_menu']) ?>">
            <?= htmlspecialchars(strlen($h['nama_menu']) > 22 ? substr($h['nama_menu'],0,22).'…' : $h['nama_menu']) ?>
        </div>
        <div class="chart-bar-track">
            <div class="chart-bar-fill" style="width:<?= $pct ?>%;background:<?= $color ?>"></div>
        </div>
        <div class="chart-bar-val" style="color:<?= $color ?>"><?= number_format($h['nilai_kelayakan'],1) ?>%</div>
        <span class="badge" style="background:<?= $bg ?>;color:<?= $color ?>;width:120px;text-align:center">
            <?= $h['status_menu'] ?>
        </span>
    </div>
    <?php endforeach; ?>
    <!-- Garis threshold -->
    <div style="border-top:1px dashed #1B6B3A;margin:4px 0;position:relative">
        <span style="font-size:10px;color:#1B6B3A;position:absolute;right:0;top:-8px">▲ Threshold 60%</span>
    </div>
</div>
<?php endif; ?>

<!-- ══ TABEL REKAP UTAMA ══ -->
<div class="sec-head">Rekap Hasil Evaluasi Seluruh Menu</div>
<div class="tbl-wrap">
<table>
    <thead>
        <tr>
            <th>#</th>
            <th>Nama Menu</th>
            <th>Kategori</th>
            <th>Hedonik (/9)</th>
            <th>Skor Gizi</th>
            <th>% AKG Kal</th>
            <th>% AKG Pro</th>
            <th>Nilai Kelayakan</th>
            <th>Status</th>
            <th>Tindakan</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($hasilList)): ?>
        <tr><td colspan="10" style="text-align:center;color:#9CA3AF;padding:24px">
            Belum ada data hasil evaluasi untuk filter yang dipilih.
        </td></tr>
    <?php endif; ?>
    <?php foreach ($hasilList as $i => $h):
        $color  = statusColor($h['status_menu']);
        $bg     = statusBg($h['status_menu']);
        $pct    = min($h['nilai_kelayakan'], 100);
    ?>
        <tr style="background:<?= $i % 2 === 0 ? '#fff' : '#FAFAFA' ?>">
            <td style="color:#9CA3AF;font-size:11px"><?= $i+1 ?></td>
            <td>
                <strong><?= htmlspecialchars($h['nama_menu']) ?></strong>
                <?php if ($h['jumlah_responden']): ?>
                    <div style="font-size:10px;color:#9CA3AF"><?= $h['jumlah_responden'] ?> responden</div>
                <?php endif; ?>
            </td>
            <td style="font-size:10px"><?= htmlspecialchars($h['kategori']) ?></td>
            <td style="text-align:center;font-weight:700"><?= number_format($h['input_hedonik'],2) ?></td>
            <td style="text-align:center;font-weight:700"><?= number_format($h['input_gizi'],1) ?></td>
            <td style="text-align:center">
                <?php $pAkg = (float)($h['persen_akg_kalori'] ?? 0); ?>
                <span style="color:<?= $pAkg>=80?'#1B6B3A':($pAkg>=50?'#D97706':'#DC2626') ?>;font-weight:600">
                    <?= number_format($pAkg,1) ?>%
                </span>
            </td>
            <td style="text-align:center">
                <?php $pPro = (float)($h['persen_akg_protein'] ?? 0); ?>
                <span style="color:<?= $pPro>=80?'#1B6B3A':($pPro>=50?'#D97706':'#DC2626') ?>;font-weight:600">
                    <?= number_format($pPro,1) ?>%
                </span>
            </td>
            <td>
                <div class="prog-wrap">
                    <div class="prog-track">
                        <div class="prog-fill" style="width:<?= $pct ?>%;background:<?= $color ?>"></div>
                    </div>
                    <strong style="color:<?= $color ?>"><?= number_format($h['nilai_kelayakan'],1) ?>%</strong>
                </div>
            </td>
            <td>
                <span class="badge" style="background:<?= $bg ?>;color:<?= $color ?>">
                    <?= $h['status_menu'] ?>
                </span>
            </td>
            <td style="font-size:10px;color:#6B7280"><?= tindakan($h['status_menu']) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<!-- ══ ANALISIS DETAIL PER MENU ══ -->
<?php if (!empty($hasilList)): ?>
<div class="page-break"></div>
<div class="sec-head" style="margin-bottom:12px">Analisis Detail Per Menu</div>
<?php foreach ($hasilList as $i => $h):
    $color  = statusColor($h['status_menu']);
    $bg     = statusBg($h['status_menu']);
    $rankColors = ['#1B6B3A','#2E8A52','#3DA865','#6B7280','#D97706','#DC2626'];
    $rc = $rankColors[min($i, count($rankColors)-1)];
?>
<div class="menu-card">
    <div class="menu-card-head" style="background:<?= $bg ?>">
        <div class="menu-rank" style="background:<?= $rc ?>;color:#fff"><?= $i+1 ?></div>
        <div style="flex:1">
            <div style="font-weight:700;font-size:13px"><?= htmlspecialchars($h['nama_menu']) ?></div>
            <div style="font-size:10px;color:#6B7280"><?= htmlspecialchars($h['kategori']) ?> · <?= htmlspecialchars($h['institusi']) ?></div>
        </div>
        <span class="badge" style="background:<?= $color ?>;color:#fff;font-size:12px;padding:4px 12px">
            <?= number_format($h['nilai_kelayakan'],1) ?>% — <?= $h['status_menu'] ?>
        </span>
    </div>
    <div class="menu-card-body">
        <div class="mini-grid">
            <div class="mini-item">
                <div class="m-val" style="color:#2563EB"><?= number_format($h['input_hedonik'],2) ?></div>
                <div class="m-lbl">Skor Hedonik (/9)</div>
            </div>
            <div class="mini-item">
                <div class="m-val" style="color:#1B6B3A"><?= number_format($h['input_gizi'],1) ?></div>
                <div class="m-lbl">Skor Gizi (/100)</div>
            </div>
            <div class="mini-item">
                <div class="m-val" style="color:<?= $h['mu_rasa_enak']>0.5?'#1B6B3A':($h['mu_rasa_sedang']>0.5?'#D97706':'#DC2626') ?>">
                    <?php
                    $dom = $h['mu_rasa_enak'] >= $h['mu_rasa_sedang'] && $h['mu_rasa_enak'] >= $h['mu_rasa_kurang']
                         ? 'Enak' : ($h['mu_rasa_sedang'] >= $h['mu_rasa_kurang'] ? 'Sedang' : 'Kurang');
                    echo $dom;
                    ?>
                </div>
                <div class="m-lbl">Himpunan Rasa</div>
            </div>
            <div class="mini-item">
                <div class="m-val" style="color:<?= $h['mu_gizi_tinggi']>0.5?'#1B6B3A':($h['mu_gizi_sedang']>0.5?'#D97706':'#DC2626') ?>">
                    <?php
                    $domG = $h['mu_gizi_tinggi'] >= $h['mu_gizi_sedang'] && $h['mu_gizi_tinggi'] >= $h['mu_gizi_rendah']
                          ? 'Tinggi' : ($h['mu_gizi_sedang'] >= $h['mu_gizi_rendah'] ? 'Sedang' : 'Rendah');
                    echo $domG;
                    ?>
                </div>
                <div class="m-lbl">Himpunan Gizi</div>
            </div>
        </div>
        <div style="margin-top:10px;padding-top:8px;border-top:1px solid #E5E7EB;font-size:11px">
            <strong>Rekomendasi Tindakan:</strong>
            <?php
            $saranlengkap = [
                'Direkomendasikan' => 'Menu ini memenuhi standar gizi dan disukai oleh mayoritas peserta program. Pertahankan dalam jadwal makan bergizi dan tingkatkan frekuensi penyajiannya.',
                'Dipertimbangkan'  => 'Menu ini perlu ditinjau ulang. Konsultasikan dengan ahli masak untuk memperbaiki cita rasa tanpa mengurangi kandungan gizi. Lakukan uji hedonik ulang setelah reformulasi.',
                'Ditolak'          => 'Menu ini sangat berisiko menjadi sisa makanan dan sebaiknya dihapus dari jadwal. Ganti dengan alternatif menu yang memiliki profil gizi dan skor hedonik lebih baik.',
            ];
            echo $saranlengkap[$h['status_menu']] ?? '—';
            ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<!-- ══ REKOMENDASI TERSTRUKTUR ══ -->
<?php
$direkomenGroup = array_filter($hasilList, fn($h) => $h['status_menu'] === 'Direkomendasikan');
$dipertimbGroup = array_filter($hasilList, fn($h) => $h['status_menu'] === 'Dipertimbangkan');
$ditolakGroup   = array_filter($hasilList, fn($h) => $h['status_menu'] === 'Ditolak');
?>
<div class="sec-head" style="margin-top:18px;margin-bottom:10px">Rekomendasi Tindakan Terstruktur</div>

<?php if (!empty($direkomenGroup)): ?>
<div class="rek-section">
    <div class="rek-head" style="background:#E8F5EE;color:#1B6B3A">
        ✓ MENU DIREKOMENDASIKAN — Pertahankan dalam Jadwal
    </div>
    <?php foreach (array_values($direkomenGroup) as $i => $h): ?>
    <div class="rek-item" style="background:#E8F5EE;border-color:#A7D7B8">
        <div class="rek-num" style="background:#1B6B3A;color:#fff"><?= $i+1 ?></div>
        <div class="rek-text">
            <strong><?= htmlspecialchars($h['nama_menu']) ?></strong>
            Nilai kelayakan <?= number_format($h['nilai_kelayakan'],1) ?>% — Hedonik <?= number_format($h['input_hedonik'],2) ?>/9 — Gizi <?= number_format($h['input_gizi'],1) ?>/100.
            Pertahankan dalam jadwal dan jadikan menu unggulan program makan bergizi.
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($dipertimbGroup)): ?>
<div class="rek-section">
    <div class="rek-head" style="background:#FFFBEB;color:#D97706">
        ⚠ MENU DIPERTIMBANGKAN — Perbaiki Sebelum Dilanjutkan
    </div>
    <?php foreach (array_values($dipertimbGroup) as $i => $h): ?>
    <div class="rek-item" style="background:#FFFBEB;border-color:#FDE68A">
        <div class="rek-num" style="background:#D97706;color:#fff"><?= $i+1 ?></div>
        <div class="rek-text">
            <strong><?= htmlspecialchars($h['nama_menu']) ?></strong>
            Nilai kelayakan <?= number_format($h['nilai_kelayakan'],1) ?>% — Perlu perbaikan resep atau penyajian.
            Lakukan uji hedonik ulang setelah dilakukan reformulasi bumbu dan teknik memasak.
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($ditolakGroup)): ?>
<div class="rek-section">
    <div class="rek-head" style="background:#FEF2F2;color:#DC2626">
        ✕ MENU DITOLAK — Ganti dengan Alternatif yang Lebih Baik
    </div>
    <?php foreach (array_values($ditolakGroup) as $i => $h): ?>
    <div class="rek-item" style="background:#FEF2F2;border-color:#FECACA">
        <div class="rek-num" style="background:#DC2626;color:#fff"><?= $i+1 ?></div>
        <div class="rek-text">
            <strong><?= htmlspecialchars($h['nama_menu']) ?></strong>
            Nilai kelayakan <?= number_format($h['nilai_kelayakan'],1) ?>% — Berisiko tinggi menjadi sisa makanan.
            Hapus dari jadwal dan ganti dengan menu yang lebih disukai peserta serta memiliki kandungan gizi yang memadai.
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ══ FOOTER & TTD ══ -->
<div style="margin-top:28px;display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;text-align:center">
    <div>
        <p style="font-size:11px;color:#6B7280">Mengetahui,<br>Kepala Sekolah / Pimpinan Institusi</p>
        <div style="border-bottom:1px solid #374151;margin:40px auto 6px;width:160px"></div>
        <p style="font-size:11px">(.....................................)</p>
        <p style="font-size:10px;color:#9CA3AF">NIP/NIK: .....................</p>
    </div>
    <div>
        <p style="font-size:11px;color:#6B7280">Diperiksa oleh,<br>Ahli Gizi</p>
        <div style="border-bottom:1px solid #374151;margin:40px auto 6px;width:160px"></div>
        <p style="font-size:11px">(.....................................)</p>
        <p style="font-size:10px;color:#9CA3AF">NIP/NIK: .....................</p>
    </div>
    <div>
        <p style="font-size:11px;color:#6B7280">Dicetak oleh,<br><?= htmlspecialchars(currentUser()['nama'] ?? 'Admin') ?></p>
        <div style="border-bottom:1px solid #374151;margin:40px auto 6px;width:160px"></div>
        <p style="font-size:11px">(.....................................)</p>
        <p style="font-size:10px;color:#9CA3AF"><?= $tanggalCetak ?></p>
    </div>
</div>

<div class="footer-lap">
    <div>
        <div>SPK Makan Bergizi — Sistem Pendukung Keputusan</div>
        <div>Metode: Fuzzy Mamdani · Defuzzifikasi: Centroid</div>
    </div>
    <div style="text-align:right">
        <div>Dicetak: <?= $tanggalCetak ?>, <?= $waktuCetak ?></div>
        <div>Halaman dihasilkan secara otomatis oleh sistem</div>
    </div>
</div>

</div><!-- /page-wrap -->

<script>
// Auto-print jika ada param autoprint
<?php if (isset($_GET['autoprint'])): ?>
window.addEventListener('load', () => setTimeout(() => window.print(), 600));
<?php endif; ?>
</script>
</body>
</html>

<?php
// ── Mode normal (dengan sidebar) ──────────────────────────────
else:
require_once 'layout.php';
?>

<div class="page-head">
    <div>
        <h2>Laporan Evaluasi Menu</h2>
        <p>Buat & cetak laporan resmi evaluasi kelayakan menu</p>
    </div>
</div>

<!-- Form filter -->
<div class="card" style="margin-bottom:20px">
    <div class="card-header"><h3>🔍 Filter Laporan</h3></div>
    <div class="card-body">
        <form method="GET" style="display:flex;gap:14px;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group" style="margin:0;flex:1;min-width:180px">
                <label>Periode</label>
                <select name="periode" class="form-control" style="padding:8px 12px">
                    <option value="">Semua Periode</option>
                    <?php foreach ($periodeList as $p): ?>
                        <option value="<?= $p ?>" <?= $filterPeriode===$p?'selected':'' ?>>
                            <?= date('d F Y', strtotime($p)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;flex:1;min-width:180px">
                <label>Institusi</label>
                <select name="institusi_id" class="form-control" style="padding:8px 12px">
                    <option value="">Semua Institusi</option>
                    <?php foreach ($institusiList as $ins): ?>
                        <option value="<?= $ins['id'] ?>" <?= $filterInstitusi==$ins['id']?'selected':'' ?>>
                            <?= htmlspecialchars($ins['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-outline" style="height:38px">
                Perbarui Preview
            </button>
        </form>
    </div>
</div>

<?php if (empty($hasilList)): ?>
<!-- Kosong state -->
<div class="card">
    <div class="card-body text-center" style="padding:60px 20px">
        <div style="font-size:48px;margin-bottom:12px">📋</div>
        <h3 style="margin-bottom:8px">Belum ada data untuk dicetak</h3>
        <p style="color:var(--muted);margin-bottom:20px">
            Pilih periode dan institusi yang memiliki data hasil perhitungan Fuzzy.
        </p>
        <a href="perhitungan.php" class="btn btn-primary">Jalankan Perhitungan Dulu →</a>
    </div>
</div>
<?php else: ?>

<!-- Preview card -->
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3>Preview Laporan</h3>
        <div style="display:flex;gap:8px">
            <a href="laporan.php?periode=<?= urlencode($filterPeriode) ?>&institusi_id=<?= $filterInstitusi ?>&cetak=1"
               target="_blank" class="btn btn-outline">
                👁 Lihat Preview
            </a>
            <a href="laporan.php?periode=<?= urlencode($filterPeriode) ?>&institusi_id=<?= $filterInstitusi ?>&cetak=1&autoprint=1"
               target="_blank" class="btn btn-primary">
                🖨 Cetak / Ekspor PDF
            </a>
        </div>
    </div>
    <div class="card-body">

        <!-- Ringkasan -->
        <div class="stat-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:20px">
            <div class="stat-card">
                <div class="label">Total Menu</div>
                <div class="value"><?= $totalMenu ?></div>
                <div class="sub"><?= $periodeLabel ?></div>
            </div>
            <div class="stat-card green">
                <div class="label">Direkomendasikan</div>
                <div class="value"><?= $rekomen ?></div>
                <div class="sub"><?= $totalMenu ? round($rekomen/$totalMenu*100) : 0 ?>%</div>
            </div>
            <div class="stat-card amber">
                <div class="label">Dipertimbangkan</div>
                <div class="value"><?= $pertimb ?></div>
                <div class="sub"><?= $totalMenu ? round($pertimb/$totalMenu*100) : 0 ?>%</div>
            </div>
            <div class="stat-card red">
                <div class="label">Ditolak</div>
                <div class="value"><?= $ditolak ?></div>
                <div class="sub"><?= $totalMenu ? round($ditolak/$totalMenu*100) : 0 ?>%</div>
            </div>
        </div>

        <!-- Tabel mini -->
        <div class="tbl-wrap">
            <table>
                <thead><tr>
                    <th>#</th><th>Nama Menu</th><th>Hedonik</th>
                    <th>Skor Gizi</th><th>Kelayakan</th><th>Status</th>
                </tr></thead>
                <tbody>
                <?php foreach ($hasilList as $i => $h):
                    $color = statusColor($h['status_menu']);
                    $bg    = statusBg($h['status_menu']);
                ?>
                    <tr>
                        <td style="color:var(--muted)"><?= $i+1 ?></td>
                        <td><strong><?= htmlspecialchars($h['nama_menu']) ?></strong></td>
                        <td style="text-align:center"><?= number_format($h['input_hedonik'],2) ?>/9</td>
                        <td style="text-align:center"><?= number_format($h['input_gizi'],1) ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px">
                                <div style="width:55px;height:6px;background:#F3F4F6;border-radius:99px">
                                    <div style="width:<?= min($h['nilai_kelayakan'],100) ?>%;height:100%;background:<?= $color ?>;border-radius:99px"></div>
                                </div>
                                <strong style="color:<?= $color ?>"><?= number_format($h['nilai_kelayakan'],1) ?>%</strong>
                            </div>
                        </td>
                        <td>
                            <span class="badge" style="background:<?= $bg ?>;color:<?= $color ?>">
                                <?= $h['status_menu'] ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="margin-top:14px;padding:12px 14px;background:var(--blue-lt);border-radius:8px;
                    font-size:12px;color:var(--blue)">
            💡 Klik <strong>"Lihat Preview"</strong> untuk melihat tampilan cetak penuh, atau
            <strong>"Cetak / Ekspor PDF"</strong> untuk langsung membuka dialog print browser
            (pilih "Save as PDF" sebagai printer untuk menyimpan file PDF).
        </div>
    </div>
</div>
<?php endif; ?>

</div></main></div>
</body></html>
<?php endif; ?>
