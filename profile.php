<?php
// ============================================================
//  profile.php — Edit Profil & Ganti Password Sendiri
// ============================================================
require_once 'config.php';
requireLogin();
$db   = getDB();
$user = currentUser();
$uid  = (int)$user['id'];

// ── Ambil data lengkap user dari DB
$stmt = $db->prepare("
    SELECT u.*,
           COUNT(DISTINCT hf.id) AS total_hitung,
           COUNT(DISTINCT la.id) AS total_login,
           MAX(CASE WHEN la.aksi='login' THEN la.created_at END) AS last_login,
           MIN(u.created_at) AS tgl_daftar
    FROM users u
    LEFT JOIN hasil_fuzzy   hf ON hf.dihitung_oleh = u.id
    LEFT JOIN log_aktivitas la ON la.user_id = u.id
    WHERE u.id = ?
    GROUP BY u.id
");
$stmt->execute([$uid]);
$userData = $stmt->fetch();

// ── Aktivitas terakhir
$aktivitasList = $db->prepare("
    SELECT aksi, keterangan, ip_address, created_at
    FROM log_aktivitas
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 10
");
$aktivitasList->execute([$uid]);
$aktivitasList = $aktivitasList->fetchAll();

// ── Statistik kontribusi
$kontribusi = $db->prepare("
    SELECT
        COUNT(DISTINCT hf.id)      AS total_evaluasi,
        COUNT(DISTINCT hf.periode) AS total_periode,
        SUM(hf.status_menu = 'Direkomendasikan') AS total_rekomen,
        SUM(hf.status_menu = 'Ditolak')          AS total_ditolak,
        ROUND(AVG(hf.nilai_kelayakan), 1)        AS avg_nilai
    FROM hasil_fuzzy hf
    WHERE hf.dihitung_oleh = ?
");
$kontribusi->execute([$uid]);
$kontribusi = $kontribusi->fetch();

// ============================================================
//  HANDLE POST
// ============================================================
$errors   = [];
$success  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Update profil
    if ($action === 'update_profil') {
        $nama  = trim($_POST['nama']);
        $email = trim($_POST['email']);

        if (!$nama)  $errors[] = 'Nama tidak boleh kosong.';
        if (!$email) $errors[] = 'Email tidak boleh kosong.';
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL))
            $errors[] = 'Format email tidak valid.';

        // Cek duplikat email
        if (!$errors) {
            $cek = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $cek->execute([$email, $uid]);
            if ($cek->fetch()) $errors[] = 'Email sudah digunakan akun lain.';
        }

        if (!$errors) {
            $db->prepare("UPDATE users SET nama=?, email=? WHERE id=?")
               ->execute([$nama, $email, $uid]);

            // Update session
            $_SESSION['user']['nama']  = $nama;
            $_SESSION['user']['email'] = $email;

            setFlash('success', 'Profil berhasil diperbarui.');
            header('Location: profile.php'); exit;
        }
    }

    // ── Ganti password
    if ($action === 'ganti_password') {
        $pwLama  = $_POST['password_lama'];
        $pwBaru  = $_POST['password_baru'];
        $pwKonfirm = $_POST['password_konfirmasi'];

        if (!$pwLama)    $errors[] = 'Password lama wajib diisi.';
        if (!$pwBaru)    $errors[] = 'Password baru wajib diisi.';
        if (strlen($pwBaru) < 8) $errors[] = 'Password baru minimal 8 karakter.';
        if ($pwBaru !== $pwKonfirm) $errors[] = 'Konfirmasi password tidak cocok.';

        if (!$errors) {
            // Verifikasi password lama
            $cek = $db->prepare("SELECT password FROM users WHERE id=?");
            $cek->execute([$uid]);
            $hash = $cek->fetchColumn();

            if (!password_verify($pwLama, $hash)) {
                $errors[] = 'Password lama salah. Silakan coba lagi.';
            } else {
                $db->prepare("UPDATE users SET password=? WHERE id=?")
                   ->execute([password_hash($pwBaru, PASSWORD_BCRYPT), $uid]);

                // Log
                $db->prepare("
                    INSERT INTO log_aktivitas (user_id, aksi, keterangan, ip_address)
                    VALUES (?, 'ganti_password', 'Password berhasil diubah', ?)
                ")->execute([$uid, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);

                setFlash('success', 'Password berhasil diubah. Gunakan password baru untuk login berikutnya.');
                header('Location: profile.php'); exit;
            }
        }
    }
}

$pageTitle  = 'Profil Saya';
$activePage = 'profile';
require_once 'layout.php';
?>

<style>
.avatar-lg {
    width: 72px; height: 72px; border-radius: 50%;
    background: linear-gradient(135deg, var(--green), var(--green-md));
    display: flex; align-items: center; justify-content: center;
    font-size: 28px; font-weight: 700; color: #fff; flex-shrink: 0;
}
.pw-req { font-size: 11px; color: var(--muted); display: flex; align-items: center; gap: 5px; margin-top: 4px; }
.pw-req.ok { color: var(--green); }
.strength-bar { height: 4px; border-radius: 99px; transition: .3s; margin-top: 6px; }
.aksi-chip { display:inline-block;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:600; }
.contrib-box { background:var(--bg);border-radius:10px;padding:14px;text-align:center; }
.contrib-val { font-size:22px;font-weight:700; }
.contrib-lbl { font-size:11px;color:var(--muted);margin-top:3px; }
</style>

<div class="page-head">
    <div>
        <h2>Profil Saya</h2>
        <p>Kelola informasi akun dan keamanan login</p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <?php if (count($errors) === 1): ?>
            <?= htmlspecialchars($errors[0]) ?>
        <?php else: ?>
            <ul style="margin:0 0 0 16px">
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:320px 1fr;gap:18px;align-items:start">

<!-- ═══ PANEL KIRI ═══ -->
<div style="display:flex;flex-direction:column;gap:14px">

    <!-- Kartu identitas -->
    <div class="card">
        <div class="card-body" style="text-align:center;padding:24px 20px">
            <div class="avatar-lg" style="margin:0 auto 14px">
                <?= strtoupper(substr($userData['nama'], 0, 1)) ?>
            </div>
            <h3 style="font-size:16px;font-weight:700;margin-bottom:4px">
                <?= htmlspecialchars($userData['nama']) ?>
            </h3>
            <div style="font-size:12px;color:var(--muted);margin-bottom:8px">
                <?= htmlspecialchars($userData['email']) ?>
            </div>
            <?php if ($userData['role'] === 'admin'): ?>
                <span class="badge" style="background:#EDE9FE;color:#5B21B6">Administrator</span>
            <?php else: ?>
                <span class="badge badge-green">Ahli Gizi</span>
            <?php endif; ?>

            <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);
                        display:grid;grid-template-columns:1fr 1fr;gap:10px;text-align:left">
                <div>
                    <div style="font-size:10px;color:var(--muted);font-weight:600;text-transform:uppercase;
                                letter-spacing:.05em">Terdaftar</div>
                    <div style="font-size:12px;font-weight:600;margin-top:2px">
                        <?= date('d M Y', strtotime($userData['created_at'])) ?>
                    </div>
                </div>
                <div>
                    <div style="font-size:10px;color:var(--muted);font-weight:600;text-transform:uppercase;
                                letter-spacing:.05em">Login Terakhir</div>
                    <div style="font-size:12px;font-weight:600;margin-top:2px">
                        <?= $userData['last_login']
                            ? date('d M Y', strtotime($userData['last_login']))
                            : '—' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistik kontribusi -->
    <div class="card">
        <div class="card-header"><h3>📊 Kontribusi Saya</h3></div>
        <div class="card-body" style="padding:14px">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">
                <div class="contrib-box">
                    <div class="contrib-val" style="color:var(--blue)">
                        <?= $kontribusi['total_evaluasi'] ?? 0 ?>
                    </div>
                    <div class="contrib-lbl">Total Evaluasi</div>
                </div>
                <div class="contrib-box">
                    <div class="contrib-val" style="color:var(--green)">
                        <?= $kontribusi['total_rekomen'] ?? 0 ?>
                    </div>
                    <div class="contrib-lbl">Direkomendasikan</div>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="contrib-box">
                    <div class="contrib-val" style="color:var(--amber)">
                        <?= $kontribusi['total_periode'] ?? 0 ?>
                    </div>
                    <div class="contrib-lbl">Periode Dievaluasi</div>
                </div>
                <div class="contrib-box">
                    <div class="contrib-val" style="color:var(--green)">
                        <?= $kontribusi['avg_nilai'] ?? '—' ?>%
                    </div>
                    <div class="contrib-lbl">Rata-rata Nilai</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Aktivitas terakhir -->
    <div class="card">
        <div class="card-header"><h3>🕐 Aktivitas Terakhir</h3></div>
        <div class="card-body" style="padding:0">
            <?php if (empty($aktivitasList)): ?>
                <p style="text-align:center;color:var(--muted);padding:20px;font-size:13px">Belum ada aktivitas.</p>
            <?php else: ?>
                <?php foreach ($aktivitasList as $i => $akt):
                    $aksiCls = match($akt['aksi']) {
                        'login'           => ['bg'=>'var(--blue-lt)',  'color'=>'var(--blue)'],
                        'hitung_fuzzy'    => ['bg'=>'var(--green-lt)', 'color'=>'var(--green)'],
                        'ganti_password'  => ['bg'=>'var(--amber-lt)', 'color'=>'var(--amber)'],
                        default           => ['bg'=>'var(--bg)',       'color'=>'var(--muted)'],
                    };
                    $aksiLabel = match($akt['aksi']) {
                        'login'          => 'Login',
                        'hitung_fuzzy'   => 'Hitung Fuzzy',
                        'tambah_menu'    => 'Tambah Menu',
                        'ganti_password' => 'Ganti Password',
                        default          => ucfirst(str_replace('_',' ',$akt['aksi'])),
                    };
                ?>
                <div style="display:flex;align-items:flex-start;gap:10px;padding:10px 14px;
                    <?= $i < count($aktivitasList)-1 ? 'border-bottom:1px solid var(--border)' : '' ?>">
                    <span class="aksi-chip" style="background:<?= $aksiCls['bg'] ?>;color:<?= $aksiCls['color'] ?>;
                        white-space:nowrap;margin-top:1px"><?= $aksiLabel ?></span>
                    <div style="flex:1;min-width:0">
                        <?php if ($akt['keterangan']): ?>
                            <div style="font-size:11px;color:var(--muted);white-space:nowrap;
                                overflow:hidden;text-overflow:ellipsis">
                                <?= htmlspecialchars($akt['keterangan']) ?>
                            </div>
                        <?php endif; ?>
                        <div style="font-size:10px;color:var(--muted);margin-top:2px">
                            <?= date('d M Y, H:i', strtotime($akt['created_at'])) ?>
                            · <?= htmlspecialchars($akt['ip_address'] ?? '') ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

