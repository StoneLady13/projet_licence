<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";

if (isset($_GET['action']) && $_GET['action'] === 'save') {
    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s,$e=null,$m=null){ echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m]); exit; };
    $post = fn($k) => trim($_POST[$k] ?? '');

    $methode = strtoupper($post('methode'));
    if (!in_array($methode, ['FIFO','CUMP'], true)) $resp(false, ['methode' => 'Méthode invalide']);

    $errors = [];
    foreach (['seuil' => 'stock_seuil_default', 'jours_per' => 'stock_jours_peremption', 'jours_dormant' => 'stock_jours_dormant'] as $field => $cle) {
        if (!ctype_digit($post($field)) || (int)$post($field) < 0) $errors[$field] = 'Entier ≥ 0 requis';
    }
    if (!empty($errors)) $resp(false, $errors);

    stock()->setParam('stock_methode', $methode);
    stock()->setParam('stock_seuil_default', (int)$post('seuil'));
    stock()->setParam('stock_jours_peremption', (int)$post('jours_per'));
    stock()->setParam('stock_jours_dormant', (int)$post('jours_dormant'));

    $resp(true, null, 'Paramètres enregistrés');
}

$sm = stock();
$methode    = $sm->getMethode();
$seuil      = (int)$sm->getParam('stock_seuil_default', 5);
$joursPer   = (int)$sm->getParam('stock_jours_peremption', 30);
$joursDorm  = (int)$sm->getParam('stock_jours_dormant', 60);
?>

<div class="grid grid-2" style="gap:18px;">

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-cogs"></i> Méthode de valorisation</h3>
                <p class="card-sub">Choisit comment les sorties de stock sont valorisées</p>
            </div>
        </div>

        <form id="formParams" novalidate style="padding:16px;">

            <div class="field-group">
                <label style="font-weight:600;margin-bottom:10px;">Méthode active</label>
                <div class="grid grid-2" style="gap:10px;">
                    <label class="method-card" style="cursor:pointer;border:2px solid var(--slate-200);border-radius:12px;padding:14px;display:block;transition:all .2s;<?= $methode==='FIFO'?'border-color:var(--brand);background:#eff6ff;':'' ?>">
                        <input type="radio" name="methode" value="FIFO" <?= $methode==='FIFO'?'checked':'' ?> style="margin-right:8px;">
                        <b>FIFO</b> <span class="badge bg-info" style="float:right;">Premier entré, premier sorti</span>
                        <div class="text-muted" style="font-size:12px;margin-top:6px;line-height:1.5;">
                            Les unités les plus anciennes du stock sont vendues en premier. Idéal pour les produits périssables.
                        </div>
                    </label>
                    <label class="method-card" style="cursor:pointer;border:2px solid var(--slate-200);border-radius:12px;padding:14px;display:block;transition:all .2s;<?= $methode==='CUMP'?'border-color:var(--brand);background:#eff6ff;':'' ?>">
                        <input type="radio" name="methode" value="CUMP" <?= $methode==='CUMP'?'checked':'' ?> style="margin-right:8px;">
                        <b>CUMP</b> <span class="badge bg-info" style="float:right;">Coût Unitaire Moyen Pondéré</span>
                        <div class="text-muted" style="font-size:12px;margin-top:6px;line-height:1.5;">
                            Le coût des sorties est calculé à partir d'un prix moyen pondéré. Recommandé en comptabilité standard.
                        </div>
                    </label>
                </div>
            </div>

            <hr style="margin:18px 0;">

            <h5 style="margin-bottom:12px;"><i class="fa fa-bell-o"></i> Alertes</h5>

            <div class="field-group">
                <label>Seuil d'alerte stock faible par défaut</label>
                <input type="number" name="seuil" min="0" class="form-control" value="<?= $seuil ?>">
                <small class="text-muted">Un produit dont la quantité est ≤ à cette valeur déclenchera une alerte.</small>
            </div>

            <div class="field-group">
                <label>Jours avant péremption pour alerte</label>
                <input type="number" name="jours_per" min="0" class="form-control" value="<?= $joursPer ?>">
                <small class="text-muted">Les lots expirant dans X jours seront signalés.</small>
            </div>

            <div class="field-group">
                <label>Jours sans vente pour produit "dormant"</label>
                <input type="number" name="jours_dormant" min="0" class="form-control" value="<?= $joursDorm ?>">
                <small class="text-muted">Un produit sans sortie depuis X jours sera classé dormant.</small>
            </div>

            <div style="margin-top:18px;text-align:right;">
                <button type="submit" class="btn btn-primary" data-loading="Enregistrement…">
                    <i class="fa fa-save"></i> Enregistrer les paramètres
                </button>
            </div>
        </form>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-info-circle"></i> Comprendre les méthodes</h3>
                <p class="card-sub">Différences entre FIFO et CUMP</p>
            </div>
        </div>
        <div style="padding:16px;">
            <h6 style="color:var(--brand);"><i class="fa fa-sort-amount-asc"></i> FIFO (First In, First Out)</h6>
            <p style="font-size:13px;line-height:1.6;">
                Lorsque vous vendez, le système déstocke d'abord les <b>lots les plus anciens</b>.
                La valeur du stock restant reflète les <b>prix d'achat récents</b>.<br>
                <span class="text-muted">Exemple : si vous avez 10 unités à 100 FCFA (vieux lot) puis 5 à 120 FCFA, et que vous vendez 12 unités → vous sortez 10 à 100 et 2 à 120. Reste : 3 à 120.</span>
            </p>

            <hr>

            <h6 style="color:var(--brand);"><i class="fa fa-balance-scale"></i> CUMP (Coût Unitaire Moyen Pondéré)</h6>
            <p style="font-size:13px;line-height:1.6;">
                À chaque entrée, le coût unitaire moyen est recalculé :<br>
                <code style="background:var(--slate-100);padding:6px 10px;border-radius:6px;display:inline-block;margin:6px 0;">
                    CUMP = (Valeur stock + Valeur entrée) / (Qté stock + Qté entrée)
                </code><br>
                Chaque sortie utilise ce CUMP comme coût.<br>
                <span class="text-muted">Exemple : 10 unités à 100 + entrée de 5 à 120 → CUMP = (1000 + 600) / 15 = 106,67 FCFA. Toute sortie suivante est valorisée à 106,67 FCFA.</span>
            </p>

            <div class="alert" style="background:#fef3c7;border:1px solid #fcd34d;border-radius:10px;padding:12px;margin-top:14px;font-size:13px;">
                <i class="fa fa-lightbulb-o text-warning"></i>
                <b>Bon à savoir :</b> tu peux basculer entre les deux méthodes à tout moment.
                Le tableau de bord affiche toujours les <b>deux valorisations en parallèle</b>.
            </div>
        </div>
    </div>

</div>

<script>
(function () {
    /* Sélection visuelle des cartes de méthode */
    document.querySelectorAll('.method-card input[type="radio"]').forEach(r => {
        r.addEventListener('change', () => {
            document.querySelectorAll('.method-card').forEach(c => {
                c.style.borderColor = 'var(--slate-200)';
                c.style.background = '';
            });
            const card = r.closest('.method-card');
            card.style.borderColor = 'var(--brand)';
            card.style.background = '#eff6ff';
        });
    });

    document.getElementById('formParams').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        clearFormErrors(form);
        const btn = form.querySelector('button[type="submit"]'); btnLoader.on(btn);
        const { json } = await crudFetch('accueil.php?page=stock_parametres&action=save',
            { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) toast('success', json.message);
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });
})();
</script>
