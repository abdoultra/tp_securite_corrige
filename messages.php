<?php
$title = 'Messages';
require_once 'header.php';
$me = require_login();
$db = db();

$ok = $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $to_name = trim($_POST['to'] ?? '');
    $content = trim($_POST['content'] ?? '');

    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$to_name]);
    $to = $stmt->fetch();

    if (!$to) {
        $error = "Utilisateur introuvable.";
    } elseif ($content === '') {
        $error = "Le message ne peut pas être vide.";
    } else {
        $db->prepare("INSERT INTO messages (from_id,to_id,content) VALUES (?,?,?)")
           ->execute([$me['id'], $to['id'], $content]);
        $ok = "Message envoyé à " . e($to['username']) . ".";
    }
}

$stmt = $db->prepare(
    "SELECT m.*, u.username as sender FROM messages m
     JOIN users u ON m.from_id = u.id
     WHERE m.to_id = ?
     ORDER BY m.created_at DESC"
);
$stmt->execute([$me['id']]);
$inbox = $stmt->fetchAll();

$stmt = $db->prepare(
    "SELECT m.*, u.username as recipient FROM messages m
     JOIN users u ON m.to_id = u.id
     WHERE m.from_id = ?
     ORDER BY m.created_at DESC"
);
$stmt->execute([$me['id']]);
$sent = $stmt->fetchAll();
?>
<div class="card">
  <h1>✉️ Messagerie</h1>
  <?php if ($ok): ?><div class="ok"><?= $ok ?></div><?php endif; ?>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>

  <h2>Nouveau message</h2>
  <form method="POST">
    <?= csrf_field() ?>
    <label style="font-size:13px">Destinataire (username)</label>
    <input type="text" name="to" placeholder="ex: alice" required>
    <label style="font-size:13px">Message</label>
    <textarea name="content" placeholder="Votre message..." required></textarea>
    <button class="btn" type="submit">📤 Envoyer</button>
  </form>
</div>

<div class="card">
  <h2>📥 Boîte de réception (<?= count($inbox) ?>)</h2>
  <?php foreach ($inbox as $m): ?>
  <div style="border-bottom:1px solid #eee;padding:10px 0">
    <p class="meta"><strong><?= e($m['sender']) ?></strong> — <?= e($m['created_at']) ?></p>
    <div style="margin-top:6px"><?= e($m['content']) ?></div>
  </div>
  <?php endforeach; ?>
  <?php if (!$inbox): ?><p style="color:#888">Aucun message reçu.</p><?php endif; ?>
</div>

<div class="card">
  <h2>📤 Messages envoyés (<?= count($sent) ?>)</h2>
  <?php foreach ($sent as $m): ?>
  <div style="border-bottom:1px solid #eee;padding:10px 0">
    <p class="meta">À <strong><?= e($m['recipient']) ?></strong> — <?= e($m['created_at']) ?></p>
    <div style="margin-top:6px"><?= e($m['content']) ?></div>
  </div>
  <?php endforeach; ?>
  <?php if (!$sent): ?><p style="color:#888">Aucun message envoyé.</p><?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
