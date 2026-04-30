<?php
// ============================================================
//  login.php
// ============================================================
session_start();
require_once 'config.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email && $password) {
        $db   = getDB();
        $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && $password === $user['password']) { 
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user']    = [
                'id'    => $user['id'],
                'nama'  => $user['nama'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ];
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Email atau password salah. Coba lagi.';
        }
    } else {
        $error = 'Harap isi semua field.';
    }
}

// Redirect jika sudah login
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Masuk — SPK Makan Bergizi</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Plus Jakarta Sans',sans-serif;min-height:100vh;
     display:flex;background:#F0FBF4}

/* Left panel */
.left{flex:1;background:#1B6B3A;display:flex;flex-direction:column;
      justify-content:center;padding:60px 56px;color:#fff;min-height:100vh}
.left .badge{display:inline-block;background:rgba(255,255,255,.15);
  border:1px solid rgba(255,255,255,.25);border-radius:99px;
  font-size:11px;font-weight:600;padding:4px 12px;letter-spacing:.04em;margin-bottom:28px}
.left h1{font-size:32px;font-weight:600;line-height:1.25;margin-bottom:16px}
.left p{font-size:14px;opacity:.8;line-height:1.7;max-width:380px}
.feature-list{margin-top:40px;display:flex;flex-direction:column;gap:14px}
.feature-item{display:flex;align-items:flex-start;gap:12px}
.feature-icon{width:32px;height:32px;border-radius:8px;background:rgba(255,255,255,.15);
  display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0}
.feature-text h4{font-size:13px;font-weight:600}
.feature-text p{font-size:12px;opacity:.7;margin-top:2px}
.left-footer{margin-top:auto;padding-top:40px;font-size:11px;opacity:.5}

/* Right panel */
.right{width:460px;display:flex;align-items:center;justify-content:center;
       padding:48px 40px;flex-shrink:0}
.login-box{width:100%}
.login-box h2{font-size:22px;font-weight:600;color:#111827;margin-bottom:6px}
.login-box .sub{font-size:13px;color:#6B7280;margin-bottom:32px}

.form-group{margin-bottom:18px}
.form-group label{display:block;font-size:13px;font-weight:500;color:#374151;margin-bottom:6px}
.form-control{width:100%;padding:10px 13px;border:1px solid #E5E7EB;
  border-radius:8px;font-size:14px;font-family:inherit;outline:none;transition:.15s;background:#fff}
.form-control:focus{border-color:#1B6B3A;box-shadow:0 0 0 3px #1B6B3A22}

.btn-login{width:100%;padding:11px;background:#1B6B3A;color:#fff;border:none;
  border-radius:8px;font-size:14px;font-weight:600;font-family:inherit;
  cursor:pointer;transition:.15s;margin-top:4px}
.btn-login:hover{background:#2E8A52}
.btn-login:active{transform:scale(.99)}

.alert-err{background:#FEF2F2;color:#991B1B;border:1px solid #FECACA;
  border-radius:8px;padding:10px 14px;font-size:13px;margin-bottom:20px;display:flex;align-items:center;gap:8px}

.demo-box{margin-top:28px;background:#F9FAFB;border:1px solid #E5E7EB;
  border-radius:10px;padding:14px 16px}
.demo-box h4{font-size:12px;font-weight:600;color:#6B7280;margin-bottom:10px;text-transform:uppercase;letter-spacing:.05em}
.demo-row{display:flex;justify-content:space-between;align-items:center;
  font-size:12px;padding:4px 0;color:#374151}
.demo-row span{color:#6B7280}
.demo-row:not(:last-child){border-bottom:1px solid #F3F4F6;padding-bottom:6px;margin-bottom:2px}

@media(max-width:768px){
  .left{display:none}
  .right{width:100%;padding:32px 24px}
}
</style>
</head>
<body>

<!-- LEFT -->
<div class="left">
  <div class="badge">Sistem Pendukung Keputusan</div>
  <h1>Program Makan<br>Bergizi Berbasis AI</h1>
  <p>Evaluasi kelayakan menu sekolah secara ilmiah menggunakan algoritma Fuzzy Mamdani — menggabungkan data gizi objektif dengan preferensi rasa subjektif.</p>
  <div class="feature-list">
    <div class="feature-item">
      <div class="feature-icon">🍽</div>
      <div class="feature-text">
        <h4>Analisis Multi-Kriteria</h4>
        <p>Menggabungkan skor hedonik dan kandungan gizi dalam satu keputusan</p>
      </div>
    </div>
    <div class="feature-item">
      <div class="feature-icon">📊</div>
      <div class="feature-text">
        <h4>Rekomendasi Otomatis</h4>
        <p>Output: Direkomendasikan, Dipertimbangkan, atau Ditolak</p>
      </div>
    </div>
    <div class="feature-item">
      <div class="feature-icon">♻</div>
      <div class="feature-text">
        <h4>Kurangi Food Waste</h4>
        <p>Hanya sajikan menu yang disukai dan bergizi tinggi</p>
      </div>
    </div>
  </div>
  <div class="left-footer">© 2025 SPK Makan Bergizi — Sistem Pendukung Keputusan</div>
</div>

<!-- RIGHT -->
<div class="right">
  <div class="login-box">
    <h2>Selamat Datang 👋</h2>
    <p class="sub">Masuk untuk mengakses dasbor evaluasi menu.</p>

    <?php if ($error): ?>
      <div class="alert-err">⚠ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="form-group">
        <label for="email">Alamat Email</label>
        <input type="email" id="email" name="email" class="form-control"
               placeholder="admin@spk.id" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" class="form-control"
               placeholder="••••••••" required>
      </div>
      <button type="submit" class="btn-login">Masuk ke Sistem</button>
    </form>

    <div class="demo-box">
      <h4>Akun Demo</h4>
      <div class="demo-row">Admin <span>admin@spk.id / Admin@123</span></div>
      <div class="demo-row">Ahli Gizi <span>sari.dewi@spk.id / Admin@123</span></div>
    </div>
  </div>
</div>

</body>
</html>
