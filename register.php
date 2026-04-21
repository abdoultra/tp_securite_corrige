<?php
$title = 'Inscription';
require_once 'header.php';

$error = $ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $e = trim($_POST['email'] ?? '');

    if ($u === '' || $p === '' || $e === '') {
        $error = "Tous les champs sont obligatoires.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $u)) {
        $error = "Le nom d'utilisateur doit contenir 3 à 30 lettres, chiffres ou underscores.";
    } elseif (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
        $error = "Adresse email invalide.";
    } elseif (strlen($p) < 8) {
        $error = "Le mot de passe doit contenir au moins 8 caractères.";
    } else {
        try {
            db()->prepare("INSERT INTO users (username,password,email) VALUES (?,?,?)")
               ->execute([$u, password_hash_secure($p), $e]);
            $ok = "Compte créé.";
        } catch (Exception $ex) {
            $error = "Ce nom d'utilisateur ou cet email est déjà utilisé.";
        }
    }
}
?>
<div class="card" style="max-width:400px;margin:0 auto">
  <h1>📋 Inscription</h1>
  <?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
  <?php if ($ok):    ?><div class="ok"><?= e($ok) ?> <a href="login.php">Se connecter</a></div><?php endif; ?>
  <form method="POST">
    <?= csrf_field() ?>
    <label style="font-size:13px">Nom d'utilisateur</label>
    <input type="text" name="username" autocomplete="username" required>
    <label style="font-size:13px">Email</label>
    <input type="email" name="email" autocomplete="email" required>
    <label style="font-size:13px">Mot de passe</label>
    <input type="password" name="password" autocomplete="new-password" required>
    <button class="btn" style="width:100%" type="submit">Créer mon compte</button>
  </form>
</div>
<?php require_once 'footer.php'; ?>
