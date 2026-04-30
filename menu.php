<?php
// ============================================================
//  menu.php — Daftar & Tambah Menu
// ============================================================
require_once 'config.php';
requireLogin();
$db = getDB();

// ── Tambah menu (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah') {
    $stmt = $db->prepare("
        INSERT INTO menu (institusi_id, kategori_id, nama_menu, deskripsi, berat_porsi_gr)
        VALUES (?,?,?,?,?)
    ");
    $stmt->execute([
        (int)$_POST['institusi_id'],
        (int)$_POST['kategori_id'],
        trim($_POST['nama_menu']),
        trim($_POST['deskripsi']),
        (float)$_POST['berat_porsi_gr'],
    ]);
    setFlash('success', 'Menu "'.htmlspecialchars($_POST['nama_menu']).'" berhasil ditambahkan.');
    header('Location: menu.php');
    exit;
}

// ── Nonaktifkan menu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'nonaktif') {
    $db->prepare("UPDATE menu SET aktif=0 WHERE id=?")->execute([(int)$_POST['id']]);
    setFlash('success', 'Menu berhasil dinonaktifkan.');
    header('Location: menu.php');
    exit;
}

// ── Filter
$filter = $_GET['status'] ?? 'semua';
$search = trim($_GET['q'] ?? '');

$sql = "
  SELECT m.*, k.nama AS kategori, i.nama AS institusi,
         hf.nilai_kelayakan, hf.status_menu, hf.periode AS periode_terakhir,
         hf.input_hedonik, hf.input_gizi
  FROM menu m
  JOIN kategori_menu k ON k.id = m.kategori_id
  JOIN institusi     i ON i.id = m.institusi_id
  LEFT JOIN hasil_fuzzy hf ON hf.menu_id = m.id
    AND hf.dihitung_pada = (
      SELECT MAX(dihitung_pada) FROM hasil_fuzzy WHERE menu_id = m.id
    )
  WHERE m.aktif = 1
";
$params = [];
if ($search) {
    $sql .= " AND m.nama_menu LIKE ?";
    $params[] = "%$search%";
}
if ($filter !== 'semua') {
    $sql .= " AND hf.status_menu = ?";
    $params[] = $filter;
}
$sql .= " ORDER BY m.id";

$menus = $db->prepare($sql);
$menus->execute($params);
$menus = $menus->fetchAll();

$institusiList = $db->query("SELECT id,nama FROM institusi ORDER BY nama")->fetchAll();
$kategoriList  = $db->query("SELECT id,nama FROM kategori_menu ORDER BY nama")->fetchAll();

$pageTitle  = 'Data Menu';
$activePage = 'menu';
require_once 'layout.php';

function statusBadge(?string $s): string {
    if (!$s) return "<span class='badge badge-gray'>Belum Dievaluasi</span>";
    $map = ['Direkomendasikan'=>'green','Dipertimbangkan'=>'amber','Ditolak'=>'red'];
    return "<span class='badge badge-".($map[$s]??'gray')."'>{$s}</span>";
}
?>

<div class="page-head">
  <div>
    <h2>Data Menu</h2>
    <p>Kelola daftar menu pada program makan bergizi</p>
  </div>
  <button class="btn btn-primary" onclick="document.getElementById('modal-tambah').style.display='flex'">
    + Tambah Menu
  </button>
</div>

<!-- Filter bar -->
<div style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap">
  <form method="GET" style="display:flex;gap:8px;flex:1;min-width:280px">
    <input type="text" name="q" class="form-control" placeholder="Cari nama menu…"
           value="<?= htmlspecialchars($search) ?>" style="flex:1;padding:7px 12px">
    <input type="hidden" name="status" value="<?= htmlspecialchars($filter) ?>">
    <button type="submit" class="btn btn-outline">Cari</button>
  </form>
  <div style="display:flex;gap:6px">
    <?php foreach (['semua'=>'Semua','Direkomendasikan'=>'Direkomendasikan',
                    'Dipertimbangkan'=>'Dipertimbangkan','Ditolak'=>'Ditolak'] as $k=>$v): ?>
      <a href="menu.php?status=<?= $k ?>&q=<?= urlencode($search) ?>"
         class="btn btn-outline <?= $filter===$k ? 'btn-active' : '' ?>"
         style="<?= $filter===$k ? 'background:#E8F5EE;color:#1B6B3A;border-color:#1B6B3A' : '' ?>">
        <?= $v ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<!-- Tabel menu -->
