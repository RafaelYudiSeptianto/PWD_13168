<?php
declare(strict_types=1);
require_once __DIR__ . '/index.php';

$user = current_user();
if ($user && is_admin($user)) {
    header('Location: admin.xhtml');
    exit;
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="id" lang="id">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Profile - FUTSAL HUB Jogja</title>
<link rel="stylesheet" type="text/css" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&amp;family=Inter:wght@400;500;600;700;800&amp;display=swap" />
<link rel="stylesheet" type="text/css" href="css/style.css" />
</head>
<body>
<div class="nav"><div class="container">
  <a class="brand" href="index.xhtml"><span>Futsal Hub</span></a>
  <div class="menu">
    <a href="index.xhtml">Home</a><a href="fields.xhtml">Fields</a><a href="reservations.xhtml">Reservations</a><a href="contact.xhtml">Contact</a>
    <a class="active hide" href="profile.php" id="navProfile">Profile</a><a href="admin.xhtml" id="navAdmin" class="hide">Admin</a>
    <a href="login.xhtml" id="navLogin">Login</a><a href="#" id="navLogout" class="hide">Logout (<span id="navName"></span>)</a>
    <a href="reservations.xhtml" class="btn btn-blue">Book Now</a>
  </div>
</div></div>
<main class="container page-content">
  <div class="page-heading"><div><span class="badge blue" data-reveal="true">AKUN ANDA</span><h1 data-reveal="true" data-delay="100ms">Profil Saya</h1><p class="muted" data-reveal="true" data-delay="200ms">Perbarui informasi kontak dan pengaturan akun Anda.</p></div></div>
  <div id="profileLogin" class="card muted" data-reveal="true">Silakan <a href="login.xhtml"><b>login</b></a> untuk melihat dan mengubah profil.</div>
  <section id="profile" class="card hide" data-reveal="true">
    <form id="profileForm" action="index.php" method="post">
      <div class="form-grid">
        <div class="full profile-photo-editor">
          <img id="pPhotoPreview" class="profile-avatar" src="images/default-avatar.svg" alt="Foto profil" />
          <div class="profile-photo-controls">
            <label for="pPhoto">Foto profil</label>
            <input type="file" id="pPhoto" accept="image/jpeg,image/png,image/webp" />
            <p class="muted">Format JPG, PNG, atau WEBP. Ukuran maksimal 2 MB.</p>
            <button type="button" id="pPhotoSave" class="btn btn-orange btn-sm" disabled="disabled">Simpan Foto</button>
            <span id="pPhotoMsg" class="muted" aria-live="polite"></span>
          </div>
        </div>
        <div><label for="pName">Nama lengkap</label><input type="text" id="pName" /></div>
        <div><label for="pEmail">Email (tidak dapat diubah)</label><input type="text" id="pEmail" readonly="readonly" /></div>
        <div><label for="pPhone">No. Telepon</label><input type="text" id="pPhone" /></div>
        <div><label for="pAddress">Alamat</label><input type="text" id="pAddress" /></div>
        <div><label for="pCur">Password saat ini (jika ganti password)</label><input type="password" id="pCur" autocomplete="current-password" /></div>
        <div><label for="pNew">Password baru</label><input type="password" id="pNew" autocomplete="new-password" /></div>
        <div class="full"><button type="submit" class="btn btn-blue">Simpan Profil</button></div>
      </div>
    </form>
  </section>
</main>
<div class="footer"><div class="container">
  <div class="fcols">
    <div><h4 class="cond">Futsal Hub</h4><a href="fields.xhtml">Futsal Field</a><a href="reservations.xhtml">Reservations</a></div>
    <div><h4 class="cond">Pages</h4><a href="index.xhtml">Home</a><a href="fields.xhtml">Fields</a><a href="contact.xhtml">Contact</a></div>
    <div><h4 class="cond">Account</h4><a href="profile.php" id="footerProfile">Profile</a><a href="pendaftaran.xhtml">Pendaftaran</a></div>
    <div><h4 class="cond">Social Links</h4><div class="socials"><span>X</span><span>f</span><span>ig</span><span>&#9654;</span></div></div>
  </div>
  <div class="copy"><span>Copyright &#169; FUTSAL HUB Jogja</span><span>Version 1.0</span></div>
</div></div>
<div id="toast" class="toast"></div>
<script type="text/javascript" src="js/reveal.js"></script>
<script type="text/javascript" src="js/main.js"></script>
</body>
</html>