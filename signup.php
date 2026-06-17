<?php
session_start();
require_once "config/database.php";

$error = "";
$success = "";
$nom = $email = $tel = $lieu = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die("Requête invalide.");
    }

    $nom   = trim($_POST['nom'] ?? '');
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $pwd   = $_POST['password'] ?? '';
    $pwd2  = $_POST['password2'] ?? '';
    $tel   = trim($_POST['tel'] ?? '');
    $lieu  = trim($_POST['lieu'] ?? '');

    if (mb_strlen($nom) < 2) {
        $error = "Le nom doit faire au moins 2 caractères.";
    } elseif (!$email) {
        $error = "Adresse email invalide.";
    } elseif (strlen($pwd) < 6) {
        $error = "Le mot de passe doit faire au moins 6 caractères.";
    } elseif ($pwd !== $pwd2) {
        $error = "Les mots de passe ne correspondent pas.";
    } else {
        $stmt = $pdo->prepare("SELECT idUtilisateur FROM user WHERE emailUtilisateur = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = "Un compte existe déjà avec cet email.";
        } else {
            $hash = password_hash($pwd, PASSWORD_DEFAULT);
            $telInt = $tel !== '' && ctype_digit($tel) ? (int)$tel : null;
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO user (nomUtilisateur, emailUtilisateur, mdp, telUtilisateur, lieuResidence, roles, actif)
                     VALUES (?, ?, ?, ?, ?, 'utilisateur', 1)"
                );
                $ins->execute([$nom, $email, $hash, $telInt, $lieu]);
                $success = "Compte créé avec succès. Vous pouvez vous connecter.";
                $nom = $email = $tel = $lieu = "";
            } catch (PDOException $e) {
                $error = "Erreur lors de la création du compte.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Créer un compte · GEEK APPLI</title>
<link rel="stylesheet" href="css/font-awesome.css">
<link rel="stylesheet" href="css/modern.css">
<script>
    (function(){
        const t = localStorage.getItem('geek-theme');
        if (t === 'dark') document.documentElement.setAttribute('data-theme','dark');
    })();
</script>
</head>
<body>

<div class="auth">

    <div class="auth-brand">
        <div class="auth-brand-bg"></div>

        <div class="auth-brand-top">
            <div class="auth-logo">
                <span class="brand-mark">G</span>
                <span>GEEK APPLI</span>
            </div>
        </div>

        <div class="auth-tagline">
            <h1>Rejoignez<br>l'aventure.</h1>
            <p>Créez votre compte gratuitement et accédez à un outil de gestion commerciale complet, propulsé par l'IA.</p>

            <ul class="auth-features">
                <li><i class="fa fa-check"></i> Compte créé en moins d'une minute</li>
                <li><i class="fa fa-shield"></i> Vos données restent chez vous (WAMP local)</li>
                <li><i class="fa fa-magic"></i> Assistant IA inclus dès l'inscription</li>
                <li><i class="fa fa-rocket"></i> Tableau de bord intelligent immédiat</li>
            </ul>
        </div>

        <p class="auth-quote">© <?= date('Y') ?> GEEK APPLI · Conçu pour les pros.</p>
    </div>

    <div class="auth-form-wrap">
        <form class="auth-form" method="POST" autocomplete="off">
            <h2>Créer un compte</h2>
            <p class="sub">Quelques infos suffisent pour commencer.</p>

            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <?php if ($error): ?>
            <div class="alert"><i class="fa fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
            <div class="alert" style="background:var(--success-bg);border-color:#bbf7d0;color:var(--success-fg);animation:none;">
                <i class="fa fa-check-circle"></i> <?= htmlspecialchars($success) ?>
                — <a href="index.php" style="color:inherit; text-decoration:underline;">Se connecter</a>
            </div>
            <?php endif; ?>

            <div class="field has-icon">
                <label for="nomInput">Nom complet</label>
                <input id="nomInput" type="text" name="nom" class="form-control"
                       placeholder="Jean Dupont"
                       value="<?= htmlspecialchars($nom) ?>" required>
                <i class="fa fa-user-o"></i>
            </div>

            <div class="field has-icon">
                <label for="emailInput">Adresse email</label>
                <input id="emailInput" type="email" name="email" class="form-control"
                       placeholder="vous@exemple.com"
                       value="<?= htmlspecialchars($email) ?>" required>
                <i class="fa fa-envelope-o"></i>
            </div>

            <div class="form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <div class="field has-icon">
                    <label for="telInput">Téléphone</label>
                    <input id="telInput" type="tel" name="tel" class="form-control"
                           placeholder="77 000 00 00"
                           value="<?= htmlspecialchars($tel) ?>">
                    <i class="fa fa-phone"></i>
                </div>
                <div class="field has-icon">
                    <label for="lieuInput">Ville</label>
                    <input id="lieuInput" type="text" name="lieu" class="form-control"
                           placeholder="Dakar"
                           value="<?= htmlspecialchars($lieu) ?>">
                    <i class="fa fa-map-marker"></i>
                </div>
            </div>

            <div class="field has-icon">
                <label for="passwordInput">Mot de passe</label>
                <input id="passwordInput" type="password" name="password" class="form-control"
                       placeholder="••••••••" required minlength="6">
                <i class="fa fa-lock"></i>
            </div>

            <div class="field has-icon">
                <label for="password2Input">Confirmer le mot de passe</label>
                <input id="password2Input" type="password" name="password2" class="form-control"
                       placeholder="••••••••" required minlength="6">
                <i class="fa fa-lock"></i>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn">
                <span>Créer mon compte</span>
                <i class="fa fa-arrow-right" style="font-size:11px;"></i>
            </button>

            <p class="auth-foot">
                Déjà un compte ? <a href="index.php">Se connecter</a>
            </p>
        </form>
    </div>

</div>

<script>
    document.querySelector('.auth-form').addEventListener('submit', function() {
        const btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner" style="border-color: rgba(255,255,255,0.3); border-top-color: #fff;"></span> Création…';
    });
</script>

</body>
</html>
