<?php
require_once "config/database.php";
if (session_status() === PHP_SESSION_NONE) session_start();

/* Helper : récupérer / sauver les paramètres */
function getParam(PDO $pdo, string $cle, string $def = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach ($pdo->query("SELECT cle, valeur FROM parametres_app") as $r) {
            $cache[$r['cle']] = $r['valeur'];
        }
    }
    return $cache[$cle] ?? $def;
}
function setParam(PDO $pdo, string $cle, string $val): void {
    $pdo->prepare("INSERT INTO parametres_app (cle, valeur) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")->execute([$cle, $val]);
}

/* ================= AJAX BACKEND ================= */
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s, $e = null, $m = null, $d = null) {
        echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m,'data'=>$d]); exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    if ($_GET['action'] === 'save') {
        $errors = [];
        if ($post('nom') === '') $errors['nom'] = 'Le nom de l\'entreprise est requis';
        if ($post('email') !== '' && !filter_var($post('email'), FILTER_VALIDATE_EMAIL))
            $errors['email'] = 'Email invalide';
        $tva = $post('tva_taux');
        if ($tva !== '' && (!is_numeric($tva) || (float)$tva < 0 || (float)$tva > 100))
            $errors['tva_taux'] = 'Taux entre 0 et 100';
        if (!empty($errors)) $resp(false, $errors);

        $map = [
            'entreprise_nom'         => $post('nom'),
            'entreprise_slogan'      => $post('slogan'),
            'entreprise_adresse'     => $post('adresse'),
            'entreprise_telephone'   => $post('telephone'),
            'entreprise_email'       => $post('email'),
            'entreprise_site'        => $post('site'),
            'entreprise_ninea'       => $post('ninea'),
            'entreprise_rc'          => $post('rc'),
            'entreprise_devise'      => $post('devise') ?: 'FCFA',
            'vente_tva_taux'         => $post('tva_taux') === '' ? '0' : (string)(float)$post('tva_taux'),
            'vente_prefix_facture'   => $post('prefix_facture') ?: 'FAC',
            'facture_mention_legale' => $post('mention_legale'),
        ];
        foreach ($map as $k => $v) setParam($pdo, $k, $v);
        $resp(true, null, 'Paramètres enregistrés');
    }

    if ($_GET['action'] === 'upload_logo') {
        if (!isset($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            $resp(false, null, 'Aucun fichier valide');
        }
        $f = $_FILES['logo'];
        if ($f['size'] > 2 * 1024 * 1024) $resp(false, null, 'Fichier trop volumineux (2 Mo max)');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($f['tmp_name']);
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
        if (!isset($allowed[$mime])) $resp(false, null, 'Format non autorisé (PNG, JPG, WEBP, SVG)');
        $ext = $allowed[$mime];
        $dest = __DIR__ . '/../uploads';
        if (!is_dir($dest)) mkdir($dest, 0755, true);

        // Supprimer ancien logo
        $oldLogo = getParam($pdo, 'entreprise_logo');
        if ($oldLogo && file_exists(__DIR__ . '/../' . $oldLogo)) {
            @unlink(__DIR__ . '/../' . $oldLogo);
        }
        $fname = 'logo_' . time() . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dest . '/' . $fname)) {
            $resp(false, null, 'Échec de l\'enregistrement');
        }
        $rel = 'uploads/' . $fname;
        setParam($pdo, 'entreprise_logo', $rel);
        $resp(true, null, 'Logo mis à jour', ['logo' => $rel]);
    }

    if ($_GET['action'] === 'delete_logo') {
        $old = getParam($pdo, 'entreprise_logo');
        if ($old && file_exists(__DIR__ . '/../' . $old)) @unlink(__DIR__ . '/../' . $old);
        setParam($pdo, 'entreprise_logo', '');
        $resp(true, null, 'Logo supprimé');
    }

    $resp(false, null, 'Action inconnue');
}

/* Chargement des valeurs courantes */
$nom        = getParam($pdo, 'entreprise_nom', 'GEEK APPLI');
$slogan     = getParam($pdo, 'entreprise_slogan');
$adresse    = getParam($pdo, 'entreprise_adresse');
$telephone  = getParam($pdo, 'entreprise_telephone');
$email      = getParam($pdo, 'entreprise_email');
$site       = getParam($pdo, 'entreprise_site');
$ninea      = getParam($pdo, 'entreprise_ninea');
$rc         = getParam($pdo, 'entreprise_rc');
$devise     = getParam($pdo, 'entreprise_devise', 'FCFA');
$logo       = getParam($pdo, 'entreprise_logo');
$tva        = getParam($pdo, 'vente_tva_taux', '0');
$prefix     = getParam($pdo, 'vente_prefix_facture', 'FAC');
$mention    = getParam($pdo, 'facture_mention_legale');
?>

