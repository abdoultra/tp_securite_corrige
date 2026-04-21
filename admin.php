<?php
$title = 'Administration';
require_once 'header.php';
$me = require_admin();

$db  = db();
$ok  = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_user') {
        $uid = filter_input(INPUT_POST, 'uid', FILTER_VALIDATE_INT) ?: 0;
        if ($uid === (int) $me['id']) {
            $error = "Vous ne pouvez pas supprimer votre propre compte admin.";
        } else {
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$uid]);
            $ok = "Utilisateur supprimé.";
        }
    }

    if ($action === 'set_role') {
        $uid  = filter_input(INPUT_POST, 'uid', FILTER_VALIDATE_INT) ?: 0;
        $role = $_POST['role'] ?? 'user';
        if (!in_array($role, ['user', 'admin'], true)) {
            $error = "Rôle invalide.";
        } else {
            $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->execute([$role, $uid]);
            $ok = "Rôle mis à jour.";
        }
    }

    if ($action === 'delete_product') {
        $pid = filter_input(INPUT_POST, 'pid', FILTER_VALIDATE_INT) ?: 0;
        $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$pid]);
        $ok = "Produit supprimé.";
    }

    if ($action === 'delete_review') {
        $rid = filter_input(INPUT_POST, 'rid', FILTER_VALIDATE_INT) ?: 0;
        $stmt = $db->prepare("DELETE FROM reviews WHERE id = ?");
        $stmt->execute([$rid]);
        $ok = "Avis supprimé.";
    }

    if ($action === 'add_balance') {
        $uid    = filter_input(INPUT_POST, 'uid', FILTER_VALIDATE_INT) ?: 0;
        $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
        if ($amount === false) {
            $error = "Montant invalide.";
        } else {
            $stmt = $db->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
            $stmt->execute([$amount, $uid]);
            $ok = "Solde modifié.";
        }
    }
}

$users    = $db->query("SELECT id, username, email, role, balance FROM users")->fetchAll();
$products = $db->query("SELECT * FROM products")->fetchAll();
$orders   = $db->query("SELECT o.*, u.username, p.name as product_name FROM orders o JOIN users u ON o.user_id=u.id JOIN products p ON o.product_id=p.id ORDER BY o.created_at DESC")->fetchAll();
$reviews  = $db->query("SELECT r.*, u.username, p.name as product_name FROM reviews r JOIN users u ON r.user_id=u.id JOIN products p ON r.product_id=p.id ORDER BY r.created_at DESC")->fetchAll();
?>

<?php if ($ok): ?><div class="ok"><?= e($ok) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

<div class="card">
  <h1>🔧 Administration</h1>

  <h2>👥 Utilisateurs</h2>
  <table>
    <tr><th>ID</th><th>Username</th><th>Email</th><th>Rôle</th><th>Solde</th><th>Actions</th></tr>
    <?php foreach ($users as $u): ?>
    <tr>
      <td><?= (int) $u['id'] ?></td>
      <td><a href="profile.php?uid=<?= (int) $u['id'] ?>"><?= e($u['username']) ?></a></td>
      <td><?= e($u['email']) ?></td>
      <td><?= e($u['role']) ?></td>
      <td><?= number_format((float) $u['balance'], 2) ?>€</td>
      <td style="display:flex;gap:6px;flex-wrap:wrap">
        <form method="POST" style="margin:0;display:flex;gap:4px">
          <?= csrf_field() ?>
          <input type="hidden" name="uid" value="<?= (int) $u['id'] ?>">
          <select name="role" style="padding:3px;font-size:12px;width:auto;margin:0">
            <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>user</option>
            <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
          </select>
          <button class="btn btn-sm btn-blue" name="action" value="set_role" type="submit">Rôle</button>
        </form>
        <form method="POST" style="margin:0;display:flex;gap:4px">
          <?= csrf_field() ?>
          <input type="hidden" name="uid" value="<?= (int) $u['id'] ?>">
          <input type="number" name="amount" placeholder="€" step="0.01" style="width:60px;padding:3px;font-size:12px;margin:0">
          <button class="btn btn-sm btn-green" name="action" value="add_balance" type="submit">+Solde</button>
        </form>
        <form method="POST" style="margin:0" onsubmit="return confirm('Supprimer ?')">
          <?= csrf_field() ?>
          <input type="hidden" name="uid" value="<?= (int) $u['id'] ?>">
          <button class="btn btn-sm btn-red" name="action" value="delete_user" type="submit">🗑</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>📦 Produits</h2>
  <table>
    <tr><th>ID</th><th>Nom</th><th>Prix</th><th>Stock</th><th>Action</th></tr>
    <?php foreach ($products as $p): ?>
    <tr>
      <td><?= (int) $p['id'] ?></td>
      <td><?= e($p['name']) ?></td>
      <td><?= number_format((float) $p['price'], 2) ?>€</td>
      <td><?= (int) $p['stock'] ?></td>
      <td>
        <form method="POST" style="margin:0" onsubmit="return confirm('Supprimer ?')">
          <?= csrf_field() ?>
          <input type="hidden" name="pid" value="<?= (int) $p['id'] ?>">
          <button class="btn btn-sm btn-red" name="action" value="delete_product" type="submit">🗑</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>💬 Avis récents</h2>
  <table>
    <tr><th>Produit</th><th>Auteur</th><th>Contenu</th><th>Note</th><th>Action</th></tr>
    <?php foreach ($reviews as $rv): ?>
    <tr>
      <td><?= e($rv['product_name']) ?></td>
      <td><?= e($rv['username']) ?></td>
      <td><?= e($rv['content']) ?></td>
      <td><?= (int) $rv['rating'] ?>/5</td>
      <td>
        <form method="POST" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="rid" value="<?= (int) $rv['id'] ?>">
          <button class="btn btn-sm btn-red" name="action" value="delete_review" type="submit">🗑</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>🛍️ Commandes</h2>
  <table>
    <tr><th>ID</th><th>Client</th><th>Produit</th><th>Qté</th><th>Total</th><th>Date</th></tr>
    <?php foreach ($orders as $o): ?>
    <tr>
      <td><?= (int) $o['id'] ?></td>
      <td><?= e($o['username']) ?></td>
      <td><?= e($o['product_name']) ?></td>
      <td><?= (int) $o['quantity'] ?></td>
      <td><?= number_format((float) $o['total'], 2) ?>€</td>
      <td><?= e($o['created_at']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<?php require_once 'footer.php'; ?>
