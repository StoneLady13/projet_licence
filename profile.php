<?php
session_start();
require_once "config/database.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$uid = (int)$_SESSION['user_id'];

/* ================== AJAX BACKEND ================== */
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $resp = function ($s, $e = null, $m = null, $d = null) {
        echo json_encode(['success' => $s, 'errors' => $e, 'message' => $m, 'data' => $d]);
        exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    if ($_GET['action'] === 'update_profile') {
        $errors = [];
        if ($post('nom') === '')                $errors['nom']   = 'Le nom est requis';
        elseif (mb_strlen($post('nom')) < 2)    $errors['nom']   = 'Au moins 2 caractères';
        elseif (mb_strlen($post('nom')) > 180)  $errors['nom']   = 'Maximum 180 caractères';

        if ($post('email') === '')                                  $errors['email'] = "L'email est requis";
        elseif (!filter_var($post('email'), FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Email invalide';
        else {
            $st = $pdo->prepare("SELECT COUNT(*) FROM user WHERE emailUtilisateur = ? AND idUtilisateur <> ?");
            $st->execute([$post('email'), $uid]);
            if ((int)$st->fetchColumn() > 0) $errors['email'] = 'Cet email est déjà utilisé';
        }

        if ($post('tel') !== '' && !preg_match('/^[0-9+\s().-]{6,}$/', $post('tel'))) {
            $errors['tel'] = 'Téléphone invalide';
        }

        if (!empty($errors)) $resp(false, $errors);

        $pdo->prepare("UPDATE user
                       SET nomUtilisateur = ?, emailUtilisateur = ?, telUtilisateur = ?, lieuResidence = ?
                       WHERE idUtilisateur = ?")
            ->execute([
                $post('nom'),
                $post('email'),
                $post('tel') !== '' ? (int)$post('tel') : null,
                $post('lieu') ?: null,
                $uid,
            ]);
        $resp(true, null, 'Profil mis à jour avec succès');
    }

    if ($_GET['action'] === 'change_password') {
        $errors  = [];
        $current = $post('current');
        $new     = $post('new');
        $confirm = $post('confirm');

        if ($current === '')               $errors['current'] = 'Mot de passe actuel requis';
        if ($new === '')                   $errors['new']     = 'Nouveau mot de passe requis';
        elseif (mb_strlen($new) < 6)       $errors['new']     = 'Au moins 6 caractères';
        if ($confirm === '')               $errors['confirm'] = 'Confirmation requise';
        elseif ($confirm !== $new)         $errors['confirm'] = 'Les mots de passe ne correspondent pas';

        if (empty($errors)) {
            $st = $pdo->prepare("SELECT mdp FROM user WHERE idUtilisateur = ?");
            $st->execute([$uid]);
            $hash = $st->fetchColumn();
            if (!$hash || !password_verify($current, $hash)) {
                $errors['current'] = 'Mot de passe actuel incorrect';
            }
        }

        if (!empty($errors)) $resp(false, $errors);

        $pdo->prepare("UPDATE user SET mdp = ? WHERE idUtilisateur = ?")
            ->execute([password_hash($new, PASSWORD_BCRYPT), $uid]);
        $resp(true, null, 'Mot de passe modifié');
    }

    $resp(false, null, 'Action inconnue');
}

/* ============ Stats utilisateur (best-effort) ============ */
$stats = ['ventes' => 0, 'depannages' => 0, 'revenus' => 0];
try { $stats['ventes']     = (int)$pdo->query("SELECT COUNT(*) FROM vente      WHERE idUtilisateur = $uid")->fetchColumn(); } catch (Exception $e) {}
try { $stats['depannages'] = (int)$pdo->query("SELECT COUNT(*) FROM depannage  WHERE idUtilisateur = $uid")->fetchColumn(); } catch (Exception $e) {}
try { $stats['revenus']    = (float)$pdo->query("SELECT COALESCE(SUM(montant),0) FROM revenu WHERE idUtilisateur = $uid")->fetchColumn(); } catch (Exception $e) {}

/* On force le contexte de page pour le header (sidebar / breadcrumb) */
$_GET['page'] = 'profile';
include 'header.php';

$nom      = htmlspecialchars($userData['nomUtilisateur'] ?? '');
$email    = htmlspecialchars($userData['emailUtilisateur'] ?? '');
$tel      = htmlspecialchars((string)($userData['telUtilisateur'] ?? ''));
$lieu     = htmlspecialchars($userData['lieuResidence'] ?? '');
$role     = htmlspecialchars($userData['roles'] ?? 'utilisateur');
$dateConn = htmlspecialchars($userData['dateConn'] ?? '');
$actif    = (int)($userData['actif'] ?? 1);
$letter   = strtoupper(mb_substr($userData['nomUtilisateur'] ?? 'U', 0, 1));
?>

<!-- ============ HERO PROFIL ============ -->
<section class="profile-hero">
    <div class="profile-hero-bg" aria-hidden="true"></div>
    <div class="profile-hero-body">
        <div class="profile-avatar-xl"><?= $letter ?></div>
        <div class="profile-identity">
            <h2 class="profile-name"><?= $nom ?: 'Utilisateur' ?></h2>
            <div class="profile-meta">
                <span class="badge <?= $role === 'admin' ? 'bg-primary' : 'bg-slate' ?>">
                    <i class="fa fa-shield"></i> <?= ucfirst($role) ?>
                </span>
                <?php if ($actif): ?>
                    <span class="badge bg-success"><span class="dot dot-success"></span> Actif</span>
                <?php else: ?>
                    <span class="badge bg-danger">Inactif</span>
                <?php endif; ?>
                <span class="profile-meta-item"><i class="fa fa-envelope-o"></i> <?= $email ?></span>
                <?php if ($lieu): ?>
                    <span class="profile-meta-item"><i class="fa fa-map-marker"></i> <?= $lieu ?></span>
                <?php endif; ?>
                <?php if ($dateConn): ?>
                    <span class="profile-meta-item"><i class="fa fa-clock-o"></i> Dernière connexion : <?= $dateConn ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="profile-quickstats">
            <div class="qs">
                <div class="qs-icon icon-tile-brand"><i class="fa fa-shopping-bag"></i></div>
                <div>
                    <div class="qs-val"><?= number_format($stats['ventes'], 0, ',', ' ') ?></div>
                    <div class="qs-lbl">Ventes</div>
                </div>
            </div>
            <div class="qs">
                <div class="qs-icon icon-tile-info"><i class="fa fa-wrench"></i></div>
                <div>
                    <div class="qs-val"><?= number_format($stats['depannages'], 0, ',', ' ') ?></div>
                    <div class="qs-lbl">Dépannages</div>
                </div>
            </div>
            <div class="qs">
                <div class="qs-icon icon-tile-success"><i class="fa fa-line-chart"></i></div>
                <div>
                    <div class="qs-val"><?= number_format($stats['revenus'], 0, ',', ' ') ?></div>
                    <div class="qs-lbl">Revenus (F)</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============ GRILLE PROFIL ============ -->
<div class="profile-grid">

    <!-- Informations personnelles -->
    <div class="card profile-card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-id-card-o"></i> Informations personnelles</h3>
                <p class="card-sub">Mettez à jour vos coordonnées.</p>
            </div>
        </div>

        <form id="profileForm" novalidate>
            <div class="grid grid-2">
                <div class="field-group">
                    <label>Nom complet <span class="field-required">*</span></label>
                    <input class="form-control" name="nom" value="<?= $nom ?>" maxlength="180" placeholder="Votre nom complet">
                    <div data-error="nom"></div>
                </div>
                <div class="field-group">
                    <label>Email <span class="field-required">*</span></label>
                    <input class="form-control" type="email" name="email" value="<?= $email ?>" placeholder="email@exemple.com">
                    <div data-error="email"></div>
                </div>
            </div>
            <div class="grid grid-2">
                <div class="field-group">
                    <label>Téléphone</label>
                    <input class="form-control" name="tel" value="<?= $tel ?>" placeholder="+221 ...">
                    <div data-error="tel"></div>
                </div>
                <div class="field-group">
                    <label>Lieu de résidence</label>
                    <input class="form-control" name="lieu" value="<?= $lieu ?>" placeholder="Ville / quartier">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-check"></i> Enregistrer les modifications</button>
            </div>
        </form>
    </div>

    <!-- Sécurité -->
    <div class="card profile-card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-lock"></i> Sécurité</h3>
                <p class="card-sub">Choisissez un mot de passe robuste (au moins 6 caractères).</p>
            </div>
        </div>

        <form id="passwordForm" novalidate>
            <div class="field-group">
                <label>Mot de passe actuel <span class="field-required">*</span></label>
                <div class="pwd-wrap">
                    <input class="form-control" type="password" name="current" autocomplete="current-password">
                    <button type="button" class="pwd-toggle" data-target="current"><i class="fa fa-eye"></i></button>
                </div>
                <div data-error="current"></div>
            </div>
            <div class="grid grid-2">
                <div class="field-group">
                    <label>Nouveau mot de passe <span class="field-required">*</span></label>
                    <div class="pwd-wrap">
                        <input class="form-control" type="password" name="new" autocomplete="new-password" minlength="6">
                        <button type="button" class="pwd-toggle" data-target="new"><i class="fa fa-eye"></i></button>
                    </div>
                    <div data-error="new"></div>
                </div>
                <div class="field-group">
                    <label>Confirmer <span class="field-required">*</span></label>
                    <div class="pwd-wrap">
                        <input class="form-control" type="password" name="confirm" autocomplete="new-password" minlength="6">
                        <button type="button" class="pwd-toggle" data-target="confirm"><i class="fa fa-eye"></i></button>
                    </div>
                    <div data-error="confirm"></div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa fa-key"></i> Modifier le mot de passe</button>
            </div>
        </form>
    </div>

    <!-- Détails du compte (lecture seule) -->
    <div class="card profile-card profile-card-side">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-info-circle"></i> Détails du compte</h3>
                <p class="card-sub">Informations système.</p>
            </div>
        </div>
        <ul class="detail-list">
            <li><span class="label">ID</span><span class="value"><span class="badge bg-slate">#<?= $uid ?></span></span></li>
            <li><span class="label">Rôle</span><span class="value"><?= ucfirst($role) ?></span></li>
            <li><span class="label">Statut</span><span class="value">
                <?php if ($actif): ?>
                    <span class="badge bg-success">Actif</span>
                <?php else: ?>
                    <span class="badge bg-danger">Inactif</span>
                <?php endif; ?>
            </span></li>
            <li><span class="label">Dernière connexion</span><span class="value"><?= $dateConn ?: '—' ?></span></li>
            <li><span class="label">Tentatives</span><span class="value"><?= (int)($userData['tentatives'] ?? 0) ?></span></li>
        </ul>
    </div>

    <!-- Sessions / actions -->
    <div class="card profile-card profile-card-side">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-sign-out"></i> Session</h3>
                <p class="card-sub">Terminer votre session sur cet appareil.</p>
            </div>
        </div>
        <p style="color:var(--slate-600); font-size:13.5px; margin:0 0 16px;">
            Vous pouvez vous déconnecter ici. Si vous suspectez une activité inhabituelle, modifiez d'abord votre mot de passe.
        </p>
        <div class="form-actions">
            <a href="logout.php" class="btn btn-secondary">
                <i class="fa fa-sign-out"></i> Se déconnecter
            </a>
        </div>
    </div>

</div>

<script>
(function () {
    function clearErrors(form) {
        form.querySelectorAll('.form-control.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        form.querySelectorAll('[data-error]').forEach(d => { d.classList.remove('show'); d.textContent = ''; });
    }
    function showErrors(form, errors) {
        for (const [name, msg] of Object.entries(errors || {})) {
            const inp = form.querySelector(`[name="${name}"]`);
            if (inp) {
                inp.classList.add('is-invalid');
                inp.addEventListener('input', () => inp.classList.remove('is-invalid'), { once: true });
            }
            const err = form.querySelector(`[data-error="${name}"]`);
            if (err) { err.textContent = msg; err.classList.add('show'); }
        }
    }

    function bind(formId, action, opts) {
        const form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            clearErrors(form);
            const btn = form.querySelector('button[type="submit"]');
            window.btnLoader && window.btnLoader.on(btn, 'Enregistrement…');
            try {
                const fd = new FormData(form);
                const r = await fetch('profile.php?action=' + action, { method: 'POST', body: fd });
                const j = await r.json();
                if (j.success) {
                    window.toast && window.toast('success', j.message || 'Enregistré');
                    if (opts.reset) form.reset();
                    if (opts.reload) setTimeout(() => location.reload(), 700);
                } else {
                    if (j.errors) showErrors(form, j.errors);
                    window.toast && window.toast('error', j.message || 'Veuillez corriger les erreurs');
                }
            } catch (err) {
                window.toast && window.toast('error', 'Erreur réseau');
            } finally {
                window.btnLoader && window.btnLoader.off(btn);
            }
        });
    }

    bind('profileForm',  'update_profile',  { reload: true });
    bind('passwordForm', 'change_password', { reset: true });

    /* Toggle œil mot de passe */
    document.querySelectorAll('.pwd-toggle').forEach(btn => {
        btn.addEventListener('click', () => {
            const inp = btn.parentElement.querySelector('input');
            if (!inp) return;
            const show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="fa fa-eye-slash"></i>' : '<i class="fa fa-eye"></i>';
        });
    });
})();
</script>

<?php include 'footer.php'; ?>
