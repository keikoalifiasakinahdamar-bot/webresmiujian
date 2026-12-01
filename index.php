<?php
// ===== WEB GABUNGAN (database lama: ujian_keiko) =====
// Tabel: login_user, kategori_kelompok, nama_kelas
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$db = new mysqli("localhost", "root", "", "ujian_keiko");
$db->set_charset("utf8mb4");

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function cek_csrf() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) die("Token tidak valid.");
}
function pindah($url) { header("Location: $url"); exit; }

function simpan_foto($f, &$err) {
    if (empty($f['name'])) return null;
    if ($f['error'] !== 0) { $err = "Foto gagal dikirim."; return false; }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','gif','webp']) || !getimagesize($f['tmp_name'])) {
        $err = "File harus berupa gambar (jpg/png/gif/webp)."; return false;
    }
    $nama = bin2hex(random_bytes(8)) . "." . $ext;
    if (!is_dir(__DIR__."/uppotodata")) mkdir(__DIR__."/uppotodata", 0755, true);
    if (!move_uploaded_file($f['tmp_name'], __DIR__."/uppotodata/".$nama)) { $err = "Foto gagal diupload."; return false; }
    return $nama;
}

$page = $_GET['page'] ?? 'home';
$err = "";

// ---------- LOGOUT ----------
if ($page === 'logout') { session_destroy(); pindah("?page=login"); }

// ---------- LOGIN ----------
if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $s = $db->prepare("SELECT `no`, `user`, `password`, `status` FROM login_user WHERE `user`=?");
    $s->bind_param("s", $_POST['username']); $s->execute();
    $u = $s->get_result()->fetch_assoc();
    if ($u && $u['status'] !== 'nonaktif') {
        $pw = $u['password'];
        // Password lama masih teks biasa -> cocokkan, lalu otomatis diubah jadi hash
        $ok = password_get_info($pw)['algo'] ? password_verify($_POST['password'], $pw)
                                              : hash_equals($pw, $_POST['password']);
        if ($ok) {
            if (!password_get_info($pw)['algo']) {
                $h = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $up = $db->prepare("UPDATE login_user SET `password`=? WHERE `no`=?");
                $up->bind_param("si", $h, $u['no']); $up->execute();
            }
            session_regenerate_id(true);
            $_SESSION['user'] = $u['user'];
            pindah("?page=home");
        }
    }
    $err = "Username/password salah atau akun nonaktif.";
}
if ($page !== 'login' && empty($_SESSION['user'])) pindah("?page=login");

// ---------- AKSI (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page !== 'login') {
    cek_csrf();

    if ($page === 'hapus') {
        $no = (int)$_POST['no'];
        $s = $db->prepare("SELECT file_foto FROM nama_kelas WHERE `no`=?"); $s->bind_param("i", $no); $s->execute();
        if ($r = $s->get_result()->fetch_assoc()) {
            $f = basename($r['file_foto']);
            if ($f && is_file(__DIR__."/uppotodata/".$f)) unlink(__DIR__."/uppotodata/".$f);
            $d = $db->prepare("DELETE FROM nama_kelas WHERE `no`=?"); $d->bind_param("i", $no); $d->execute();
        }
        pindah("?page=home");
    }

    if ($page === 'tambah' || $page === 'edit') {
        $no   = (int)($_POST['no'] ?? 0);
        $kode = trim($_POST['kode']);
        $nis  = trim($_POST['nis']); $nama = trim($_POST['nama']); $thn = trim($_POST['tahun_angkatan']);

        // kompetensi diambil dari tabel kategori_kelompok supaya selalu cocok dengan kode
        $k = $db->prepare("SELECT kompetensi FROM kategori_kelompok WHERE kode=?");
        $k->bind_param("s", $kode); $k->execute();
        $kr = $k->get_result()->fetch_assoc();

        if (!$kr || $nis === '' || $nama === '' || $thn === '') {
            $err = "Semua kolom wajib diisi dengan benar.";
        } else {
            $kompetensi = $kr['kompetensi'];
            $foto = simpan_foto($_FILES['foto'] ?? ['name' => ''], $err);
            if ($foto !== false) {
                if ($page === 'tambah') {
                    $foto = $foto ?? "";
                    $s = $db->prepare("INSERT INTO nama_kelas (kode,kompetensi,nis,nama,tahun_angkatan,file_foto) VALUES (?,?,?,?,?,?)");
                    $s->bind_param("ssssss", $kode, $kompetensi, $nis, $nama, $thn, $foto);
                } elseif ($foto) {
                    $s = $db->prepare("UPDATE nama_kelas SET kode=?,kompetensi=?,nis=?,nama=?,tahun_angkatan=?,file_foto=? WHERE `no`=?");
                    $s->bind_param("ssssssi", $kode, $kompetensi, $nis, $nama, $thn, $foto, $no);
                } else {
                    $s = $db->prepare("UPDATE nama_kelas SET kode=?,kompetensi=?,nis=?,nama=?,tahun_angkatan=? WHERE `no`=?");
                    $s->bind_param("sssssi", $kode, $kompetensi, $nis, $nama, $thn, $no);
                }
                $s->execute();
                pindah("?page=home");
            }
        }
    }

    if ($page === 'user') {
        $u = trim($_POST['username']); $p = $_POST['password']; $st = $_POST['status'];
        if ($u === '' || strlen($p) < 6 || !in_array($st, ['aktif','nonaktif'])) {
            $err = "Username wajib diisi, password minimal 6 karakter.";
        } else {
            $c = $db->prepare("SELECT 1 FROM login_user WHERE `user`=?"); $c->bind_param("s", $u); $c->execute();
            if ($c->get_result()->num_rows) { $err = "Username sudah dipakai."; }
            else {
                $h = password_hash($p, PASSWORD_DEFAULT);
                $s = $db->prepare("INSERT INTO login_user (`user`,`password`,`status`) VALUES (?,?,?)");
                $s->bind_param("sss", $u, $h, $st); $s->execute();
                pindah("?page=user");
            }
        }
    }

    if ($page === 'kompetensi') {
        $k = trim($_POST['kode']); $n = trim($_POST['nama']);
        if ($k === '' || $n === '') { $err = "Kode dan kompetensi wajib diisi."; }
        else {
            $c = $db->prepare("SELECT 1 FROM kategori_kelompok WHERE kode=?"); $c->bind_param("s", $k); $c->execute();
            if ($c->get_result()->num_rows) { $err = "Kode sudah ada."; }
            else {
                $s = $db->prepare("INSERT INTO kategori_kelompok (kode,kompetensi) VALUES (?,?)");
                $s->bind_param("ss", $k, $n); $s->execute();
                pindah("?page=kompetensi");
            }
        }
    }
}

