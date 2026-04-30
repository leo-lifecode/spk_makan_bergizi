<?php
// ============================================================
//  layout.php — Header & Sidebar (include di setiap halaman)
//  Penggunaan: require_once 'layout.php';
//  Variabel yang bisa diset sebelum include:
//    $pageTitle (string)  — judul halaman
//    $activePage (string) — nama nav aktif
// ============================================================
if (session_status() === PHP_SESSION_NONE) session_start();
$user    = currentUser();
$flash   = getFlash();
$title   = $pageTitle ?? APP_NAME;
$active  = $activePage ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($title) ?> — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --green:    #1B6B3A;
  --green-lt: #E8F5EE;
  --green-md: #2E8A52;
  --amber:    #D97706;
  --red:      #DC2626;
  --red-lt:   #FEF2F2;
  --amber-lt: #FFFBEB;
  --blue:     #2563EB;
  --blue-lt:  #EFF6FF;
  --text:     #111827;
  --muted:    #6B7280;
  --border:   #E5E7EB;
  --bg:       #F9FAFB;
  --white:    #FFFFFF;
  --sidebar-w:240px;
  --radius:   8px;
}
html,body{height:100%;font-family:'Plus Jakarta Sans',sans-serif;font-size:14px;
  color:var(--text);background:var(--bg);}

/* ── Layout ── */
.layout{display:flex;min-height:100vh}

/* ── Sidebar ── */
.sidebar{width:var(--sidebar-w);background:var(--white);border-right:1px solid var(--border);
  display:flex;flex-direction:column;flex-shrink:0;position:fixed;top:0;left:0;height:100vh;overflow-y:auto;z-index:100}
.sidebar-brand{padding:20px 20px 16px;border-bottom:1px solid var(--border)}
.sidebar-brand .brand-icon{width:36px;height:36px;border-radius:10px;background:var(--green);
  display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px;margin-bottom:10px}
.sidebar-brand h1{font-size:13px;font-weight:600;color:var(--text);line-height:1.3}
.sidebar-brand p{font-size:11px;color:var(--muted);margin-top:2px}
.sidebar-nav{padding:12px 10px;flex:1}
.nav-label{font-size:10px;font-weight:600;color:var(--muted);text-transform:uppercase;
  letter-spacing:.07em;padding:8px 10px 4px}
.nav-item{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:var(--radius);
  color:var(--muted);text-decoration:none;font-weight:500;font-size:13px;margin-bottom:1px;transition:.15s}
.nav-item:hover{background:var(--bg);color:var(--text)}
.nav-item.active{background:var(--green-lt);color:var(--green)}
.nav-item .icon{width:16px;text-align:center;font-style:normal;flex-shrink:0}
.sidebar-footer{padding:14px;border-top:1px solid var(--border)}
.user-pill{display:flex;align-items:center;gap:9px}
.user-avatar{width:30px;height:30px;border-radius:50%;background:var(--green-lt);
  display:flex;align-items:center;justify-content:center;font-weight:600;font-size:12px;color:var(--green);flex-shrink:0}
.user-info{overflow:hidden}
.user-name{font-size:12px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.user-role{font-size:10px;color:var(--muted)}

/* ── Main ── */
.main{margin-left:var(--sidebar-w);flex:1;min-height:100vh;display:flex;flex-direction:column}
.topbar{background:var(--white);border-bottom:1px solid var(--border);
  padding:0 28px;height:56px;display:flex;align-items:center;justify-content:space-between;
  position:sticky;top:0;z-index:50}
.topbar-left h2{font-size:15px;font-weight:600}
.topbar-left p{font-size:12px;color:var(--muted)}
.topbar-actions{display:flex;align-items:center;gap:10px}
.btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:var(--radius);
  font-size:13px;font-weight:500;cursor:pointer;transition:.15s;text-decoration:none;border:none}
