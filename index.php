<?php
session_start();
require_once "config/database.php";

$error = "";
$email = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!empty($_COOKIE['rememberedEmail'])) {
    $email = htmlspecialchars($_COOKIE['rememberedEmail']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Requête invalide.");
    }

    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['rememberMe']);

    if (!$email || empty($password)) {
        $error = "Veuillez remplir tous les champs.";
    } else {
        $stmt = $pdo->prepare("SELECT idUtilisateur, mdp FROM user WHERE emailUtilisateur = ?");
        $stmt->execute([$email]);
        $userData = $stmt->fetch();

        if ($userData && password_verify($password, $userData['mdp'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userData['idUtilisateur'];
            $_SESSION['last_activity'] = time();

            if ($remember) {
                setcookie("rememberedEmail", $email, time() + (30*24*60*60), "/");
            } else {
                setcookie("rememberedEmail", "", time() - 3600, "/");
            }

            header("Location: accueil.php");
            exit();
        } else {
            $error = "Email ou mot de passe incorrect.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connexion · GEEK APPLI</title>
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

    <!-- ========== PANNEAU HERO (gauche) ========== -->
    <div class="auth-brand">
        <div class="auth-brand-bg"></div>

        <div class="auth-brand-top">
            <div class="auth-logo">
                <span class="brand-mark">G</span>
                <span>GEEK APPLI</span>
            </div>
        </div>

        <div class="auth-tagline">
            <h1>Pilotez votre activité,<br>simplement.</h1>
            <p>Tableau de bord unifié pour vos stocks, ventes, finances et formations — propulsé par une IA qui analyse vos données en temps réel.</p>

            <ul class="auth-features">
                <li><i class="fa fa-magic"></i> Assistant IA intégré — anomalies, prédictions, recommandations</li>
                <li><i class="fa fa-line-chart"></i> Dashboard intelligent — KPIs, sparklines, tendances</li>
                <li><i class="fa fa-cube"></i> Gestion stock FIFO/CUMP avec alertes de rupture</li>
                <li><i class="fa fa-file-text-o"></i> Factures pro, exports Excel & PDF en un clic</li>
            </ul>
        </div>

        <p class="auth-quote">© <?= date('Y') ?> GEEK APPLI · Conçu pour les pros.</p>
    </div>

    <!-- ========== PANNEAU FORMULAIRE (droite) ========== -->
    <div class="auth-form-wrap">
        <form class="auth-form" method="POST" autocomplete="on">
            <h2>Bon retour 👋</h2>
            <p class="sub">Connectez-vous pour accéder à votre tableau de bord.</p>

            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <?php if($error): ?>
            <div class="alert">
                <i class="fa fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <div class="field has-icon">
                <label for="emailInput">Adresse email</label>
                <input id="emailInput" type="email" name="email" class="form-control"
                       placeholder="vous@exemple.com"
                       value="<?= htmlspecialchars($email) ?>"
                       autocomplete="email" required autofocus>
                <i class="fa fa-envelope-o"></i>
            </div>

            <div class="field has-icon">
                <label for="passwordInput">Mot de passe</label>
                <input id="passwordInput" type="password" name="password" class="form-control"
                       placeholder="••••••••"
                       autocomplete="current-password" required>
                <i class="fa fa-lock"></i>
                <button type="button" class="field-toggle" id="togglePwd" aria-label="Afficher / masquer">
                    <i class="fa fa-eye"></i>
                </button>
            </div>

            <div class="field-row">
                <label class="remember">
                    <input type="checkbox" name="rememberMe" <?= $email ? "checked" : "" ?>>
                    Se souvenir de moi
                </label>
                <a href="#" tabindex="0">Mot de passe oublié ?</a>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn">
                <span>Se connecter</span>
                <i class="fa fa-arrow-right" style="font-size:11px;"></i>
            </button>

            <p class="auth-foot">
                Pas encore de compte ? <a href="signup.php">Créer un compte</a>
            </p>
        </form>
    </div>

</div>

<script>
    // Toggle password show/hide
    document.getElementById('togglePwd').addEventListener('click', function() {
        const pwd = document.getElementById('passwordInput');
        const icon = this.querySelector('i');
        if (pwd.type === 'password') {
            pwd.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            pwd.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    });

    // Loader sur le submit
    document.querySelector('.auth-form').addEventListener('submit', function() {
        const btn = document.getElementById('submitBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner" style="border-color: rgba(255,255,255,0.3); border-top-color: #fff;"></span> Connexion…';
    });
</script>

</body>
</html>