</div><!-- /panel kiri -->

<!-- ═══ PANEL KANAN ═══ -->
<div style="display:flex;flex-direction:column;gap:14px">

    <!-- Form edit profil -->
    <div class="card">
        <div class="card-header">
            <h3>✏ Edit Informasi Profil</h3>
        </div>
        <div class="card-body">
            <form method="POST" autocomplete="off">
                <input type="hidden" name="action" value="update_profil">

                <div class="form-row cols-2">
                    <div class="form-group">
                        <label>Nama Lengkap <span style="color:var(--red)">*</span></label>
                        <input type="text" name="nama" class="form-control"
                               value="<?= htmlspecialchars($userData['nama']) ?>"
                               required placeholder="Nama lengkap Anda">
                    </div>
                    <div class="form-group">
                        <label>Alamat Email <span style="color:var(--red)">*</span></label>
                        <input type="email" name="email" class="form-control"
                               value="<?= htmlspecialchars($userData['email']) ?>"
                               required placeholder="email@domain.com">
                    </div>
                </div>

                <div class="form-group">
                    <label>Role</label>
                    <input type="text" class="form-control" disabled
                           value="<?= $userData['role'] === 'admin' ? 'Administrator' : 'Ahli Gizi' ?>"
                           style="background:var(--bg);color:var(--muted)">
                    <div style="font-size:11px;color:var(--muted);margin-top:4px">
                        Role tidak dapat diubah sendiri. Hubungi Administrator jika perlu perubahan.
                    </div>
                </div>

                <div style="display:flex;justify-content:flex-end;margin-top:4px">
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Form ganti password -->
    <div class="card">
        <div class="card-header">
            <h3>🔑 Ganti Password</h3>
        </div>
        <div class="card-body">
            <form method="POST" autocomplete="off">
                <input type="hidden" name="action" value="ganti_password">

                <div class="form-group">
                    <label>Password Lama <span style="color:var(--red)">*</span></label>
                    <div style="position:relative">
                        <input type="password" name="password_lama" id="pw-lama"
                               class="form-control" required
                               placeholder="Masukkan password saat ini"
                               style="padding-right:40px" autocomplete="current-password">
                        <button type="button" onclick="togglePw('pw-lama',this)"
                                style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                       background:none;border:none;cursor:pointer;color:var(--muted)">👁</button>
                    </div>
                </div>

                <hr style="border:none;border-top:1px solid var(--border);margin-bottom:14px">

                <div class="form-row cols-2">
                    <div class="form-group">
                        <label>Password Baru <span style="color:var(--red)">*</span></label>
                        <div style="position:relative">
                            <input type="password" name="password_baru" id="pw-baru"
                                   class="form-control" required
                                   placeholder="Min. 8 karakter"
                                   style="padding-right:40px"
                                   oninput="cekKekuatan(this);cekKonfirmasi()"
                                   autocomplete="new-password">
                            <button type="button" onclick="togglePw('pw-baru',this)"
                                    style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                           background:none;border:none;cursor:pointer;color:var(--muted)">👁</button>
                        </div>
                        <div class="strength-bar" id="str-bar" style="width:0;background:var(--red)"></div>
                        <div id="pw-reqs" style="display:none;margin-top:4px">
                            <div class="pw-req" id="req-len">✗ Minimal 8 karakter</div>
                            <div class="pw-req" id="req-num">✗ Mengandung angka</div>
                            <div class="pw-req" id="req-mix">✗ Huruf besar & kecil</div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Password Baru <span style="color:var(--red)">*</span></label>
                        <div style="position:relative">
                            <input type="password" name="password_konfirmasi" id="pw-konfirm"
                                   class="form-control" required
                                   placeholder="Ulangi password baru"
                                   style="padding-right:40px"
                                   oninput="cekKonfirmasi()"
                                   autocomplete="new-password">
                            <button type="button" onclick="togglePw('pw-konfirm',this)"
                                    style="position:absolute;right:10px;top:50%;transform:translateY(-50%);
                                           background:none;border:none;cursor:pointer;color:var(--muted)">👁</button>
                        </div>
                        <div id="match-info" style="font-size:11px;margin-top:5px;display:none"></div>
                    </div>
                </div>

                <!-- Tips keamanan -->
                <div style="background:var(--blue-lt);border-radius:8px;padding:10px 14px;
                            font-size:12px;color:var(--blue);margin-bottom:14px">
                    💡 <strong>Tips Password Aman:</strong> Gunakan kombinasi huruf besar, kecil,
                    angka, dan simbol. Hindari tanggal lahir atau nama sendiri.
                </div>

                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" id="btn-simpan-pw" class="btn btn-primary"
                            style="background:var(--amber);border-color:var(--amber)">
                        🔑 Ganti Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Info sesi -->
    <div class="card">
        <div class="card-header"><h3>🛡 Informasi Sesi</h3></div>
        <div class="card-body" style="padding:14px 18px">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <?php foreach ([
                    ['ID Pengguna',     '#' . $uid],
                    ['Role',            $userData['role'] === 'admin' ? 'Administrator' : 'Ahli Gizi'],
                    ['Status Sesi',     'Aktif ✓'],
                    ['IP Saat Ini',     $_SERVER['REMOTE_ADDR'] ?? '—'],
                    ['Browser',         substr($_SERVER['HTTP_USER_AGENT'] ?? '—', 0, 40) . '…'],
                    ['Login Terakhir',  $userData['last_login'] ? date('d M Y, H:i', strtotime($userData['last_login'])) : '—'],
                ] as [$lbl,$val]): ?>
                <div style="background:var(--bg);border-radius:8px;padding:10px 12px">
                    <div style="font-size:10px;color:var(--muted);font-weight:600;text-transform:uppercase;
                                letter-spacing:.05em;margin-bottom:4px"><?= $lbl ?></div>
                    <div style="font-size:12px;font-weight:600;word-break:break-all"><?= htmlspecialchars($val) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--border);
                        display:flex;justify-content:flex-end">
                <a href="logout.php"
                   onclick="return confirm('Keluar dari sistem sekarang?')"
                   class="btn btn-danger btn-sm">
                    ↩ Keluar dari Sistem
                </a>
            </div>
        </div>
    </div>