<div class="grid grid-2" style="align-items:start;">

    <!-- ============ FORMULAIRE PARAMÈTRES ============ -->
    <div class="card" style="padding:24px;">
        <h3 class="card-title" style="margin-top:0;"><i class="fa fa-building"></i> Identité commerciale</h3>
        <p class="card-sub" style="margin-bottom:20px;">Ces informations apparaissent sur les factures, reçus et documents officiels.</p>

        <form id="settingsForm" novalidate>
            <div class="field-group">
                <label>Nom de l'entreprise <span class="field-required">*</span></label>
                <input name="nom" class="form-control" value="<?= htmlspecialchars($nom) ?>" maxlength="180">
            </div>
            <div class="field-group">
                <label>Slogan / Accroche</label>
                <input name="slogan" class="form-control" value="<?= htmlspecialchars($slogan) ?>" placeholder="Ex : Votre partenaire de confiance">
            </div>
            <div class="grid grid-2" style="gap:12px;">
                <div class="field-group">
                    <label>Téléphone</label>
                    <input name="telephone" class="form-control" value="<?= htmlspecialchars($telephone) ?>">
                </div>
                <div class="field-group">
                    <label>Email</label>
                    <input name="email" type="email" class="form-control" value="<?= htmlspecialchars($email) ?>">
                </div>
            </div>
            <div class="field-group">
                <label>Adresse</label>
                <input name="adresse" class="form-control" value="<?= htmlspecialchars($adresse) ?>" placeholder="Ex : 12 Rue de la République, Dakar">
            </div>
            <div class="field-group">
                <label>Site web</label>
                <input name="site" class="form-control" value="<?= htmlspecialchars($site) ?>" placeholder="https://...">
            </div>

            <hr style="margin:20px 0;border:0;border-top:1px solid var(--slate-200);">

            <h4 style="font-size:14px;color:var(--slate-600);margin:0 0 12px 0;">Informations légales</h4>
            <div class="grid grid-2" style="gap:12px;">
                <div class="field-group">
                    <label>NINEA</label>
                    <input name="ninea" class="form-control" value="<?= htmlspecialchars($ninea) ?>">
                </div>
                <div class="field-group">
                    <label>Registre du commerce (RC)</label>
                    <input name="rc" class="form-control" value="<?= htmlspecialchars($rc) ?>">
                </div>
            </div>

            <hr style="margin:20px 0;border:0;border-top:1px solid var(--slate-200);">

            <h4 style="font-size:14px;color:var(--slate-600);margin:0 0 12px 0;">Facturation</h4>
            <div class="grid grid-2" style="gap:12px;">
                <div class="field-group">
                    <label>Devise</label>
                    <input name="devise" class="form-control" value="<?= htmlspecialchars($devise) ?>" placeholder="FCFA" maxlength="10">
                </div>
                <div class="field-group">
                    <label>Taux TVA (%)</label>
                    <input name="tva_taux" type="number" min="0" max="100" step="0.01" class="form-control" value="<?= htmlspecialchars($tva) ?>" placeholder="0">
                </div>
            </div>
            <div class="field-group">
                <label>Préfixe numéro de facture</label>
                <input name="prefix_facture" class="form-control" value="<?= htmlspecialchars($prefix) ?>" maxlength="10" placeholder="FAC">
                <small class="text-muted">Exemple : FAC-2026-0001</small>
            </div>
            <div class="field-group">
                <label>Mention légale (pied de facture)</label>
                <textarea name="mention_legale" class="form-control" rows="3" placeholder="Ex : TVA non applicable, art. 293 B du CGI"><?= htmlspecialchars($mention) ?></textarea>
            </div>

            <div style="margin-top:20px;display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary" data-loading="Enregistrement…">
                    <i class="fa fa-save"></i> Enregistrer les paramètres
                </button>
            </div>
        </form>
    </div>

    <!-- ============ LOGO + APERÇU ============ -->
    <div style="display:flex;flex-direction:column;gap:20px;">

        <div class="card" style="padding:24px;">
            <h3 class="card-title" style="margin-top:0;"><i class="fa fa-image"></i> Logo de l'entreprise</h3>
            <p class="card-sub" style="margin-bottom:20px;">Sera affiché sur les factures et reçus. Formats : PNG, JPG, WEBP, SVG — 2 Mo max.</p>

            <div id="logoPreview" style="display:flex;align-items:center;justify-content:center;background:var(--slate-50);border:2px dashed var(--slate-300);border-radius:12px;padding:30px;min-height:160px;">
                <?php if ($logo && file_exists(__DIR__ . '/../' . $logo)): ?>
                    <img src="<?= htmlspecialchars($logo) ?>?v=<?= time() ?>" alt="Logo" style="max-height:120px;max-width:100%;">
                <?php else: ?>
                    <div style="text-align:center;color:var(--slate-400);">
                        <i class="fa fa-image" style="font-size:48px;"></i>
                        <div style="margin-top:8px;font-size:13px;">Aucun logo</div>
                    </div>
                <?php endif; ?>
            </div>

            <div style="margin-top:16px;display:flex;gap:8px;">
                <label class="btn btn-primary" style="flex:1;text-align:center;cursor:pointer;">
                    <i class="fa fa-upload"></i> Choisir un logo
                    <input type="file" id="logoInput" accept="image/png,image/jpeg,image/webp,image/svg+xml" style="display:none;">
                </label>
                <?php if ($logo): ?>
                <button class="btn btn-secondary" id="deleteLogo" title="Supprimer">
                    <i class="fa fa-trash text-danger"></i>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="card" style="padding:24px;">
            <h3 class="card-title" style="margin-top:0;"><i class="fa fa-eye"></i> Aperçu en-tête facture</h3>
            <p class="card-sub" style="margin-bottom:16px;">Voici ce qui apparaîtra sur vos factures.</p>

            <div id="facturePreview" style="border:1px solid var(--slate-200);border-radius:10px;padding:20px;background:#fff;">
                <div style="display:flex;gap:20px;align-items:start;">
                    <?php if ($logo && file_exists(__DIR__ . '/../' . $logo)): ?>
                    <img src="<?= htmlspecialchars($logo) ?>?v=<?= time() ?>" alt="Logo" style="max-height:60px;">
                    <?php endif; ?>
                    <div style="flex:1;">
                        <div style="font-size:20px;font-weight:700;color:var(--slate-900);" id="prev_nom"><?= htmlspecialchars($nom) ?></div>
                        <div style="font-size:12px;color:var(--slate-500);" id="prev_slogan"><?= htmlspecialchars($slogan) ?></div>
                        <div style="font-size:11px;color:var(--slate-600);margin-top:8px;line-height:1.5;">
                            <span id="prev_adresse"><?= htmlspecialchars($adresse) ?></span><br>
                            <span id="prev_tel"><?= htmlspecialchars($telephone) ?></span>
                            <span id="prev_tel_sep" style="<?= ($telephone && $email) ? '' : 'display:none;' ?>"> · </span>
                            <span id="prev_email"><?= htmlspecialchars($email) ?></span><br>
                            <span id="prev_ninea" style="<?= $ninea ? '' : 'display:none;' ?>">NINEA: <span><?= htmlspecialchars($ninea) ?></span></span>
                            <span id="prev_rc_sep" style="<?= ($ninea && $rc) ? '' : 'display:none;' ?>"> · </span>
                            <span id="prev_rc" style="<?= $rc ? '' : 'display:none;' ?>">RC: <span><?= htmlspecialchars($rc) ?></span></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
