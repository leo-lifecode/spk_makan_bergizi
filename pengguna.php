<?php
// ============================================================
//  pengguna.php — Manajemen Pengguna (Admin Only)
// ============================================================
require_once 'config.php';
requireLogin();

// Hanya admin yang boleh akses
if ((currentUser()['role'] ?? '') !== 'admin') {
    setFlash('error', 'Akses ditolak. Halaman ini hanya untuk Administrator.');
    header('Location: dashboard.php');
    exit;
}

$db = getDB();

// ============================================================
//  HANDLE POST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Tambah pengguna baru
    if ($action === 'tambah') {
        $nama     = trim($_POST['nama']);
        $email    = trim($_POST['email']);
        $password = $_POST['password'];
        $role     = $_POST['role'];

        if (!$nama || !$email || !$password || !$role) {
            setFlash('error', 'Semua field wajib diisi.');
            header('Location: pengguna.php'); exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('error', 'Format email tidak valid.');
            header('Location: pengguna.php'); exit;
        }
        if (strlen($password) < 8) {
            setFlash('error', 'Password minimal 8 karakter.');
            header('Location: pengguna.php'); exit;
        }

        // Cek email duplikat
        $cek = $db->prepare("SELECT id FROM users WHERE email = ?");
        $cek->execute([$email]);
        if ($cek->fetch()) {
            setFlash('error', "Email \"$email\" sudah digunakan.");
            header('Location: pengguna.php'); exit;
        }

        $db->prepare("
            INSERT INTO users (nama, email, password, role)
            VALUES (?,?,?,?)
        ")->execute([$nama, $email, password_hash($password, PASSWORD_BCRYPT), $role]);

        setFlash('success', "Pengguna \"$nama\" berhasil ditambahkan.");
        header('Location: pengguna.php'); exit;
    }

    // ── Edit pengguna
    if ($action === 'edit') {
        $id       = (int)$_POST['id'];
        $nama     = trim($_POST['nama']);
        $email    = trim($_POST['email']);
        $role     = $_POST['role'];
        $password = $_POST['password'];

        if (!$nama || !$email || !$role) {
            setFlash('error', 'Nama, email, dan role wajib diisi.');
            header('Location: pengguna.php'); exit;
        }

        // Cek email duplikat (kecuali milik sendiri)
        $cek = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $cek->execute([$email, $id]);
        if ($cek->fetch()) {
            setFlash('error', "Email \"$email\" sudah digunakan pengguna lain.");
            header('Location: pengguna.php'); exit;
        }

        // Jangan izinkan admin mengubah role dirinya sendiri
        if ($id === (int)(currentUser()['id'])) {
            $role = 'admin';
        }

        if ($password) {
            if (strlen($password) < 8) {
                setFlash('error', 'Password baru minimal 8 karakter.');
                header('Location: pengguna.php'); exit;
            }
            $db->prepare("
                UPDATE users SET nama=?, email=?, password=?, role=? WHERE id=?
            ")->execute([$nama, $email, password_hash($password, PASSWORD_BCRYPT), $role, $id]);
        } else {
            $db->prepare("
                UPDATE users SET nama=?, email=?, role=? WHERE id=?
            ")->execute([$nama, $email, $role, $id]);
        }

        setFlash('success', "Data pengguna \"$nama\" berhasil diperbarui.");
        header('Location: pengguna.php'); exit;
    }

    // ── Hapus pengguna
    if ($action === 'hapus') {
        $id = (int)$_POST['id'];

        // Tidak boleh hapus diri sendiri
        if ($id === (int)(currentUser()['id'])) {
            setFlash('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
            header('Location: pengguna.php'); exit;
        }

        $nama = $db->prepare("SELECT nama FROM users WHERE id=?");
        $nama->execute([$id]);
        $nama = $nama->fetchColumn();

        $db->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
        setFlash('success', "Pengguna \"$nama\" berhasil dihapus.");
        header('Location: pengguna.php'); exit;
    }

    // ── Reset password
    if ($action === 'reset_password') {
        $id          = (int)$_POST['id'];
        $newPassword = $_POST['new_password'];

        if (strlen($newPassword) < 8) {
            setFlash('error', 'Password baru minimal 8 karakter.');
            header('Location: pengguna.php'); exit;
        }

        $db->prepare("UPDATE users SET password=? WHERE id=?")
           ->execute([password_hash($newPassword, PASSWORD_BCRYPT), $id]);

        setFlash('success', 'Password berhasil direset.');
        header('Location: pengguna.php'); exit;
    }
}

// ============================================================
//  DATA
// ============================================================
$users = $db->query("
    SELECT u.*,
           COUNT(DISTINCT hf.id)  AS total_hitung,
           COUNT(DISTINCT la.id)  AS total_aktivitas,
           MAX(la.created_at)     AS last_login
    FROM users u
    LEFT JOIN hasil_fuzzy  hf ON hf.dihitung_oleh = u.id
    LEFT JOIN log_aktivitas la ON la.user_id = u.id AND la.aksi = 'login'
    GROUP BY u.id
    ORDER BY u.role, u.nama
")->fetchAll();

$totalAdmin    = count(array_filter($users, fn($u) => $u['role'] === 'admin'));
$totalGizi     = count(array_filter($users, fn($u) => $u['role'] === 'ahli_gizi'));
$totalHitung   = array_sum(array_column($users, 'total_hitung'));

$logAktivitas  = $db->query("
    SELECT la.*, u.nama AS user_nama, u.role AS user_role
    FROM log_aktivitas la
    LEFT JOIN users u ON u.id = la.user_id
    ORDER BY la.created_at DESC
    LIMIT 15
")->fetchAll();

$pageTitle  = 'Manajemen Pengguna';
$activePage = 'pengguna';
require_once 'layout.php';

$currentUserId = (int)(currentUser()['id']);
?>

<style>
.avatar {
    width: 38px; height: 38px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 14px; flex-shrink: 0;
}
.avatar-admin { background: #EDE9FE; color: #5B21B6; }
.avatar-gizi  { background: var(--green-lt); color: var(--green); }
.strength-bar { height: 4px; border-radius: 99px; transition: .3s; margin-top: 5px; }
.pw-req { font-size: 11px; color: var(--muted); display: flex; align-items: center; gap: 4px; margin-top: 3px; }
.pw-req.ok { color: var(--green); }
.tab-btn {
    padding: 8px 18px; border: none; background: none; font-size: 13px;
    font-weight: 500; cursor: pointer; color: var(--muted);
    border-bottom: 2px solid transparent; transition: .15s;
}
.tab-btn.active { color: var(--green); border-bottom-color: var(--green); }
.aksi-chip {
    display: inline-block; padding: 2px 8px; border-radius: 6px;
    font-size: 11px; font-weight: 600;
}
.aksi-login   { background: #EFF6FF; color: var(--blue); }
.aksi-hitung  { background: var(--green-lt); color: var(--green); }
.aksi-tambah  { background: #EDE9FE; color: #5B21B6; }
.aksi-default { background: var(--bg); color: var(--muted); }
</style>

<!-- PAGE HEADER -->
<div class="page-head">
    <div>
        <h2>Manajemen Pengguna</h2>
        <p>Kelola akun admin dan ahli gizi yang mengakses sistem</p>
    </div>
    <button class="btn btn-primary"
            onclick="document.getElementById('modal-tambah').style.display='flex'">
        + Tambah Pengguna
    </button>
</div>

<!-- STAT CARDS -->
<div class="stat-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:22px">
    <div class="stat-card">
        <div class="label">Total Pengguna</div>
        <div class="value"><?= count($users) ?></div>
        <div class="sub">Akun aktif dalam sistem</div>
    </div>
    <div class="stat-card blue">
        <div class="label">Administrator</div>
        <div class="value"><?= $totalAdmin ?></div>
        <div class="sub">Akses penuh ke seluruh fitur</div>
    </div>
    <div class="stat-card green">
        <div class="label">Ahli Gizi</div>
        <div class="value"><?= $totalGizi ?></div>
        <div class="sub">Total <?= $totalHitung ?> perhitungan dijalankan</div>
    </div>
</div>

<!-- TABS -->
<div style="border-bottom:1px solid var(--border);margin-bottom:20px;display:flex">
    <button class="tab-btn active" onclick="switchTab('pengguna',this)">Daftar Pengguna</button>
    <button class="tab-btn"        onclick="switchTab('log',this)">Log Aktivitas</button>
</div>

<!-- ======================== TAB: PENGGUNA ======================== -->
<div id="tab-pengguna">
<div class="card">
    <div class="tbl-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Pengguna</th>
                    <th>Role</th>
                    <th>Total Hitung</th>
                    <th>Login Terakhir</th>
                    <th>Terdaftar</th>
                    <th style="width:160px">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $i => $u): ?>
                <tr>
                    <td style="color:var(--muted)"><?= $i+1 ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px">
                            <div class="avatar <?= $u['role']==='admin' ? 'avatar-admin' : 'avatar-gizi' ?>">
                                <?= strtoupper(substr($u['nama'],0,1)) ?>
                            </div>
                            <div>
                                <div style="font-weight:600;font-size:13px">
                                    <?= htmlspecialchars($u['nama']) ?>
                                    <?php if ($u['id'] == $currentUserId): ?>
                                        <span style="font-size:10px;background:#EDE9FE;color:#5B21B6;
                                            padding:1px 7px;border-radius:99px;margin-left:4px">Anda</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:11px;color:var(--muted)">
                                    <?= htmlspecialchars($u['email']) ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <?php if ($u['role'] === 'admin'): ?>
                            <span class="badge" style="background:#EDE9FE;color:#5B21B6">Administrator</span>
                        <?php else: ?>
                            <span class="badge badge-green">Ahli Gizi</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div style="display:flex;align-items:center;gap:6px">
                            <strong><?= $u['total_hitung'] ?></strong>
                            <span style="font-size:11px;color:var(--muted)">perhitungan</span>
                        </div>
                    </td>
                    <td style="font-size:12px;color:var(--muted)">
                        <?= $u['last_login']
                            ? date('d M Y, H:i', strtotime($u['last_login']))
                            : '<em>Belum pernah login</em>' ?>
                    </td>
                    <td style="font-size:12px;color:var(--muted)">
                        <?= date('d M Y', strtotime($u['created_at'])) ?>
                    </td>
                    <td>
                        <div style="display:flex;gap:5px;flex-wrap:wrap">
                            <!-- Edit -->
                            <button class="btn btn-outline btn-sm"
                                    onclick="bukaEdit(<?= htmlspecialchars(json_encode([
                                        'id'    => $u['id'],
                                        'nama'  => $u['nama'],
                                        'email' => $u['email'],
                                        'role'  => $u['role'],
                                    ])) ?>)">
                                ✎ Edit
                            </button>
                            <!-- Reset Password -->
                            <button class="btn btn-outline btn-sm"
                                    style="color:var(--amber);border-color:var(--amber)"
                                    onclick="bukaReset(<?= $u['id'] ?>, '<?= htmlspecialchars($u['nama']) ?>')">
                                🔑
                            </button>
                            <!-- Hapus (tidak bisa hapus diri sendiri) -->
                            <?php if ($u['id'] != $currentUserId): ?>
                                <form method="POST"
                                      onsubmit="return confirm('Hapus pengguna \'<?= htmlspecialchars($u['nama']) ?>\'?\nSemua log aktivitasnya akan ikut terhapus.')">
                                    <input type="hidden" name="action" value="hapus">
                                    <input type="hidden" name="id"     value="<?= $u['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">✕</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Info hak akses -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:16px">
    <div class="card">
        <div class="card-header"><h3>Hak Akses: Administrator</h3></div>
        <div class="card-body" style="padding:14px 18px">
            <?php foreach ([
                ['✓','Kelola semua data menu, gizi & kuesioner'],
                ['✓','Jalankan & simpan perhitungan Fuzzy'],
                ['✓','Lihat semua hasil & rekomendasi'],
                ['✓','Manajemen pengguna (tambah/edit/hapus)'],
                ['✓','Lihat log aktivitas seluruh sistem'],
            ] as [$ico,$txt]): ?>
            <div style="display:flex;gap:8px;padding:5px 0;font-size:13px;
                        border-bottom:1px solid var(--border)">
                <span style="color:var(--green);font-weight:700"><?= $ico ?></span>
                <span><?= $txt ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Hak Akses: Ahli Gizi</h3></div>
        <div class="card-body" style="padding:14px 18px">
            <?php foreach ([
                ['✓','Kelola data menu, gizi & kuesioner'],
                ['✓','Jalankan & simpan perhitungan Fuzzy'],
                ['✓','Lihat semua hasil & rekomendasi'],
                ['✗','Manajemen pengguna'],
                ['✗','Lihat log aktivitas sistem'],
            ] as [$ico,$txt]):
                $ok = $ico === '✓';
            ?>
            <div style="display:flex;gap:8px;padding:5px 0;font-size:13px;
                        border-bottom:1px solid var(--border)">
                <span style="color:<?= $ok ? 'var(--green)' : 'var(--red)' ?>;font-weight:700"><?= $ico ?></span>
                <span style="color:<?= $ok ? 'var(--text)' : 'var(--muted)' ?>"><?= $txt ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
</div><!-- /tab-pengguna -->


<!-- ======================== TAB: LOG AKTIVITAS ======================== -->
<div id="tab-log" style="display:none">
<div class="card">
    <div class="card-header">
        <h3>Log Aktivitas Sistem</h3>
        <span style="font-size:12px;color:var(--muted)">15 aktivitas terbaru</span>
    </div>
    <div class="tbl-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                    <th>Keterangan</th>
                    <th>IP Address</th>
                    <th>Waktu</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logAktivitas)): ?>
                <tr><td colspan="6" class="text-center text-muted" style="padding:32px">
                    Belum ada log aktivitas.
                </td></tr>
            <?php endif; ?>
            <?php foreach ($logAktivitas as $i => $log):
                $aksiCls = match($log['aksi']) {
                    'login'        => 'aksi-login',
                    'hitung_fuzzy' => 'aksi-hitung',
                    'tambah_menu'  => 'aksi-tambah',
                    default        => 'aksi-default',
                };
                $aksiLabel = match($log['aksi']) {
                    'login'        => 'Login',
                    'hitung_fuzzy' => 'Hitung Fuzzy',
                    'tambah_menu'  => 'Tambah Menu',
                    default        => ucfirst(str_replace('_',' ',$log['aksi'])),
                };
            ?>
                <tr>
                    <td style="color:var(--muted)"><?= $i+1 ?></td>
                    <td>
                        <?php if ($log['user_nama']): ?>
                        <div style="display:flex;align-items:center;gap:8px">
                            <div class="avatar <?= $log['user_role']==='admin'?'avatar-admin':'avatar-gizi' ?>"
                                 style="width:28px;height:28px;font-size:11px">
                                <?= strtoupper(substr($log['user_nama'],0,1)) ?>
                            </div>
                            <div>
                                <div style="font-size:12px;font-weight:600"><?= htmlspecialchars($log['user_nama']) ?></div>
                                <div style="font-size:10px;color:var(--muted)"><?= ucfirst(str_replace('_',' ',$log['user_role'])) ?></div>
                            </div>
                        </div>
                        <?php else: ?>
                            <span style="color:var(--muted);font-size:12px">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="aksi-chip <?= $aksiCls ?>"><?= $aksiLabel ?></span>
                    </td>
                    <td style="font-size:12px;color:var(--muted);max-width:260px">
                        <?= htmlspecialchars($log['keterangan'] ?? '—') ?>
                    </td>
                    <td style="font-size:12px;color:var(--muted);font-family:monospace">
                        <?= htmlspecialchars($log['ip_address'] ?? '—') ?>
                    </td>
                    <td style="font-size:12px;color:var(--muted);white-space:nowrap">
                        <?= date('d M Y, H:i', strtotime($log['created_at'])) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div><!-- /tab-log -->


<!-- ============================================================ -->
<!--  MODAL: Tambah Pengguna                                      -->
<!-- ============================================================ -->
<div id="modal-tambah" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
     z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:16px;width:500px;max-width:96vw;
                max-height:92vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.2)">

        <div style="padding:20px 24px;border-bottom:1px solid var(--border);
                    display:flex;justify-content:space-between;align-items:center;
                    position:sticky;top:0;background:#fff;z-index:10">
            <h3 style="font-size:16px;font-weight:600">Tambah Pengguna Baru</h3>
            <button onclick="tutupSemua()"
                    style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--muted)">✕</button>
        </div>

        <form method="POST" style="padding:22px 24px" autocomplete="off">
            <input type="hidden" name="action" value="tambah">

            <div class="form-group">
                <label>Nama Lengkap <span style="color:var(--red)">*</span></label>
                <input type="text" name="nama" class="form-control"
                       placeholder="cth. Dr. Sari Dewi" required autocomplete="off">
            </div>

            <div class="form-group">
                <label>Alamat Email <span style="color:var(--red)">*</span></label>
                <input type="email" name="email" class="form-control"
                       placeholder="cth. sari.dewi@spk.id" required autocomplete="off">
            </div>

            <div class="form-group">
                <label>Role <span style="color:var(--red)">*</span></label>
                <select name="role" class="form-control" required>
                    <option value="ahli_gizi">Ahli Gizi</option>
                    <option value="admin">Administrator</option>
                </select>
                <div style="font-size:11px;color:var(--muted);margin-top:4px">
                    Administrator memiliki akses penuh termasuk manajemen pengguna.
                </div>
            </div>

            <div class="form-group">
                <label>Password <span style="color:var(--red)">*</span></label>
                <div style="position:relative">
                    <input type="password" name="password" id="pw-tambah" class="form-control"
                           placeholder="Min. 8 karakter" required
                           oninput="cekKekuatan(this,'str-tambah','req-tambah')"
                           style="padding-right:40px" autocomplete="new-password">
                    <button type="button"
                            onclick="togglePw('pw-tambah',this)"
                            style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                   background:none;border:none;cursor:pointer;color:var(--muted);font-size:14px">
                        👁
                    </button>
                </div>
                <div class="strength-bar" id="str-tambah" style="width:0%;background:var(--red)"></div>
                <div id="req-tambah">
                    <div class="pw-req" id="req-len-tambah">✗ Minimal 8 karakter</div>
                    <div class="pw-req" id="req-num-tambah">✗ Mengandung angka</div>
                    <div class="pw-req" id="req-mix-tambah">✗ Huruf besar & kecil</div>
                </div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
                <button type="button" class="btn btn-outline" onclick="tutupSemua()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
            </div>
        </form>
    </div>
