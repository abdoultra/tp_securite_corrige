<?php
define('DB', __DIR__ . '/shop.db');

function db() {
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    return $pdo;
}

function start_secure_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function security_headers() {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect($path) {
    header('Location: ' . $path);
    exit;
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string) $token);
}

function require_csrf() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Requete refusee.');
    }
}

function json_response($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function public_user(array $user) {
    return [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'role' => $user['role'],
        'bio' => $user['bio'],
        'balance' => (float) $user['balance'],
    ];
}

function password_hash_secure($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function password_matches(array $user, $password) {
    $stored = $user['password'] ?? '';

    if (password_verify($password, $stored)) {
        return true;
    }

    if (hash_equals($stored, md5($password))) {
        $stmt = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash_secure($password), $user['id']]);
        return true;
    }

    return false;
}

function init() {
    $pdo = db();
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE,
            password TEXT,
            email TEXT,
            role TEXT DEFAULT 'user',
            bio TEXT DEFAULT '',
            balance REAL DEFAULT 100.0
        );
        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            description TEXT,
            price REAL,
            stock INTEGER DEFAULT 10,
            seller_id INTEGER
        );
        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            product_id INTEGER,
            quantity INTEGER,
            total REAL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER,
            user_id INTEGER,
            content TEXT,
            rating INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            from_id INTEGER,
            to_id INTEGER,
            content TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS coupons (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE,
            discount REAL,
            used INTEGER DEFAULT 0
        );
    ");

    $users = [
        ['alice', password_hash_secure('alice123'), 'alice@vulnshop.fr', 'user', 'Acheteuse passionnée.', 500.0],
        ['bob', password_hash_secure('bob123'), 'bob@vulnshop.fr', 'user', 'Vendeur de gadgets.', 200.0],
        ['admin', password_hash_secure('admin'), 'admin@vulnshop.fr', 'admin', 'Administrateur.', 9999.0],
    ];
    $s = $pdo->prepare("INSERT OR IGNORE INTO users (username,password,email,role,bio,balance) VALUES (?,?,?,?,?,?)");
    foreach ($users as $u) {
        $s->execute($u);
    }

    $products = [
        [1, 'Clé USB 64Go', 'Clé USB rapide et fiable.', 12.99, 50, 2],
        [2, 'Souris sans fil', 'Ergonomique et précise.', 24.99, 30, 2],
        [3, 'Casque audio', 'Son haute fidélité.', 49.99, 15, 1],
        [4, 'Webcam HD', 'Idéale pour les visioconférences.', 39.99, 20, 1],
    ];
    $s = $pdo->prepare("INSERT OR IGNORE INTO products (id,name,description,price,stock,seller_id) VALUES (?,?,?,?,?,?)");
    foreach ($products as $p) {
        $s->execute($p);
    }

    $pdo->exec("INSERT OR IGNORE INTO coupons (code,discount) VALUES ('PROMO10', 10), ('VIP50', 50)");
}

if (!file_exists(DB)) {
    init();
}

function current_user() {
    if (empty($_SESSION['uid'])) {
        return null;
    }

    $s = db()->prepare("SELECT * FROM users WHERE id = ?");
    $s->execute([$_SESSION['uid']]);
    return $s->fetch() ?: null;
}

function require_login() {
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }

    return $u;
}

function require_admin() {
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        require_once __DIR__ . '/header.php';
        echo '<div class="err">Acces reserve aux administrateurs.</div>';
        require_once __DIR__ . '/footer.php';
        exit;
    }

    return $u;
}
