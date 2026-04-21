<?php
$title = 'Produit';
require_once 'header.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;

$stmt = db()->prepare(
    "SELECT p.*, u.username as seller, u.email as seller_email
     FROM products p JOIN users u ON p.seller_id = u.id
     WHERE p.id = ?"
);
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    echo '<div class="err">Produit introuvable.</div>';
    require_once 'footer.php';
    exit;
}

$ok = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $me) {
    require_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'buy') {
        $qty    = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT) ?: 0;
        $coupon = trim($_POST['coupon'] ?? '');
        $pdo    = db();

        if ($qty < 1) {
            $error = "Quantité invalide.";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
                $stmt->execute([$id]);
                $freshProduct = $stmt->fetch();

                $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
                $stmt->execute([$me['id']]);
                $freshUser = $stmt->fetch();

                if (!$freshProduct) {
                    throw new RuntimeException("Produit introuvable.");
                }

                if ($qty > (int) $freshProduct['stock']) {
                    throw new RuntimeException("Quantité invalide.");
                }

                $total = (float) $freshProduct['price'] * $qty;

                if ($coupon !== '') {
                    $stmt = $pdo->prepare('SELECT * FROM coupons WHERE code = ? AND used = 0');
                    $stmt->execute([$coupon]);
                    $c = $stmt->fetch();

                    if ($c) {
                        $total = $total * (1 - ((float) $c['discount'] / 100));
                        $stmt = $pdo->prepare('UPDATE coupons SET used = 1 WHERE id = ? AND used = 0');
                        $stmt->execute([$c['id']]);
                    }
                }

                if ((float) $freshUser['balance'] < $total) {
                    throw new RuntimeException("Solde insuffisant.");
                }

                $pdo->prepare('INSERT INTO orders (user_id, product_id, quantity, total) VALUES (?, ?, ?, ?)')
                    ->execute([$me['id'], $id, $qty, $total]);
                $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ?')
                    ->execute([$total, $me['id']]);
                $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')
                    ->execute([$qty, $id]);

                $pdo->commit();
                $ok = "Commande passée ! Total : " . number_format($total, 2) . "€";
                $me = current_user();

                $stmt = $pdo->prepare(
                    "SELECT p.*, u.username as seller, u.email as seller_email
                     FROM products p JOIN users u ON p.seller_id = u.id
                     WHERE p.id = ?"
                );
                $stmt->execute([$id]);
                $product = $stmt->fetch();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $ex->getMessage();
            }
        }
    }

    if ($action === 'review') {
        $content = trim($_POST['content'] ?? '');
        $rating  = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT) ?: 5;
        $rating  = max(1, min(5, $rating));

        if ($content !== '') {
            db()->prepare("INSERT INTO reviews (product_id,user_id,content,rating) VALUES (?,?,?,?)")
               ->execute([$id, $me['id'], $content, $rating]);
            redirect("product.php?id=$id");
        }
    }
}

$stmt = db()->prepare(
    "SELECT r.*, u.username FROM reviews r
     JOIN users u ON r.user_id = u.id
     WHERE r.product_id = ? ORDER BY r.created_at DESC"
);
$stmt->execute([$id]);
$reviews = $stmt->fetchAll();

$avg = count($reviews) ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : null;
?>

<div class="card">
  <h1><?= e($product['name']) ?></h1>
  <p style="color:#666;margin-bottom:12px"><?= e($product['description']) ?></p>
  <div class="price"><?= number_format((float) $product['price'], 2) ?> €</div>
  <p class="meta" style="margin:8px 0">
    Stock : <?= (int) $product['stock'] ?> —
    Vendeur : <?= e($product['seller']) ?> (<?= e($product['seller_email']) ?>) —
    <?php if ($avg): ?><span class="stars"><?= str_repeat('★', (int) $avg) ?></span> <?= e($avg) ?>/5<?php endif; ?>
  </p>

  <?php if ($ok): ?><div class="ok"><?= e($ok) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

  <?php if ($me): ?>
  <form method="POST" style="margin-top:14px">
    <?= csrf_field() ?>
    <div style="display:flex;gap:10px;align-items:center">
      <input type="number" name="qty" value="1" min="1" max="<?= (int) $product['stock'] ?>" style="width:80px;margin:0">
      <input type="text" name="coupon" placeholder="Code promo" style="width:160px;margin:0">
      <button class="btn btn-green" name="action" value="buy" type="submit">🛒 Acheter</button>
    </div>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>⭐ Avis clients (<?= count($reviews) ?>)</h2>

  <?php foreach ($reviews as $rv): ?>
  <div style="border-bottom:1px solid #eee;padding:10px 0">
    <p class="meta">
      <strong><?= e($rv['username']) ?></strong> —
      <span class="stars"><?= str_repeat('★', (int) $rv['rating']) ?></span> —
      <?= e($rv['created_at']) ?>
    </p>
    <div style="margin-top:6px"><?= e($rv['content']) ?></div>
  </div>
  <?php endforeach; ?>

  <?php if ($me): ?>
  <form method="POST" style="margin-top:16px">
    <?= csrf_field() ?>
    <label style="font-size:13px">Note</label>
    <select name="rating" style="width:auto;margin-bottom:10px">
      <?php for ($i = 5; $i >= 1; $i--): ?>
        <option value="<?= $i ?>"><?= str_repeat('★', $i) ?></option>
      <?php endfor; ?>
    </select>
    <textarea name="content" placeholder="Votre avis..." required></textarea>
    <button class="btn" name="action" value="review" type="submit">Publier</button>
  </form>
  <?php else: ?>
    <p style="color:#888;font-size:13px;margin-top:10px"><a href="login.php">Connectez-vous</a> pour laisser un avis.</p>
  <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