$daftar_kompetensi = $db->query("SELECT * FROM kategori_kelompok ORDER BY `no`")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Data Sekolah</title>
<style>
  body{font-family:Arial,sans-serif;margin:0;background:#f4f5f7;color:#222}
  .bingkai{max-width:960px;margin:24px auto;background:#fff;border:1px solid #ccc}
  .banner{padding:14px;text-align:center;font-weight:bold;border-bottom:1px solid #ccc;position:relative}
  .banner small{position:absolute;right:12px;top:16px;font-weight:normal}
  .isi{display:flex}
  .menu{width:190px;padding:15px;border-right:1px solid #ccc}
  .menu a{display:block;padding:4px 0;color:#0645ad;text-decoration:none}
  .menu a.aktif{font-weight:bold}
  .menu h4{margin:14px 0 6px}
  .konten{flex:1;padding:15px;overflow-x:auto}
  table{border-collapse:collapse;width:100%}
  th,td{border:1px solid #999;padding:6px;text-align:left}
  th{background:#eee}
  input,select{padding:6px;margin:3px 0;width:100%;max-width:340px;box-sizing:border-box}
  button,.btn{padding:6px 12px;cursor:pointer;text-decoration:none;background:#0645ad;color:#fff;border:0;display:inline-block}
  .merah{background:#c0392b}
  .error{color:#c0392b}
  img.foto{width:70px}
  @media(max-width:700px){.isi{flex-direction:column}.menu{width:auto;border-right:0;border-bottom:1px solid #ccc}}
</style>
</head>
<body>
<?php if ($page === 'login'): ?>
<div class="bingkai" style="max-width:380px"><div class="banner">Login</div><div class="konten">
  <?php if ($err) echo "<p class='error'>".e($err)."</p>"; ?>
  <form method="POST">
    <input type="hidden" name="csrf" value="<?= csrf() ?>">
    Username<br><input type="text" name="username" required><br>
    Password<br><input type="password" name="password" required><br><br>
    <button>Masuk</button>
  </form>
</div></div>
<?php else:
  $kode_aktif = $_GET['kode'] ?? '';
?>
<div class="bingkai">
  <div class="banner">BANNER GAMBAR <small><?= e($_SESSION['user']) ?> | <a href="?page=logout">Logout</a></small></div>
  <div class="isi">
    <div class="menu">
      <h4>Menu</h4>
      <a href="?page=home" class="<?= $page==='home' && !$kode_aktif ? 'aktif':'' ?>">Semua Siswa</a>
      <a href="?page=tambah">+ Tambah Siswa</a>
      <a href="?page=kompetensi">Kompetensi</a>
      <a href="?page=user">Pengguna</a>
      <h4>Filter Kompetensi</h4>
      <?php foreach ($daftar_kompetensi as $k): ?>
        <a href="?page=home&kode=<?= e($k['kode']) ?>" class="<?= $kode_aktif===$k['kode'] ? 'aktif':'' ?>"><?= e($k['kompetensi']) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="konten">
<?php if ($err) echo "<p class='error'>".e($err)."</p>"; ?>

<?php if ($page === 'home'):
  if ($kode_aktif !== '') { $st = $db->prepare("SELECT * FROM nama_kelas WHERE kode=? ORDER BY `no`"); $st->bind_param("s", $kode_aktif); }
  else { $st = $db->prepare("SELECT * FROM nama_kelas ORDER BY `no`"); }
  $st->execute(); $rows = $st->get_result();
?>
  <h3>Data Siswa</h3>
  <?php if ($rows->num_rows === 0): ?><p>Data masih kosong.</p><?php else: ?>
  <table>
    <tr><th>No</th><th>Kode</th><th>Kompetensi</th><th>NIS</th><th>Nama</th><th>Angkatan</th><th>Foto</th><th>Aksi</th></tr>
    <?php $n=1; foreach ($rows as $r): ?>
    <tr>
      <td><?= $n++ ?></td><td><?= e($r['kode']) ?></td><td><?= e($r['kompetensi']) ?></td>
      <td><?= e($r['nis']) ?></td><td><?= e($r['nama']) ?></td><td><?= e($r['tahun_angkatan']) ?></td>
      <td><?= $r['file_foto'] ? "<img class='foto' src='uppotodata/".e(rawurlencode($r['file_foto']))."'>" : "-" ?></td>
      <td>
        <a class="btn" href="?page=edit&no=<?= $r['no'] ?>">Edit</a>
        <form method="POST" action="?page=hapus" style="display:inline" onsubmit="return confirm('Hapus data ini?')">
          <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="no" value="<?= $r['no'] ?>">
          <button class="merah">Hapus</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

<?php elseif ($page === 'tambah' || $page === 'edit'):
  $d = ['no'=>0,'kode'=>'','nis'=>'','nama'=>'','tahun_angkatan'=>date('Y'),'file_foto'=>''];
  if ($page === 'edit') {
    $i = (int)($_GET['no'] ?? $_POST['no'] ?? 0);
    $s = $db->prepare("SELECT * FROM nama_kelas WHERE `no`=?"); $s->bind_param("i", $i); $s->execute();
    $d = $s->get_result()->fetch_assoc() ?: pindah("?page=home");
  }
  if ($_SERVER['REQUEST_METHOD']==='POST') { $d = array_merge($d, $_POST); }
?>
  <h3><?= $page==='edit' ? 'Edit' : 'Tambah' ?> Siswa</h3>
  <form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="no" value="<?= (int)$d['no'] ?>">
    Kompetensi<br>
    <select name="kode" required><option value="">-- Pilih --</option>
      <?php foreach ($daftar_kompetensi as $k): ?>
        <option value="<?= e($k['kode']) ?>" <?= $d['kode']===$k['kode']?'selected':'' ?>><?= e($k['kompetensi']) ?> (<?= e($k['kode']) ?>)</option>
      <?php endforeach; ?>
    </select><br>
    NIS<br><input type="text" name="nis" value="<?= e($d['nis']) ?>" required><br>
    Nama<br><input type="text" name="nama" value="<?= e($d['nama']) ?>" required><br>
    Tahun Angkatan<br><input type="text" name="tahun_angkatan" value="<?= e($d['tahun_angkatan']) ?>" required><br>
    Foto <?= $page==='edit' ? '(kosongkan jika tidak diganti)' : '' ?><br>
    <?php if (!empty($d['file_foto']) && $page==='edit') echo "<img class='foto' src='uppotodata/".e(rawurlencode($d['file_foto']))."'><br>"; ?>
    <input type="file" name="foto" accept="image/*"><br><br>
    <button>Simpan</button> <a href="?page=home">Batal</a>
  </form>

<?php elseif ($page === 'kompetensi'): ?>
  <h3>Kompetensi</h3>
  <table><tr><th>No</th><th>Kode</th><th>Kompetensi</th></tr>
    <?php foreach ($daftar_kompetensi as $i=>$k) echo "<tr><td>".($i+1)."</td><td>".e($k['kode'])."</td><td>".e($k['kompetensi'])."</td></tr>"; ?>
  </table>
  <h4>Tambah Kompetensi</h4>
  <form method="POST"><input type="hidden" name="csrf" value="<?= csrf() ?>">
    Kode<br><input type="text" name="kode" required><br>Kompetensi<br><input type="text" name="nama" required><br><br><button>Tambah</button>
  </form>

<?php elseif ($page === 'user'): ?>
  <h3>Pengguna</h3>
  <table><tr><th>No</th><th>Username</th><th>Status</th></tr>
    <?php foreach ($db->query("SELECT `user`,`status` FROM login_user ORDER BY `no`") as $i=>$u) echo "<tr><td>".($i+1)."</td><td>".e($u['user'])."</td><td>".e($u['status'])."</td></tr>"; ?>
  </table>
  <h4>Tambah Pengguna</h4>
  <form method="POST"><input type="hidden" name="csrf" value="<?= csrf() ?>">
    Username<br><input type="text" name="username" required><br>
    Password (min. 6 karakter)<br><input type="password" name="password" required><br>
    Status<br><select name="status"><option>aktif</option><option>nonaktif</option></select><br><br><button>Tambah</button>
  </form>

<?php else: echo "<p>Halaman tidak ditemukan.</p>"; endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>
</body>
</html>