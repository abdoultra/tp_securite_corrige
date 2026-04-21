<?php
$title = 'Connexion';
require_once 'header.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_matches($user, $password)) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        redirect('index.php');
    }

    $error = "Identifiants incorrects.";
}
?>
<div class="card" style="max-width:400px;margin:0 auto">
  <h1>🔑 Connexion</h1>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <?= csrf_field() ?>
    <label style="font-size:13px">Nom d'utilisateur</label>
    <input type="text" name="username" autocomplete="username" required>
    <label style="font-size:13px">Mot de passe</label>
    <input type="password" name="password" autocomplete="current-password" required>
    <button class="btn" style="width:100%" type="submit">Se connecter</button>
  </form>
  <hr>
  <p style="font-size:13px;color:#888;text-align:center">
    Pas de compte ? <a href="register.php">S'inscrire</a>
  </p>
  <p style="font-size:11px;color:#bbb;margin-top:8px;text-align:center">
    alice/alice123 — bob/bob123 — admin/admin
  </p>
</div>
<?php require_once 'footer.php'; ?>
