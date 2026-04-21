# Audit de securite - VulnShop

## Resume executif

VulnShop contenait plusieurs failles critiques typiques d'une application PHP pedagogique: injections SQL, XSS stockees et reflechies, CSRF, mots de passe haches en MD5, API non protegee, contournement d'autorisation dans l'administration, IDOR sur les profils et commandes, upload dangereux et logique metier fragile sur les achats. Ces failles permettaient de contourner l'authentification, lire ou modifier les donnees d'autres utilisateurs, executer du JavaScript dans le navigateur des victimes, modifier les roles, supprimer des donnees et executer des requetes SQL arbitraires via l'API.

Les corrections appliquent les bonnes pratiques suivantes: requetes preparees, echappement de sortie avec `htmlspecialchars`, tokens CSRF, controle d'acces serveur, `password_hash` / `password_verify`, sessions durcies, suppression des endpoints dangereux, validation stricte des entrees, transactions pour les achats et restriction des uploads.

## Tableau de synthese

| # | Severite | Type | Fichier(s) | Impact |
|---|---|---|---|---|
| 1 | Critique | Injection SQL | `login.php` | Contournement d'authentification |
| 2 | Critique | Injection SQL | `search.php`, `product.php`, `profile.php`, `messages.php`, `sell.php`, `admin.php`, `api.php` | Lecture/modification/suppression de donnees |
| 3 | Critique | API non protegee | `api.php` | Exposition des utilisateurs, commandes, transferts, requetes SQL arbitraires |
| 4 | Critique | Controle d'acces admin casse | `admin.php` | Un non-admin pouvait atteindre la logique admin |
| 5 | Elevee | XSS stockee/reflechie | `search.php`, `product.php`, `profile.php`, `messages.php`, `admin.php` | Execution JavaScript chez les utilisateurs |
| 6 | Elevee | CSRF | Tous les formulaires POST, `logout.php`, `api.php` | Actions forcees depuis un site tiers |
| 7 | Elevee | Stockage mots de passe | `init.php`, `login.php`, `register.php`, `profile.php` | Hash MD5 cassable rapidement |
| 8 | Elevee | IDOR | `profile.php`, `api.php` | Consultation des profils/commandes d'autres utilisateurs |
| 9 | Elevee | Autorisation vendeur absente | `sell.php` | Modification/suppression de produits d'autres vendeurs |
| 10 | Elevee | Upload dangereux | `sell.php` | Upload de fichier arbitraire, risque de webshell |
| 11 | Moyenne | Logique achat fragile | `product.php` | Stock/solde incoherents, coupon manipulable |
| 12 | Moyenne | Sessions/headers faibles | `header.php`, `init.php` | Vol/abus de session plus facile |

## Detail des failles et corrections

### 1. Injection SQL dans la connexion

Code vulnerable initial:

```php
$query = "SELECT * FROM users WHERE username='$username' AND password='" . md5($password) . "'";
$user  = db()->query($query)->fetch(PDO::FETCH_ASSOC);
```

Cause: `username` est concatene directement dans la requete SQL.

