<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

/* ====== KONFIGURASI DATABASE (sesuaikan dengan XAMPP/Laragon) ====== */
const DB_HOST = '127.0.0.1';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'futsal_hub';

const OPEN_HOUR  = 8;
const CLOSE_HOUR = 22;
const PAYMENTS   = ['qris', 'gopay', 'ovo', 'bank'];
const TYPES      = ['Indoor Pro', 'Rooftop Spots', 'Outdoor Spots'];

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

/* ====== DATABASE ====== */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $opt = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $boot = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
    $boot->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
    install($pdo);
    return $pdo;
}

function install(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        phone VARCHAR(20) NULL,
        address VARCHAR(255) NULL,
        profile_photo VARCHAR(255) NULL,
        lat DECIMAL(10,7) NULL,
        lng DECIMAL(10,7) NULL,
        role ENUM('user','admin') NOT NULL DEFAULT 'user',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $photoColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_photo'")->fetch();
    if (!$photoColumn) {
        $pdo->exec('ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER address');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS fields (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(5) NOT NULL,
        name VARCHAR(100) NOT NULL,
        type VARCHAR(30) NOT NULL,
        location VARCHAR(150) NOT NULL,
        price INT NOT NULL,
        capacity INT NOT NULL DEFAULT 0,
        lat DECIMAL(10,7) NOT NULL,
        lng DECIMAL(10,7) NOT NULL,
        image VARCHAR(60) NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS bookings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        field_id INT NOT NULL,
        booking_date DATE NOT NULL,
        start_hour TINYINT NOT NULL,
        duration TINYINT NOT NULL,
        total INT NOT NULL,
        payment_method VARCHAR(10) NOT NULL,
        payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',
        status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_slot (field_id, booking_date),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (field_id) REFERENCES fields(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Seed admin (email khusus admin)
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO users (name,email,password_hash,phone,role) VALUES (?,?,?,?,?)')
            ->execute(['Administrator', 'admin@futsalhub.id', password_hash('Admin#2026', PASSWORD_BCRYPT), '081234567890', 'admin']);
    }
    // Seed lapangan di Jogja
    if ((int)$pdo->query('SELECT COUNT(*) FROM fields')->fetchColumn() === 0) {
        $seed = [
            ['A', 'Arena Condongcatur',   'Indoor Pro',    'Jl. Affandi, Condongcatur, Sleman',  150000, 300, -7.7600000, 110.4000000, 'field-indoor.svg'],
            ['B', 'Rooftop Malioboro',    'Rooftop Spots', 'Jl. Pajeksan, Gondomanan, Yogyakarta', 180000, 200, -7.7926000, 110.3665000, 'field-rooftop.svg'],
            ['C', 'Kaliurang Futsal Center', 'Indoor Pro', 'Jl. Kaliurang Km 5, Sleman',          140000, 300, -7.7570000, 110.3790000, 'field-indoor.svg'],
            ['D', 'Bantul Sport Park',    'Outdoor Spots', 'Jl. Jenderal Sudirman, Bantul',       100000, 150, -7.8870000, 110.3300000, 'field-outdoor.svg'],
            ['E', 'Kotagede Sky Court',   'Rooftop Spots', 'Jl. Kemasan, Kotagede, Yogyakarta',   130000, 200, -7.8290000, 110.3980000, 'field-rooftop.svg'],
        ];
        $st = $pdo->prepare('INSERT INTO fields (code,name,type,location,price,capacity,lat,lng,image) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($seed as $row) {
            $st->execute($row);
        }
    }
}

/* ====== HELPER ====== */
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}
function body(): array
{
    $j = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($j) ? $j : $_POST;
}
function current_user(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $st = db()->prepare('SELECT id,name,email,phone,address,profile_photo,lat,lng,role,created_at FROM users WHERE id=?');
    $st->execute([$_SESSION['uid']]);
    return $st->fetch() ?: null;
}
function is_admin(array $user): bool
{
    return in_array(strtoupper(trim((string)($user['role'] ?? ''))), ['ADMIN', 'ADMINISTRATOR'], true);
}
function profile_photo_file(?string $relativePath): ?string
{
    if (!$relativePath || !preg_match('#\Auploads/profile/[a-f0-9]{32}\.(?:jpg|png|webp)\z#', $relativePath)) {
        return null;
    }
    return __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
}
function need_login(): array
{
    $u = current_user();
    if (!$u) {
        fail('Silakan login terlebih dahulu.', 401);
    }
    return $u;
}
function need_admin(): array
{
    $u = need_login();
    if (!is_admin($u)) {
        fail('Akses khusus admin.', 403);
    }
    return $u;
}
function need_regular_user(): array
{
    $u = need_login();
    if (is_admin($u)) {
        fail('Fitur profil tidak tersedia untuk admin.', 403);
    }
    return $u;
}
function check_csrf(): void
{
    $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf'], (string)$t)) {
        fail('Token keamanan tidak valid. Muat ulang halaman.', 419);
    }
}
function pw_ok(string $p): bool
{
    return strlen($p) >= 8 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p);
}
function geo_or_null($v, float $max): ?float
{
    if ($v === null || $v === '' || !is_numeric($v)) {
        return null;
    }
    $f = (float)$v;
    return abs($f) <= $max ? $f : null;
}
function booking_integer($value, string $label): int
{
    if (!is_int($value) && !(is_string($value) && preg_match('/\A[0-9]+\z/', $value))) {
        fail($label . ' tidak valid.');
    }
    return (int)$value;
}
function booking_input(array $in): array
{
    $date = (string)($in['date'] ?? '');
    $d = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)
        ? DateTime::createFromFormat('!Y-m-d', $date)
        : false;
    $dateErrors = DateTime::getLastErrors();
    if (!$d || $d->format('Y-m-d') !== $date
        || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
        fail('Tanggal tidak valid.');
    }
    $start = booking_integer($in['start'] ?? null, 'Jam mulai');
    $dur   = booking_integer($in['duration'] ?? null, 'Durasi');
    if ($dur < 1 || $dur > 4) {
        fail('Durasi harus 1-4 jam.');
    }
    if ($start < OPEN_HOUR || $start + $dur > CLOSE_HOUR) {
        fail('Jam operasional 08:00 - 22:00.');
    }
    if ($date < date('Y-m-d')) {
        fail('Tanggal sudah lewat.');
    }
    if ($date === date('Y-m-d') && $start <= (int)date('G')) {
        fail('Jam tersebut sudah lewat.');
    }
    return [$date, $start, $dur];
}
function has_conflict(int $fid, string $date, int $start, int $dur, int $ignore = 0): bool
{
    $st = db()->prepare("SELECT 1 FROM bookings WHERE field_id=? AND booking_date=? AND status IN ('pending','confirmed')
                         AND id<>? AND start_hour < ? AND start_hour + duration > ? LIMIT 1");
    $st->execute([$fid, $date, $ignore, $start + $dur, $start]);
    return (bool)$st->fetchColumn();
}
function lock_active_field(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM fields WHERE id=? AND active=1 FOR UPDATE');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function lock_booking(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM bookings WHERE id=? FOR UPDATE');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function get_field(int $id): array
{
    $st = db()->prepare('SELECT * FROM fields WHERE id=? AND active=1');
    $st->execute([$id]);
    return $st->fetch() ?: fail('Lapangan tidak ditemukan / nonaktif.', 404);
}
function get_booking(int $id): array
{
    $st = db()->prepare('SELECT * FROM bookings WHERE id=?');
    $st->execute([$id]);
    return $st->fetch() ?: fail('Reservasi tidak ditemukan.', 404);
}
function own_or_admin(array $b, array $u): void
{
    if (!is_admin($u) && (int)$b['user_id'] !== (int)$u['id']) {
        fail('Bukan reservasi Anda.', 403);
    }
}

/* ====== ROUTER API ====== */
function route(): void
{
    try {
        $a = $_GET['action'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            check_csrf();
        }
        switch ($a) {
            case 'me':
                json_out(['ok' => true, 'user' => current_user(), 'csrf' => $_SESSION['csrf']]);

            case 'logout':
                $_SESSION = [];
                session_destroy();
                json_out(['ok' => true]);

            /* ---------- FIELDS (READ publik) ---------- */
            case 'fields':
                $all = ($_GET['all'] ?? '') === '1';
                if ($all) {
                    need_admin();
                }
                $rows = db()->query('SELECT * FROM fields' . ($all ? '' : ' WHERE active=1') . ' ORDER BY code')->fetchAll();
                json_out(['ok' => true, 'fields' => $rows]);

            case 'availability':
                $start = (string)($_GET['start'] ?? date('Y-m-d'));
                $d = DateTime::createFromFormat('Y-m-d', $start);
                if (!$d || $d->format('Y-m-d') !== $start) {
                    fail('Tanggal tidak valid.');
                }
                $days = [];
                for ($i = 0; $i < 5; $i++) {
                    $days[] = (clone $d)->modify("+$i day")->format('Y-m-d');
                }
                $st = db()->prepare("SELECT field_id,booking_date,start_hour,duration FROM bookings
                                     WHERE booking_date BETWEEN ? AND ? AND status<>'cancelled'");
                $st->execute([$days[0], $days[4]]);
                $booked = [];
                foreach ($st->fetchAll() as $r) {
                    $booked[$r['field_id']][$r['booking_date']][] = [(int)$r['start_hour'], (int)$r['start_hour'] + (int)$r['duration']];
                }
                json_out(['ok' => true, 'days' => $days, 'booked' => (object)$booked, 'open' => OPEN_HOUR, 'close' => CLOSE_HOUR]);

            case 'recent':
                $rows = db()->query("SELECT u.name,f.code,b.booking_date,b.start_hour,b.duration,b.payment_status,b.status
                                     FROM bookings b JOIN users u ON u.id=b.user_id JOIN fields f ON f.id=b.field_id
                                     ORDER BY b.id DESC LIMIT 6")->fetchAll();
                foreach ($rows as &$r) {
                    $p = preg_split('/\s+/', trim($r['name']));
                    $r['name'] = $p[0] . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : '');
                }
                json_out(['ok' => true, 'recent' => $rows]);

            /* ---------- CRUD #1: RESERVASI ---------- */
            case 'booking_list':
                $u = need_login();
                $all = is_admin($u) && ($_GET['all'] ?? '') === '1';
                $sql = 'SELECT b.*, f.code AS field_code, f.name AS field_name, f.type AS field_type,
                               u.name AS user_name, u.email AS user_email
                        FROM bookings b JOIN fields f ON f.id=b.field_id JOIN users u ON u.id=b.user_id'
                    . ($all ? '' : ' WHERE b.user_id=?') . ' ORDER BY b.booking_date DESC, b.start_hour DESC';
                $st = db()->prepare($sql);
                $st->execute($all ? [] : [$u['id']]);
                json_out(['ok' => true, 'bookings' => $st->fetchAll()]);

            case 'booking_create':
                $u = need_login();
                $in = body();
                $fieldId = booking_integer($in['field_id'] ?? null, 'Lapangan');
                if ($fieldId < 1) {
                    fail('Lapangan tidak valid.');
                }
                [$date, $start, $dur] = booking_input($in);
                $method = (string)($in['method'] ?? '');
                if (!in_array($method, PAYMENTS, true)) {
                    fail('Metode pembayaran tidak valid.');
                }
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $f = lock_active_field($pdo, $fieldId);
                    if (!$f) {
                        $pdo->rollBack();
                        fail('Lapangan tidak ditemukan / nonaktif.', 404);
                    }
                    if (has_conflict((int)$f['id'], $date, $start, $dur)) {
                        $pdo->rollBack();
                        fail('Slot sudah dipesan orang lain. Pilih jam/lapangan lain.', 409);
                    }
                    $total = (int)$f['price'] * $dur;
                    $pdo->prepare('INSERT INTO bookings (user_id,field_id,booking_date,start_hour,duration,total,payment_method) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$u['id'], $f['id'], $date, $start, $dur, $total, $method]);
                    $bookingId = (int)$pdo->lastInsertId();
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
                json_out(['ok' => true, 'id' => $bookingId, 'total' => $total]);

            case 'booking_update':
                $u = need_login();
                $in = body();
                $bookingId = booking_integer($in['id'] ?? null, 'Reservasi');
                $fieldId = booking_integer($in['field_id'] ?? null, 'Lapangan');
                if ($bookingId < 1 || $fieldId < 1) {
                    fail('Reservasi atau lapangan tidak valid.');
                }
                [$date, $start, $dur] = booking_input($in);
                $method = (string)($in['method'] ?? '');
                if (!in_array($method, PAYMENTS, true)) {
                    fail('Metode pembayaran tidak valid.');
                }
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $b = lock_booking($pdo, $bookingId);
                    if (!$b) {
                        $pdo->rollBack();
                        fail('Reservasi tidak ditemukan.', 404);
                    }
                    if (!is_admin($u) && (int)$b['user_id'] !== (int)$u['id']) {
                        $pdo->rollBack();
                        fail('Bukan reservasi Anda.', 403);
                    }
                    if (!is_admin($u) && $b['status'] !== 'pending') {
                        $pdo->rollBack();
                        fail('Hanya reservasi berstatus pending yang dapat diubah.');
                    }
                    $f = lock_active_field($pdo, $fieldId);
                    if (!$f) {
                        $pdo->rollBack();
                        fail('Lapangan tidak ditemukan / nonaktif.', 404);
                    }
                    if (has_conflict((int)$f['id'], $date, $start, $dur, (int)$b['id'])) {
                        $pdo->rollBack();
                        fail('Slot sudah dipesan orang lain.', 409);
                    }
                    $pdo->prepare('UPDATE bookings SET field_id=?,booking_date=?,start_hour=?,duration=?,total=?,payment_method=? WHERE id=?')
                        ->execute([$f['id'], $date, $start, $dur, (int)$f['price'] * $dur, $method, $b['id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
                json_out(['ok' => true]);

            case 'booking_pay':
                $u = need_login();
                $b = get_booking((int)(body()['id'] ?? 0));
                own_or_admin($b, $u);
                if ($b['status'] === 'cancelled') {
                    fail('Reservasi sudah dibatalkan.');
                }
                db()->prepare("UPDATE bookings SET payment_status='paid' WHERE id=?")->execute([$b['id']]);
                json_out(['ok' => true]);

            case 'booking_cancel':
                $u = need_login();
                $b = get_booking((int)(body()['id'] ?? 0));
                own_or_admin($b, $u);
                db()->prepare("UPDATE bookings SET status='cancelled' WHERE id=?")->execute([$b['id']]);
                json_out(['ok' => true]);

            case 'booking_delete':
                $u = need_login();
                $b = get_booking((int)(body()['id'] ?? 0));
                own_or_admin($b, $u);
                if (!is_admin($u) && $b['status'] !== 'cancelled') {
                    fail('Batalkan reservasi terlebih dahulu sebelum menghapus.');
                }
                db()->prepare('DELETE FROM bookings WHERE id=?')->execute([$b['id']]);
                json_out(['ok' => true]);

            /* ---------- PROFIL ---------- */
            case 'profile_update':
                $u = need_regular_user();
                $in = body();
                $name  = trim((string)($in['name'] ?? ''));
                $phone = trim((string)($in['phone'] ?? ''));
                $addr  = trim((string)($in['address'] ?? ''));
                if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
                    fail('Nama minimal 3 karakter.');
                }
                if ($phone !== '' && !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
                    fail('Nomor telepon tidak valid.');
                }
                $newp = (string)($in['new_password'] ?? '');
                if ($newp !== '') {
                    $st = db()->prepare('SELECT password_hash FROM users WHERE id=?');
                    $st->execute([$u['id']]);
                    if (!password_verify((string)($in['current_password'] ?? ''), (string)$st->fetchColumn())) {
                        fail('Password saat ini salah.');
                    }
                    if (!pw_ok($newp)) {
                        fail('Password baru minimal 8 karakter, kombinasi huruf & angka.');
                    }
                    db()->prepare('UPDATE users SET password_hash=? WHERE id=?')
                        ->execute([password_hash($newp, PASSWORD_BCRYPT), $u['id']]);
                }
                db()->prepare('UPDATE users SET name=?,phone=?,address=? WHERE id=?')
                    ->execute([$name, $phone ?: null, $addr ?: null, $u['id']]);
                json_out(['ok' => true, 'user' => current_user()]);

            case 'profile_photo_update':
                $u = need_regular_user();
                if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
                    fail('Pilih foto profil terlebih dahulu.');
                }
                $upload = $_FILES['photo'];
                if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    $error = (int)$upload['error'];
                    fail($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
                        ? 'Ukuran foto maksimal 2 MB.'
                        : 'Upload foto gagal. Silakan coba lagi.');
                }
                $tmp = (string)($upload['tmp_name'] ?? '');
                $size = (int)($upload['size'] ?? 0);
                if ($size < 1 || $size > 2 * 1024 * 1024 || !is_uploaded_file($tmp)) {
                    fail('File foto tidak valid atau ukurannya melebihi 2 MB.');
                }
                if (!class_exists('finfo')) {
                    fail('Validasi MIME tidak tersedia di server.', 500);
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tmp);
                $images = [
                    'image/jpeg' => ['extension' => 'jpg', 'type' => IMAGETYPE_JPEG],
                    'image/png'  => ['extension' => 'png', 'type' => IMAGETYPE_PNG],
                    'image/webp' => ['extension' => 'webp', 'type' => IMAGETYPE_WEBP],
                ];
                if (!is_string($mime) || !isset($images[$mime])) {
                    fail('Format foto harus JPG, PNG, atau WEBP.');
                }
                $imageInfo = @getimagesize($tmp);
                if (!$imageInfo || $imageInfo[2] !== $images[$mime]['type']
                    || $imageInfo[0] < 1 || $imageInfo[1] < 1
                    || $imageInfo[0] > 4096 || $imageInfo[1] > 4096
                    || $imageInfo[0] * $imageInfo[1] > 16777216) {
                    fail('Isi file bukan gambar yang valid atau dimensinya terlalu besar.');
                }

                $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'profile';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    fail('Folder upload foto tidak dapat dibuat.', 500);
                }
                $relativePath = 'uploads/profile/' . bin2hex(random_bytes(16)) . '.' . $images[$mime]['extension'];
                $targetPath = profile_photo_file($relativePath);
                if (!$targetPath || !move_uploaded_file($tmp, $targetPath)) {
                    fail('Foto profil gagal disimpan.', 500);
                }
                try {
                    db()->prepare('UPDATE users SET profile_photo=? WHERE id=?')
                        ->execute([$relativePath, $u['id']]);
                } catch (Throwable $e) {
                    if (is_file($targetPath) && !unlink($targetPath)) {
                        error_log('Unable to remove unreferenced profile photo: ' . $targetPath);
                    }
                    throw $e;
                }
                $oldPath = profile_photo_file($u['profile_photo'] ?? null);
                if ($oldPath && is_file($oldPath) && !unlink($oldPath)) {
                    fail('Foto baru tersimpan, tetapi foto lama tidak dapat dihapus. Hubungi administrator.', 500);
                }
                json_out(['ok' => true, 'user' => current_user()]);

            /* ---------- ADMIN ---------- */
            case 'admin_booking_status':
                need_admin();
                $in = body();
                $bookingId = booking_integer($in['id'] ?? null, 'Reservasi');
                if ($bookingId < 1) {
                    fail('Reservasi tidak valid.');
                }
                $status = array_key_exists('status', $in) ? (string)$in['status'] : null;
                $pay = array_key_exists('payment_status', $in) ? (string)$in['payment_status'] : null;
                if (($status !== null && !in_array($status, ['pending', 'confirmed', 'cancelled'], true))
                    || ($pay !== null && !in_array($pay, ['unpaid', 'paid'], true))) {
                    fail('Status tidak valid.');
                }
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $b = lock_booking($pdo, $bookingId);
                    if (!$b) {
                        $pdo->rollBack();
                        fail('Reservasi tidak ditemukan.', 404);
                    }
                    $nextStatus = $status ?? $b['status'];
                    $nextPay = $pay ?? $b['payment_status'];
                    if ($nextStatus !== 'cancelled') {
                        $f = lock_active_field($pdo, (int)$b['field_id']);
                        if (!$f) {
                            $pdo->rollBack();
                            fail('Lapangan tidak ditemukan / nonaktif.', 404);
                        }
                        if (has_conflict((int)$b['field_id'], $b['booking_date'], (int)$b['start_hour'], (int)$b['duration'], (int)$b['id'])) {
                            $pdo->rollBack();
                            fail('Slot sudah dipesan booking lain. Status tidak dapat diaktifkan.', 409);
                        }
                    }
                    $pdo->prepare('UPDATE bookings SET status=?,payment_status=? WHERE id=?')
                        ->execute([$nextStatus, $nextPay, $b['id']]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
                json_out(['ok' => true]);

            case 'admin_users':
                need_admin();
                $rows = db()->query("SELECT u.id,u.name,u.email,u.phone,u.role,u.created_at,
                                     (SELECT COUNT(*) FROM bookings b WHERE b.user_id=u.id) AS total_bookings
                                     FROM users u ORDER BY u.id")->fetchAll();
                json_out(['ok' => true, 'users' => $rows]);

            case 'admin_user_delete':
                $adm = need_admin();
                $id = (int)(body()['id'] ?? 0);
                if ($id === (int)$adm['id']) {
                    fail('Tidak bisa menghapus akun sendiri.');
                }
                $st = db()->prepare("DELETE FROM users WHERE id=? AND role='user'");
                $st->execute([$id]);
                json_out(['ok' => true]);

            /* ---------- CRUD #2: LAPANGAN (admin) ---------- */
            case 'field_save':
                need_admin();
                $in = body();
                $id    = (int)($in['id'] ?? 0);
                $code  = strtoupper(trim((string)($in['code'] ?? '')));
                $name  = trim((string)($in['name'] ?? ''));
                $type  = (string)($in['type'] ?? '');
                $loc   = trim((string)($in['location'] ?? ''));
                $price = (int)($in['price'] ?? 0);
                $cap   = max(0, (int)($in['capacity'] ?? 0));
                $lat   = geo_or_null($in['lat'] ?? null, 90);
                $lng   = geo_or_null($in['lng'] ?? null, 180);
                $act   = !empty($in['active']) ? 1 : 0;
                if (!preg_match('/^[A-Z0-9]{1,5}$/', $code)) {
                    fail('Kode lapangan 1-5 huruf/angka.');
                }
                if ($name === '' || mb_strlen($name) > 100 || $loc === '') {
                    fail('Nama & lokasi lapangan wajib diisi.');
                }
                if (!in_array($type, TYPES, true)) {
                    fail('Tipe lapangan tidak valid.');
                }
                if ($price < 10000 || $price > 2000000) {
                    fail('Harga per jam harus 10.000 - 2.000.000.');
                }
                if ($lat === null || $lng === null) {
                    fail('Koordinat latitude/longitude wajib valid.');
                }
                $img = ['Indoor Pro' => 'field-indoor.svg', 'Rooftop Spots' => 'field-rooftop.svg', 'Outdoor Spots' => 'field-outdoor.svg'][$type];
                if ($id > 0) {
                    db()->prepare('UPDATE fields SET code=?,name=?,type=?,location=?,price=?,capacity=?,lat=?,lng=?,image=?,active=? WHERE id=?')
                        ->execute([$code, $name, $type, $loc, $price, $cap, $lat, $lng, $img, $act, $id]);
                } else {
                    db()->prepare('INSERT INTO fields (code,name,type,location,price,capacity,lat,lng,image,active) VALUES (?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$code, $name, $type, $loc, $price, $cap, $lat, $lng, $img, $act]);
                }
                json_out(['ok' => true]);

            case 'field_delete':
                need_admin();
                db()->prepare('DELETE FROM fields WHERE id=?')->execute([(int)(body()['id'] ?? 0)]);
                json_out(['ok' => true]);

            default:
                fail('Aksi tidak dikenal.', 404);
        }
    } catch (PDOException $e) {
        fail('Database error. Pastikan MySQL aktif & konfigurasi di index.php benar. (' . $e->getMessage() . ')', 500);
    }
}

/* Jalankan router hanya jika file ini diakses langsung */
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (!isset($_GET['action'])) {
        header('Location: index.xhtml');
        exit;
    }
    route();
}
