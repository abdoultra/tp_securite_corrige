<?php
require_once __DIR__ . '/init.php';
start_secure_session();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$db     = db();
$me     = current_user();

if ($action === 'search') {
    $q = trim($_GET['q'] ?? '');
    $stmt = $db->prepare("SELECT id, name, description, price, stock, seller_id FROM products WHERE name LIKE ?");
    $stmt->execute(['%' . $q . '%']);
    json_response($stmt->fetchAll());
}

if (!$me) {
    json_response(['error' => 'Authentification requise.'], 401);
}

if ($action === 'user') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
    if ($id !== (int) $me['id'] && $me['role'] !== 'admin') {
        json_response(['error' => 'Acces refuse.'], 403);
    }

    $stmt = $db->prepare("SELECT id, username, email, role, bio, balance FROM users WHERE id = ?");
    $stmt->execute([$id]);
    json_response($stmt->fetch() ?: null);
}

if ($action === 'users') {
    if ($me['role'] !== 'admin') {
        json_response(['error' => 'Acces refuse.'], 403);
    }

    $rows = $db->query("SELECT id, username, email, role, bio, balance FROM users")->fetchAll();
    json_response($rows);
}

if ($action === 'orders') {
    $uid = filter_input(INPUT_GET, 'uid', FILTER_VALIDATE_INT) ?: (int) $me['id'];
    if ($uid !== (int) $me['id'] && $me['role'] !== 'admin') {
        json_response(['error' => 'Acces refuse.'], 403);
    }

    $stmt = $db->prepare("SELECT * FROM orders WHERE user_id = ?");
    $stmt->execute([$uid]);
    json_response($stmt->fetchAll());
}

if ($action === 'transfer' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $to     = filter_input(INPUT_POST, 'to_id', FILTER_VALIDATE_INT) ?: 0;
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);

    if ($amount === false || $amount <= 0) {
        json_response(['error' => 'Montant invalide.'], 400);
    }

    try {
        $db->beginTransaction();

        $stmt = $db->prepare('SELECT balance FROM users WHERE id = ?');
        $stmt->execute([$me['id']]);
        $from = $stmt->fetch();

        $stmt = $db->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([$to]);
        $recipient = $stmt->fetch();

        if (!$recipient) {
            throw new RuntimeException('Destinataire introuvable.');
        }
        if ((float) $from['balance'] < $amount) {
            throw new RuntimeException('Solde insuffisant.');
        }

        $db->prepare("UPDATE users SET balance = balance - ? WHERE id = ?")->execute([$amount, $me['id']]);
        $db->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$amount, $to]);
        $db->commit();

        json_response(['status' => 'ok', 'transferred' => $amount]);
    } catch (Throwable $ex) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        json_response(['error' => $ex->getMessage()], 400);
    }
}

if ($action === 'delete_all_reviews' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if ($me['role'] !== 'admin') {
        json_response(['error' => 'Acces refuse.'], 403);
    }

    $pid = filter_input(INPUT_POST, 'pid', FILTER_VALIDATE_INT) ?: 0;
    $stmt = $db->prepare("DELETE FROM reviews WHERE product_id = ?");
    $stmt->execute([$pid]);
    json_response(['status' => 'ok']);
}

json_response(['error' => 'Action inconnue', 'actions' => ['search', 'user', 'users', 'orders', 'transfer', 'delete_all_reviews']], 404);