<div class="card">
  <div class="tbl-wrap">
    <table>
      <thead><tr>
        <th>#</th>
        <th>Nama Menu</th>
        <th>Kategori</th>
        <th>Institusi</th>
        <th>Skor Hedonik</th>
        <th>Skor Gizi</th>
        <th>Kelayakan</th>
        <th>Status</th>
        <th>Periode Terakhir</th>
        <th></th>
      </tr></thead>
      <tbody>
      <?php if (empty($menus)): ?>
        <tr><td colspan="10" class="text-center text-muted" style="padding:32px">
          Tidak ada menu yang cocok dengan filter.
        </td></tr>
      <?php endif; ?>
      <?php foreach ($menus as $i => $m): ?>
        <tr>
          <td style="color:var(--muted)"><?= $i+1 ?></td>
          <td>
            <strong><?= htmlspecialchars($m['nama_menu']) ?></strong>
            <?php if ($m['deskripsi']): ?>
              <div style="font-size:11px;color:var(--muted);max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= htmlspecialchars($m['deskripsi']) ?>
              </div>
            <?php endif; ?>
          </td>
          <td><span class="badge badge-blue"><?= htmlspecialchars($m['kategori']) ?></span></td>
          <td style="font-size:12px"><?= htmlspecialchars($m['institusi']) ?></td>
          <td>
            <?php if ($m['input_hedonik']): ?>
              <div style="display:flex;align-items:center;gap:5px">
                <span style="font-weight:600"><?= number_format($m['input_hedonik'],2) ?></span>
                <span style="color:var(--muted);font-size:11px">/9</span>
              </div>
            <?php else: ?><span style="color:var(--muted)">—</span><?php endif; ?>
          </td>
          <td>
            <?php if ($m['input_gizi']): ?>
              <span style="font-weight:600"><?= number_format($m['input_gizi'],1) ?></span>%
            <?php else: ?><span style="color:var(--muted)">—</span><?php endif; ?>
          </td>
          <td>
            <?php if ($m['nilai_kelayakan']): ?>
              <div style="display:flex;align-items:center;gap:6px">
                <div style="width:60px;height:6px;background:#F3F4F6;border-radius:99px">
                  <div style="width:<?= min($m['nilai_kelayakan'],100) ?>%;height:100%;
                    background:<?= $m['nilai_kelayakan']>=60?'var(--green)':($m['nilai_kelayakan']>=40?'var(--amber)':'var(--red)') ?>;
                    border-radius:99px"></div>
                </div>
                <span style="font-size:12px;font-weight:700"><?= number_format($m['nilai_kelayakan'],1) ?>%</span>
              </div>
            <?php else: ?><span style="color:var(--muted)">—</span><?php endif; ?>
          </td>
          <td><?= statusBadge($m['status_menu']) ?></td>
          <td style="font-size:12px;color:var(--muted)">
            <?= $m['periode_terakhir'] ? date('d M Y', strtotime($m['periode_terakhir'])) : '—' ?>
          </td>
          <td>
            <div style="display:flex;gap:6px">
              <a href="perhitungan.php?menu_id=<?= $m['id'] ?>" class="btn btn-outline btn-sm">Hitung</a>
              <form method="POST" style="display:inline"
                    onsubmit="return confirm('Nonaktifkan menu ini?')">
                <input type="hidden" name="action" value="nonaktif">
                <input type="hidden" name="id"     value="<?= $m['id'] ?>">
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

<!-- MODAL: Tambah Menu -->
<div id="modal-tambah" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);
  z-index:999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:16px;width:500px;max-width:95vw;max-height:90vh;overflow-y:auto">
    <div style="padding:20px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
      <h3 style="font-size:16px;font-weight:600">Tambah Menu Baru</h3>
      <button onclick="document.getElementById('modal-tambah').style.display='none'"
              style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <form method="POST" style="padding:20px 24px">
      <input type="hidden" name="action" value="tambah">
      <div class="form-group">
        <label>Nama Menu *</label>
        <input type="text" name="nama_menu" class="form-control" placeholder="cth. Ayam Goreng Kremes" required>
      </div>
      <div class="form-row cols-2">
        <div class="form-group">
          <label>Kategori *</label>
          <select name="kategori_id" class="form-control" required>
            <option value="">Pilih kategori</option>
            <?php foreach ($kategoriList as $k): ?>
              <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Institusi *</label>
          <select name="institusi_id" class="form-control" required>
            <option value="">Pilih institusi</option>
            <?php foreach ($institusiList as $ins): ?>
              <option value="<?= $ins['id'] ?>"><?= htmlspecialchars($ins['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label>Berat Porsi (gram)</label>
        <input type="number" name="berat_porsi_gr" class="form-control" placeholder="cth. 100" step="0.5">
      </div>
      <div class="form-group">
        <label>Deskripsi</label>
        <textarea name="deskripsi" class="form-control" rows="2" placeholder="Deskripsi singkat menu…"></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
        <button type="button" class="btn btn-outline"
                onclick="document.getElementById('modal-tambah').style.display='none'">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Menu</button>
      </div>
    </form>
  </div>
</div>

</div></main></div>
</body></html>