</div>


<!-- ============================================================ -->
<!--  MODAL: Edit Pengguna                                        -->
<!-- ============================================================ -->
<div id="modal-edit" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
     z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:16px;width:500px;max-width:96vw;
                max-height:92vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.2)">

        <div style="padding:20px 24px;border-bottom:1px solid var(--border);
                    display:flex;justify-content:space-between;align-items:center;
                    position:sticky;top:0;background:#fff;z-index:10">
            <h3 style="font-size:16px;font-weight:600">Edit Pengguna</h3>
            <button onclick="tutupSemua()"
                    style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--muted)">✕</button>
        </div>

        <form method="POST" style="padding:22px 24px" autocomplete="off">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id"     id="edit-id">

            <div class="form-group">
                <label>Nama Lengkap <span style="color:var(--red)">*</span></label>
                <input type="text" name="nama" id="edit-nama" class="form-control" required>
            </div>

            <div class="form-group">
                <label>Alamat Email <span style="color:var(--red)">*</span></label>
                <input type="email" name="email" id="edit-email" class="form-control" required>
            </div>

            <div class="form-group" id="wrap-edit-role">
                <label>Role <span style="color:var(--red)">*</span></label>
                <select name="role" id="edit-role" class="form-control">
                    <option value="ahli_gizi">Ahli Gizi</option>
                    <option value="admin">Administrator</option>
                </select>
            </div>

            <div style="background:var(--bg);border-radius:8px;padding:12px;margin-bottom:14px">
                <div style="font-size:12px;font-weight:600;color:var(--muted);margin-bottom:8px">
                    GANTI PASSWORD
                    <span style="font-weight:400;color:var(--muted)">(kosongkan jika tidak ingin mengubah)</span>
                </div>
                <div style="position:relative">
                    <input type="password" name="password" id="pw-edit" class="form-control"
                           placeholder="Password baru (opsional)"
                           oninput="cekKekuatan(this,'str-edit','req-edit')"
                           style="padding-right:40px" autocomplete="new-password">
                    <button type="button"
                            onclick="togglePw('pw-edit',this)"
                            style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                   background:none;border:none;cursor:pointer;color:var(--muted);font-size:14px">
                        👁
                    </button>
                </div>
                <div class="strength-bar" id="str-edit" style="width:0%;background:transparent;margin-top:5px"></div>
                <div id="req-edit" style="display:none">
                    <div class="pw-req" id="req-len-edit">✗ Minimal 8 karakter</div>
                    <div class="pw-req" id="req-num-edit">✗ Mengandung angka</div>
                    <div class="pw-req" id="req-mix-edit">✗ Huruf besar & kecil</div>
                </div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-outline" onclick="tutupSemua()">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>