.btn-primary{background:var(--green);color:#fff}
.btn-primary:hover{background:var(--green-md)}
.btn-outline{background:var(--white);color:var(--text);border:1px solid var(--border)}
.btn-outline:hover{background:var(--bg)}
.btn-danger{background:var(--red-lt);color:var(--red);border:1px solid #FECACA}
.btn-sm{padding:5px 10px;font-size:12px}
.content{padding:24px 28px;flex:1}

/* ── Cards ── */
.card{background:var(--white);border:1px solid var(--border);border-radius:12px;overflow:hidden}
.card-header{padding:16px 20px;border-bottom:1px solid var(--border);
  display:flex;align-items:center;justify-content:space-between}
.card-header h3{font-size:14px;font-weight:600}
.card-body{padding:20px}

/* ── Stat cards ── */
.stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.stat-card{background:var(--white);border:1px solid var(--border);border-radius:12px;
  padding:16px 20px}
.stat-card .label{font-size:12px;color:var(--muted);font-weight:500;margin-bottom:8px;
  display:flex;align-items:center;gap:6px}
.stat-card .value{font-size:26px;font-weight:600}
.stat-card .sub{font-size:11px;color:var(--muted);margin-top:4px}
.stat-card.green .value{color:var(--green)}
.stat-card.red   .value{color:var(--red)}
.stat-card.amber .value{color:var(--amber)}
.stat-card.blue  .value{color:var(--blue)}

/* ── Table ── */
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{background:var(--bg);font-size:11px;font-weight:600;color:var(--muted);
  text-transform:uppercase;letter-spacing:.06em;padding:10px 14px;
  text-align:left;border-bottom:1px solid var(--border)}
td{padding:11px 14px;border-bottom:1px solid var(--border);font-size:13px;vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:#FAFAFA}

/* ── Badges ── */
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;
  border-radius:99px;font-size:11px;font-weight:600}
.badge-green{background:var(--green-lt);color:var(--green)}
.badge-red{background:var(--red-lt);color:var(--red)}
.badge-amber{background:var(--amber-lt);color:var(--amber)}
.badge-blue{background:var(--blue-lt);color:var(--blue)}
.badge-gray{background:var(--bg);color:var(--muted);border:1px solid var(--border)}

/* ── Forms ── */
.form-group{margin-bottom:16px}
.form-group label{display:block;font-size:13px;font-weight:500;margin-bottom:6px}
.form-control{width:100%;padding:8px 12px;border:1px solid var(--border);
  border-radius:var(--radius);font-size:13px;font-family:inherit;outline:none;
  background:var(--white);transition:.15s}
.form-control:focus{border-color:var(--green);box-shadow:0 0 0 3px #1B6B3A22}
select.form-control{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236B7280' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
  background-repeat:no-repeat;background-position:right 10px center;padding-right:30px}
.form-row{display:grid;gap:14px}
.form-row.cols-2{grid-template-columns:1fr 1fr}
.form-row.cols-3{grid-template-columns:1fr 1fr 1fr}

/* ── Alert ── */
.alert{padding:12px 16px;border-radius:var(--radius);font-size:13px;margin-bottom:18px;
  display:flex;align-items:center;gap:10px}
.alert-success{background:var(--green-lt);color:#155724;border:1px solid #C3E6CB}
.alert-danger{background:var(--red-lt);color:#721C24;border:1px solid #FECACA}
.alert-warning{background:var(--amber-lt);color:#856404;border:1px solid #FDE68A}
.alert-info{background:var(--blue-lt);color:#1E40AF;border:1px solid #BFDBFE}

/* ── Misc ── */
.page-head{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px}
.page-head h2{font-size:18px;font-weight:600}
.page-head p{font-size:13px;color:var(--muted);margin-top:3px}
.divider{border:none;border-top:1px solid var(--border);margin:20px 0}
.text-muted{color:var(--muted)}
.text-center{text-align:center}
.mt-1{margin-top:8px}.mt-2{margin-top:16px}.mt-3{margin-top:24px}
.mb-1{margin-bottom:8px}.mb-2{margin-bottom:16px}
.gap-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.dot{width:8px;height:8px;border-radius:50%;display:inline-block}
.dot-green{background:var(--green)}.dot-red{background:var(--red)}.dot-amber{background:var(--amber)}
</style>
</head>
<body>
<div class="layout">

<!-- SIDEBAR -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">🌾</div>
    <h1><?= APP_NAME ?></h1>
    <p>Fuzzy Mamdani v1.0</p>
  </div>
  <nav class="sidebar-nav">
    <div class="nav-label">Utama</div>
    <a href="dashboard.php"    class="nav-item <?= $active==='dashboard'?'active':'' ?>">
      <i class="icon">⬛</i> Dasbor
    </a>
    <div class="nav-label">Data Master</div>
    <a href="menu.php"         class="nav-item <?= $active==='menu'?'active':'' ?>">
      <i class="icon">🍽</i> Data Menu
    </a>
    <a href="kuesioner.php"    class="nav-item <?= $active==='kuesioner'?'active':'' ?>">
      <i class="icon">📋</i> Kuesioner Hedonik
    </a>
    <a href="gizi.php"         class="nav-item <?= $active==='gizi'?'active':'' ?>">
      <i class="icon">🥦</i> Data Gizi
    </a>
    <div class="nav-label">Analisis</div>
    <a href="perhitungan.php"  class="nav-item <?= $active==='perhitungan'?'active':'' ?>">
      <i class="icon">⚙</i> Hitung Fuzzy
    </a>
    <a href="batch_hitung.php" class="nav-item <?= $active==='batch_hitung'?'active':'' ?>">
      <i class="icon">⚡</i> Batch Hitung
    </a>
    <a href="hasil.php"        class="nav-item <?= $active==='hasil'?'active':'' ?>">
      <i class="icon">📊</i> Hasil & Rekomendasi
    </a>
    <a href="laporan.php"      class="nav-item <?= $active==='laporan'?'active':'' ?>">
      <i class="icon">🖨</i> Laporan
    </a>
    <?php if (($user['role'] ?? '') === 'admin'): ?>
    <div class="nav-label">Admin</div>
    <a href="pengguna.php"     class="nav-item <?= $active==='pengguna'?'active':'' ?>">
      <i class="icon">👤</i> Pengguna
    </a>
    <?php endif; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="profile.php" style="display:flex;align-items:center;gap:9px;text-decoration:none;
      padding:6px 4px;border-radius:var(--radius);transition:.15s;
      <?= $active==='profile' ? 'background:var(--green-lt)' : '' ?>"
      onmouseover="this.style.background='var(--bg)'"
      onmouseout="this.style.background='<?= $active==='profile' ? 'var(--green-lt)' : 'transparent' ?>'">
      <div class="user-avatar"><?= strtoupper(substr($user['nama'] ?? 'A', 0, 1)) ?></div>
      <div class="user-info">
        <div class="user-name" style="color:<?= $active==='profile' ? 'var(--green)' : 'var(--text)' ?>">
          <?= htmlspecialchars($user['nama'] ?? 'Admin') ?>
        </div>
        <div class="user-role"><?= ucfirst(str_replace('_', ' ', $user['role'] ?? '')) ?></div>
      </div>
      <span style="font-size:11px;color:var(--muted);margin-left:auto">✎</span>
    </a>
    <a href="logout.php" style="display:block;margin-top:8px;font-size:12px;color:var(--muted);
      text-decoration:none;padding:5px 4px;border-radius:var(--radius);transition:.15s"
      onmouseover="this.style.background='var(--red-lt)';this.style.color='var(--red)'"
      onmouseout="this.style.background='transparent';this.style.color='var(--muted)'">
      ↩ Keluar dari Sistem
    </a>
  </div>
</aside>

<!-- MAIN -->
<main class="main">
  <div class="topbar">
    <div class="topbar-left">
      <h2><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h2>
    </div>
    <div class="topbar-actions">
      <span style="font-size:12px;color:var(--muted)"><?= date('d F Y') ?></span>
      <a href="laporan.php" title="Laporan"
         style="display:flex;align-items:center;justify-content:center;width:32px;height:32px;
                border-radius:var(--radius);border:1px solid var(--border);
                background:var(--white);text-decoration:none;font-size:15px;
                <?= $active==='laporan' ? 'background:var(--green-lt);border-color:var(--green)' : '' ?>">
        🖨
      </a>
      <a href="profile.php" title="Profil Saya"
         style="display:flex;align-items:center;justify-content:center;width:32px;height:32px;
                border-radius:50%;background:var(--green-lt);text-decoration:none;
                font-size:13px;font-weight:700;color:var(--green);
                border:2px solid <?= $active==='profile' ? 'var(--green)' : 'transparent' ?>">
        <?= strtoupper(substr($user['nama'] ?? 'A', 0, 1)) ?>
      </a>
    </div>
  </div>
  <div class="content">
    <?php if ($flash): ?>
      <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'danger' : $flash['type']) ?>">
        <?= htmlspecialchars($flash['msg']) ?>
      </div>
    <?php endif; ?>
