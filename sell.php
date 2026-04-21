<?php
$title = 'Vendre';
require_once 'header.php';
$me = require_login();

$ok = $error = '';
$db = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name  = trim($_POST['name'] ?? '');
        $desc  = trim($_POST['description'] ?? '');
        $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
        $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);

        if ($name === '' || $price === false || $price <= 0 || $stock === false || $stock < 0) {
            $error = "Nom, prix et stock valides obligatoires.";
        } else {
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                $mime = mime_content_type($_FILES['image']['tmp_name']);

                if (!isset($allowed[$mime])) {
                    $error = "Image invalide. Formats acceptés : JPG, PNG, WebP.";
                } else {
                    $uploadDir = __DIR__ . '/uploads';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                    move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . '/' . $filename);
                }
            }

            if ($error === '') {
                $db->prepare("INSERT INTO products (name,description,price,stock,seller_id) VALUES (?,?,?,?,?)")
                   ->execute([$name, $desc, $price, $stock, $me['id']]);
                $ok = "Produit ajouté !";
            }
        }
    }

    if ($action === 'delete') {
        $pid = filter_input(INPUT_POST, 'pid', FILTER_VALIDATE_INT) ?: 0;
        $stmt = $db->prepare("DELETE FROM products WHERE id = ? AND seller_id = ?");
        $stmt->execute([$pid, $me['id']]);
        $ok = $stmt->rowCount() ? "Produit supprimé." : "Produit introuvable ou non autorisé.";
    }

    if ($action === 'update_price') {
        $pid      = filter_input(INPUT_POST, 'pid', FILTER_VALIDATE_INT) ?: 0;
        $newprice = filter_input(INPUT_POST, 'new_price', FILTER_VALIDATE_FLOAT);

        if ($newprice === false || $newprice <= 0) {
            $error = "Prix invalide.";
        } else {
            $stmt = $db->prepare("UPDATE products SET price = ? WHERE id = ? AND seller_id = ?");
            $stmt->execute([$newprice, $pid, $me['id']]);
            $ok = $stmt->rowCount() ? "Prix mis à jour." : "Produit introuvable ou non autorisé.";
        }
    }
}

$stmt = $db->prepare("SELECT * FROM products WHERE seller_id = ?");
$stmt->execute([$me['id']]);
$my_products = $stmt->fetchAll();
?>

<div class="card">
  <h1>🏪 Espace vendeur</h1>
  <?php if ($ok): ?><div class="ok"><?= e($ok) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

  <h2>Ajouter un produit</h2>
  <form method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <label style="font-size:13px">Nom du produit</label>
    <input type="text" name="name" placeholder="Ex: Clé USB 128Go" required>
    <label style="font-size:13px">Description</label>
    <textarea name="description" placeholder="Décrivez votre produit..."></textarea>
    <label style="font-size:13px">Prix (€)</label>
    <input type="number" name="price" step="0.01" min="0.01" required>
    <label style="font-size:13px">Stock initial</label>
    <input type="number" name="stock" min="0" value="10" required>
    <label style="font-size:13px">Image du produit</label>
    <input type="file" name="image" accept="image/png,image/jpeg,image/webp" style="background:none;border:none;padding:0">
    <button class="btn btn-green" type="submit" style="margin-top:6px">➕ Ajouter</button>
  </form>
</div>

<div class="card">
  <h2>Mes produits (<?= count($my_products) ?>)</h2>
  <?php if ($my_products): ?>
  <table>
    <tr><th>Nom</th><th>Prix</th><th>Stock</th><th>Actions</th></tr>
    <?php foreach ($my_products as $p): ?>
    <tr>
      <td><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td>
      <td><?= number_format((float) $p['price'], 2) ?>€</td>
      <td><?= (int) $p['stock'] ?></td>
      <td style="display:flex;gap:6px">
        <form method="POST" style="margin:0;display:flex;gap:4px">
          <?= csrf_field() ?>
          <input type="hidden" name="pid" value="<?= (int) $p['id'] ?>">
          <input type="number" name="new_price" value="<?= e($p['price']) ?>" step="0.01" min="0.01" style="width:80px;padding:3px;font-size:12px;margin:0">
          <button class="btn btn-sm btn-blue" name="action" value="update_price" type="submit">Modifier</button>
        </form>
        <form method="POST" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="pid" value="<?= (int) $p['id'] ?>">
          <button class="btn btn-sm btn-red" name="action" value="delete" type="submit">🗑</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
  <?php else: ?>
    <p style="color:#888">Vous n'avez pas encore de produits.</p>
  <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