<!-- ============================================================ -->
<!--  MODAL: Reset Password                                       -->
<!-- ============================================================ -->
<div id="modal-reset" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
     z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:16px;width:420px;max-width:96vw;
                box-shadow:0 20px 60px rgba(0,0,0,.2)">

        <div style="padding:20px 24px;border-bottom:1px solid var(--border);
                    display:flex;justify-content:space-between;align-items:center">
            <h3 style="font-size:16px;font-weight:600">🔑 Reset Password</h3>
            <button onclick="tutupSemua()"
                    style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--muted)">✕</button>
        </div>

        <form method="POST" style="padding:22px 24px">
            <input type="hidden" name="action"       value="reset_password">
            <input type="hidden" name="id"            id="reset-id">

            <div style="background:var(--amber-lt);border:1px solid #FDE68A;border-radius:8px;
                        padding:10px 14px;font-size:12px;color:#92400E;margin-bottom:16px">
                ⚠ Reset password untuk: <strong id="reset-nama"></strong>
            </div>

            <div class="form-group">
                <label>Password Baru <span style="color:var(--red)">*</span></label>
                <div style="position:relative">
                    <input type="password" name="new_password" id="pw-reset" class="form-control"
                           placeholder="Min. 8 karakter" required
                           oninput="cekKekuatan(this,'str-reset','req-reset')"
                           style="padding-right:40px">
                    <button type="button"
                            onclick="togglePw('pw-reset',this)"
                            style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                   background:none;border:none;cursor:pointer;color:var(--muted);font-size:14px">
                        👁
                    </button>
                </div>
                <div class="strength-bar" id="str-reset" style="width:0%;background:var(--red)"></div>
                <div id="req-reset">
                    <div class="pw-req" id="req-len-reset">✗ Minimal 8 karakter</div>
                    <div class="pw-req" id="req-num-reset">✗ Mengandung angka</div>
                    <div class="pw-req" id="req-mix-reset">✗ Huruf besar & kecil</div>
                </div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:4px">
                <button type="button" class="btn btn-outline" onclick="tutupSemua()">Batal</button>
                <button type="submit" class="btn btn-primary"
                        style="background:var(--amber);border-color:var(--amber)">
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>