(function() {
    const BASE = 'accueil.php?page=parametres_entreprise';

    /* === Live preview === */
    const form = document.getElementById('settingsForm');
    function updatePreview() {
        const d = Object.fromEntries(new FormData(form));
        document.getElementById('prev_nom').textContent = d.nom || '—';
        document.getElementById('prev_slogan').textContent = d.slogan || '';
        document.getElementById('prev_adresse').textContent = d.adresse || '';
        document.getElementById('prev_tel').textContent = d.telephone || '';
        document.getElementById('prev_email').textContent = d.email || '';
        document.getElementById('prev_tel_sep').style.display = (d.telephone && d.email) ? '' : 'none';
        document.getElementById('prev_ninea').style.display = d.ninea ? '' : 'none';
        document.getElementById('prev_ninea').querySelector('span').textContent = d.ninea || '';
        document.getElementById('prev_rc').style.display = d.rc ? '' : 'none';
        document.getElementById('prev_rc').querySelector('span').textContent = d.rc || '';
        document.getElementById('prev_rc_sep').style.display = (d.ninea && d.rc) ? '' : 'none';
    }
    form.addEventListener('input', updatePreview);

    /* === Sauvegarde paramètres === */
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=save', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) toast('success', json.message);
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    /* === Upload logo === */
    document.getElementById('logoInput').addEventListener('change', async e => {
        const file = e.target.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('logo', file);
        const { json } = await crudFetch(BASE + '&action=upload_logo', { method: 'POST', body: fd });
        if (json && json.success) { toast('success', json.message); setTimeout(() => location.reload(), 500); }
        else toast('error', json?.message || 'Erreur upload');
    });

    /* === Suppression logo === */
    const delLogoBtn = document.getElementById('deleteLogo');
    if (delLogoBtn) {
        delLogoBtn.onclick = () => {
            confirmDelete({ message: 'Supprimer le logo ?' }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete_logo');
                if (json && json.success) { toast('success', json.message); done(); setTimeout(() => location.reload(), 500); }
                else done(json?.message || 'Erreur');
            });
        };
    }
})();
</script>