</div><!-- /panel kanan -->
</div><!-- /grid -->

<script>
function togglePw(id, btn) {
    const inp = document.getElementById(id);
    inp.type  = inp.type === 'password' ? 'text' : 'password';
    btn.textContent = inp.type === 'password' ? '👁' : '🙈';
}

function cekKekuatan(input) {
    const pw   = input.value;
    const reqs = document.getElementById('pw-reqs');
    const bar  = document.getElementById('str-bar');
    reqs.style.display = pw.length > 0 ? 'block' : 'none';

    const hasLen = pw.length >= 8;
    const hasNum = /\d/.test(pw);
    const hasMix = /[a-z]/.test(pw) && /[A-Z]/.test(pw);

    updateReq('req-len', hasLen, 'Minimal 8 karakter');
    updateReq('req-num', hasNum, 'Mengandung angka');
    updateReq('req-mix', hasMix, 'Huruf besar & kecil');

    const score = [hasLen, hasNum, hasMix].filter(Boolean).length;
    const clrs  = ['', '#DC2626', '#D97706', '#1B6B3A'];
    const widths = ['0%', '33%', '66%', '100%'];
    bar.style.width      = widths[score];
    bar.style.background = clrs[score];
}

function updateReq(id, ok, text) {
    const el = document.getElementById(id);
    if (!el) return;
    el.className    = 'pw-req' + (ok ? ' ok' : '');
    el.textContent  = (ok ? '✓' : '✗') + ' ' + text;
}

function cekKonfirmasi() {
    const baru    = document.getElementById('pw-baru').value;
    const konfirm = document.getElementById('pw-konfirm').value;
    const info    = document.getElementById('match-info');

    if (!konfirm) { info.style.display = 'none'; return; }

    info.style.display = 'block';
    if (baru === konfirm) {
        info.style.color   = 'var(--green)';
        info.textContent   = '✓ Password cocok';
    } else {
        info.style.color   = 'var(--red)';
        info.textContent   = '✗ Password tidak cocok';
    }
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('input[type=password], input[type=text]')
                .forEach(i => i.blur());
    }
});
</script>

</div></main></div>
</body></html>