<!-- ============================================================ -->
<!--  JAVASCRIPT                                                  -->
<!-- ============================================================ -->
<script>
// ── Tab switching
function switchTab(tab, btn) {
    document.getElementById('tab-pengguna').style.display = tab === 'pengguna' ? 'block' : 'none';
    document.getElementById('tab-log').style.display      = tab === 'log'      ? 'block' : 'none';
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}

// ── Buka modal edit
function bukaEdit(data) {
    document.getElementById('edit-id').value    = data.id;
    document.getElementById('edit-nama').value  = data.nama;
    document.getElementById('edit-email').value = data.email;
    document.getElementById('edit-role').value  = data.role;

    // Kalau edit diri sendiri, sembunyikan pilihan role
    const isSelf = data.id == <?= $currentUserId ?>;
    document.getElementById('wrap-edit-role').style.display = isSelf ? 'none' : 'block';

    // Reset password field
    document.getElementById('pw-edit').value = '';
    document.getElementById('str-edit').style.width = '0';
    document.getElementById('req-edit').style.display = 'none';

    document.getElementById('modal-edit').style.display = 'flex';
}

// ── Buka modal reset password
function bukaReset(id, nama) {
    document.getElementById('reset-id').value   = id;
    document.getElementById('reset-nama').textContent = nama;
    document.getElementById('pw-reset').value   = '';
    document.getElementById('str-reset').style.width = '0';
    document.getElementById('modal-reset').style.display = 'flex';
}