Scenario d'exploitation: un attaquant pouvait tester un identifiant comme `' OR 1=1 --` pour modifier la clause `WHERE`.

Impact: contournement possible de l'authentification.

Correction appliquee:

- requete preparee `SELECT * FROM users WHERE username = ?`;
- verification du mot de passe avec `password_verify`;
- regeneration de session avec `session_regenerate_id(true)`.

### 2. Injections SQL multiples

Fichiers concernes:

- `search.php`: recherche et tri concatenaient `q` et `sort`;
- `product.php`: `id`, coupon et avis utilisaient des donnees non parametrees;
- `profile.php`: `uid`, `bio`, `email`, mot de passe etaient injectables;
- `messages.php`: recherche du destinataire par `username`;
- `sell.php`: suppression et modification de prix par `pid`;
- `admin.php`: actions admin sur utilisateurs, produits, avis, soldes;
- `api.php`: plusieurs endpoints concatenaient des parametres.

Impact: lecture ou modification de donnees, suppression d'enregistrements, elevation de privileges selon la requete touchee.

Corrections appliquees:

- remplacement par `prepare()` + `execute([...])`;
- conversion des identifiants en entiers avec `FILTER_VALIDATE_INT`;
- whitelist pour le tri (`name`, `price`);
- suppression de l'endpoint `raw_query`.

### 3. API non protegee et endpoint `raw_query`

Code vulnerable initial:

```php
if ($action === 'raw_query') {
    $sql  = $_GET['sql'] ?? '';
    $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($rows);
}
```

Cause: l'API acceptait une requete SQL arbitraire depuis l'URL.

Impact: compromission totale de la base SQLite.

Corrections appliquees:

- suppression de `raw_query`;
- authentification obligatoire pour les donnees personnelles;
- admin obligatoire pour la liste globale des utilisateurs;
- transfert d'argent limite a l'utilisateur connecte;
- actions destructrices en POST avec CSRF.

### 4. Controle d'acces admin insuffisant

Code vulnerable initial:

```php
if ($me['role'] !== 'admin') {
    echo '<div class="err">Accès réservé aux administrateurs.</div>';
}
```

Cause: le script affichait une erreur mais continuait a executer la page.

Impact: un utilisateur non-admin pouvait atteindre la logique et potentiellement executer des actions admin.

Correction appliquee:

- ajout de `require_admin()`;
- reponse HTTP 403 et arret immediat du script si l'utilisateur n'est pas admin.

### 5. XSS stockee et reflechie

Exemples vulnerables initiaux:

```php
<input type="text" name="q" value="<?= $q ?>">
<?= $rv['content'] ?>
<?= $m['content'] ?>
<?= $user['bio'] ?>
```

Cause: des donnees utilisateur etaient affichees sans echappement HTML.

Impact: un attaquant pouvait injecter du JavaScript dans un avis, une bio, un message ou une recherche.

Correction appliquee:

- fonction centrale `e()` dans `init.php`;
- echappement de toutes les sorties variables;
- CSP de base via `security_headers()`.

### 6. CSRF sur les actions sensibles

Formulaires concernes:

- login/register;
- achat et avis produit;
- modification profil, changement mot de passe, suppression compte;
- messages;
- ajout/modification/suppression produit;
- actions admin;
- logout;
- actions POST de l'API.

Cause: absence de token anti-CSRF.

Impact: un site tiers pouvait forcer une action avec la session de la victime.

Correction appliquee:

- generation d'un token en session avec `csrf_token()`;
- inclusion via `csrf_field()`;
- verification serveur avec `require_csrf()`.

### 7. Mots de passe en MD5

Code vulnerable initial:

```php
md5('alice123')
md5($p)
md5($np)
```

Cause: MD5 est rapide, non adapte aux mots de passe et cassable par dictionnaire/rainbow tables.

Impact: si la base est volee, les mots de passe sont faciles a retrouver.

Correction appliquee:

- nouveaux mots de passe haches avec `password_hash`;
- verification avec `password_verify`;
- migration transparente des anciens MD5 lors de la connexion.

### 8. IDOR sur profils et commandes

Code vulnerable initial:

```php
$uid = $_GET['uid'] ?? $me['id'];
$user = $db->query("SELECT * FROM users WHERE id = $uid")->fetch(PDO::FETCH_ASSOC);
```

Cause: un utilisateur pouvait choisir n'importe quel `uid`.

Impact: consultation des emails, soldes, bios et commandes d'autres comptes.

Correction appliquee:

- un utilisateur normal ne peut voir que son profil;
- un admin peut consulter les profils depuis l'administration;
- les requetes API `user` et `orders` appliquent la meme regle.

### 9. Autorisation vendeur absente

Code vulnerable initial:

```php
$db->query("DELETE FROM products WHERE id=$pid");
$db->query("UPDATE products SET price=$newprice WHERE id=$pid");
```

Cause: aucune verification que le produit appartient au vendeur connecte.

Impact: un vendeur pouvait modifier ou supprimer les produits d'un autre vendeur.

Correction appliquee:

- requetes limitees par `WHERE id = ? AND seller_id = ?`;
- validation du prix et de l'identifiant produit.

### 10. Upload dangereux

Code vulnerable initial:

```php
$filename = $_FILES['image']['name'];
move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/uploads/' . $filename);
```

Cause: nom original conserve, absence de controle MIME, extension non verifiee.

Impact: upload arbitraire, ecrasement de fichier, risque de webshell si le serveur execute le fichier.

Correction appliquee:

- formats limites a JPG, PNG et WebP;
- detection MIME;
- nom aleatoire avec `random_bytes`;
- creation controlee du dossier `uploads`.

### 11. Logique achat/coupon fragile

Problemes initiaux:

- coupon recherche par SQL concatene;
- stock et solde modifies sans transaction;
- aucune protection contre des incoherences en cas d'erreur entre deux updates.

Impact: stock negatif, solde incoherent, coupon applique de maniere non fiable.

Correction appliquee:

- transaction autour de l'achat;
- relecture du produit et de l'utilisateur pendant la transaction;
- validation du stock et du solde;
- requetes preparees pour coupon, commande, solde et stock.

### 12. Sessions et headers de securite

Problemes initiaux:

- cookie de session sans options explicites;
- absence de headers defensifs;
- pas de regeneration d'ID de session apres login.

Correction appliquee:

- `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS;
- `session_regenerate_id(true)` apres connexion;
- `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, CSP simple.

## Corrections principales realisees

- `init.php`: helpers securite, sessions, CSRF, echappement, password hashing, migration MD5.
- `header.php`: demarrage securise de session, headers, logout en POST.
- `login.php` / `register.php`: prepared statements, CSRF, `password_hash`.
- `search.php`: SQL preparee, tri whiteliste, sortie echappee.
- `product.php`: id valide, achat transactionnel, coupon prepare, avis echappes, CSRF.
- `profile.php`: protection IDOR, updates preparees, hash mot de passe, CSRF.
- `messages.php`: destinataire prepare, messages echappes, CSRF.
- `sell.php`: droits vendeur, upload restreint, requetes preparees, CSRF.
- `admin.php`: vrai blocage non-admin, actions preparees, CSRF, hash non affiche.
- `api.php`: raw query supprime, authentification/autorisation, POST+CSRF pour actions sensibles.

## Bonnes pratiques retenues

1. Toute entree utilisateur qui va en SQL doit passer par une requete preparee.
2. Toute donnee affichee en HTML doit etre echappee au moment de l'affichage.
3. Toute action qui modifie l'etat doit etre en POST et protegee par CSRF.
4. Le controle d'acces doit etre fait cote serveur, avant la logique metier.
5. Les mots de passe doivent etre haches avec `password_hash`, jamais MD5/SHA1.
6. Une API doit appliquer les memes controles que l'interface web.
7. Les fichiers uploades doivent etre limites, renommes et stockes prudemment.
8. Les operations financieres ou de stock doivent etre transactionnelles.
