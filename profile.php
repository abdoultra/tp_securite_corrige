<?php
$title = 'Profil';
require_once 'header.php';
$me = require_login();

$uid = filter_input(INPUT_GET, 'uid', FILTER_VALIDATE_INT) ?: (int) $me['id'];
$db  = db();

if ($uid !== (int) $me['id'] && $me['role'] !== 'admin') {
    http_response_code(403);
    echo '<div class="err">Accès refusé.</div>';
    require_once 'footer.php';
    exit;
}

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) {
    echo '<div class="err">Utilisateur introuvable.</div>';
    require_once 'footer.php';
    exit;
}

$ok = $error = '';
$is_own = ((int) $me['id'] === $uid);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_own) {
    require_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        $bio   = trim($_POST['bio'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Adresse email invalide.";
        } else {
            $stmt = $db->prepare("UPDATE users SET bio = ?, email = ? WHERE id = ?");
            $stmt->execute([$bio, $email, $me['id']]);
            $ok = "Profil mis à jour.";
        }
    }

    if ($action === 'password') {
        $np = $_POST['new_password'] ?? '';
        if (strlen($np) >= 8) {
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([password_hash_secure($np), $me['id']]);
            $ok = "Mot de passe modifié.";
        } else {
            $error = "Mot de passe trop court.";
        }
    }

    if ($action === 'delete') {
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$me['id']]);
        $_SESSION = [];
        session_destroy();
        redirect('index.php');
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$uid]);
    $user = $stmt->fetch();
}

$stmt = $db->prepare(
    "SELECT o.*, p.name as product_name FROM orders o
     JOIN products p ON o.product_id = p.id
     WHERE o.user_id = ? ORDER BY o.created_at DESC"
);
$stmt->execute([$uid]);
$orders = $stmt->fetchAll();
?>

<div class="card">
  <h1>👤 Profil de <?= e($user['username']) ?></h1>
  <?php if ($ok): ?><div class="ok"><?= e($ok) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

  <p><strong>Email :</strong> <?= e($user['email']) ?></p>
  <p><strong>Rôle :</strong> <?= e($user['role']) ?></p>
  <p><strong>Solde :</strong> <?= number_format((float) $user['balance'], 2) ?> €</p>
  <p><strong>Bio :</strong></p>
  <div style="background:#f8f8f8;padding:10px;border-radius:5px;margin-top:6px">
    <?= $user['bio'] !== '' ? e($user['bio']) : '<em style="color:#aaa">Aucune bio.</em>' ?>
  </div>
</div>

<?php if ($is_own): ?>
<div class="card">
  <h2>✏️ Modifier mon profil</h2>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <label style="font-size:13px">Email</label>
    <input type="email" name="email" value="<?= e($user['email']) ?>" required>
    <label style="font-size:13px">Bio</label>
    <textarea name="bio"><?= e($user['bio']) ?></textarea>
    <button class="btn" type="submit">💾 Enregistrer</button>
  </form>
  <hr>
  <h2>🔑 Changer le mot de passe</h2>
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <input type="password" name="new_password" placeholder="Nouveau mot de passe" required>
    <button class="btn" type="submit">Modifier</button>
  </form>
  <hr>
  <h2 style="color:#c0392b">⚠️ Zone dangereuse</h2>
  <form method="POST" onsubmit="return confirm('Supprimer votre compte ?')">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete">
    <button class="btn btn-red" type="submit">🗑 Supprimer mon compte</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>📦 Commandes (<?= count($orders) ?>)</h2>
  <?php if ($orders): ?>
  <table>
    <tr><th>Produit</th><th>Qté</th><th>Total</th><th>Date</th></tr>
    <?php foreach ($orders as $o): ?>
    <tr>
      <td><?= e($o['product_name']) ?></td>
      <td><?= (int) $o['quantity'] ?></td>
      <td><?= number_format((float) $o['total'], 2) ?> €</td>
      <td><?= e($o['created_at']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php else: ?>
    <p style="color:#888">Aucune commande.</p>
  <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