// ── Tutup semua modal
function tutupSemua() {
    ['modal-tambah','modal-edit','modal-reset'].forEach(id => {
        document.getElementById(id).style.display = 'none';
    });
}

// ── Toggle show/hide password
function togglePw(inputId, btn) {
    const inp = document.getElementById(inputId);
    inp.type  = inp.type === 'password' ? 'text' : 'password';
    btn.textContent = inp.type === 'password' ? '👁' : '🙈';
}

// ── Cek kekuatan password & tampilkan requirement
function cekKekuatan(input, barId, reqId) {
    const pw  = input.value;
    const bar = document.getElementById(barId);
    const req = document.getElementById(reqId);
    req.style.display = pw.length > 0 ? 'block' : 'none';

    const hasLen = pw.length >= 8;
    const hasNum = /\d/.test(pw);
    const hasMix = /[a-z]/.test(pw) && /[A-Z]/.test(pw);

    setReq('req-len-' + reqId.replace('req-',''), hasLen);
    setReq('req-num-' + reqId.replace('req-',''), hasNum);
    setReq('req-mix-' + reqId.replace('req-',''), hasMix);

    const score = [hasLen, hasNum, hasMix].filter(Boolean).length;
    const colors = ['', '#DC2626', '#D97706', '#1B6B3A'];
    const widths = ['0%', '33%', '66%', '100%'];
    bar.style.width      = widths[score];
    bar.style.background = colors[score];
}

function setReq(id, ok) {
    const el = document.getElementById(id);
    if (!el) return;
    el.className = 'pw-req' + (ok ? ' ok' : '');
    el.textContent = (ok ? '✓' : '✗') + ' ' + el.textContent.substring(2);
}

// ── ESC untuk tutup modal
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') tutupSemua();
});
</script>

</div></main></div>
</body></html>
