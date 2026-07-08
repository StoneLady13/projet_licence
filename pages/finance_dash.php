<?php
require_once "config/database.php";

$totalRevenus    = (int)$pdo->query("SELECT COALESCE(SUM(montantRevenu),0) FROM revenu")->fetchColumn();
$totalDepenses   = (int)$pdo->query("SELECT COALESCE(SUM(montantDep),0) FROM depenses")->fetchColumn();
$totalVentes     = (int)$pdo->query("SELECT COALESCE(SUM(montantVente),0) FROM vente")->fetchColumn();
$totalDepannages = (int)$pdo->query("SELECT COALESCE(SUM(prixDepannage),0) FROM depannage")->fetchColumn();
$solde           = $totalRevenus + $totalVentes + $totalDepannages - $totalDepenses;

$nbRev = (int)$pdo->query("SELECT COUNT(*) FROM revenu")->fetchColumn();
$nbDep = (int)$pdo->query("SELECT COUNT(*) FROM depenses")->fetchColumn();

$topRev = $pdo->query("SELECT * FROM revenu ORDER BY montantRevenu DESC LIMIT 5")->fetchAll();
$topDep = $pdo->query("SELECT * FROM depenses ORDER BY montantDep DESC LIMIT 5")->fetchAll();

function fmt($n){ return number_format($n,0,',',' '); }
?>

<div class="stats-grid">
    <div class="stat">
        <div class="stat-icon icon-tile-success"><i class="fa fa-arrow-up"></i></div>
        <div class="stat-label">Revenus directs</div>
        <div class="stat-value"><?= fmt($totalRevenus) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="stat-trend"><?= $nbRev ?> entrée(s)</div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-brand"><i class="fa fa-shopping-bag"></i></div>
        <div class="stat-label">Chiffre d'affaires</div>
        <div class="stat-value"><?= fmt($totalVentes) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="stat-trend">Toutes ventes confondues</div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-danger"><i class="fa fa-arrow-down"></i></div>
        <div class="stat-label">Dépenses</div>
        <div class="stat-value"><?= fmt($totalDepenses) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="stat-trend"><?= $nbDep ?> sortie(s)</div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-slate"><i class="fa fa-balance-scale"></i></div>
        <div class="stat-label">Solde net</div>
        <div class="stat-value" style="color: <?= $solde >= 0 ? 'var(--success)' : 'var(--danger)' ?>;">
            <?= ($solde >= 0 ? '+ ' : '') . fmt($solde) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span>
        </div>
        <div class="stat-trend"><?= $solde >= 0 ? 'Activité bénéficiaire' : 'Activité déficitaire' ?></div>
    </div>
</div>

<div class="grid grid-2">

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-trophy text-success"></i> Top 5 Revenus</h3>
                <p class="card-sub">Les entrées les plus importantes</p>
            </div>
        </div>
        <?php if(count($topRev) > 0): ?>
        <div class="table-wrap" style="border:0; border-radius:0;">
            <table class="table">
                <thead><tr><th>Motif</th><th style="text-align:right;">Montant</th></tr></thead>
                <tbody>
                    <?php foreach($topRev as $r): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($r['motifRevenu']) ?></b></td>
                        <td style="text-align:right;"><span class="text-success"><b><?= fmt($r['montantRevenu']) ?></b> FCFA</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-inbox"></i> Aucun revenu enregistré.</div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-fire text-danger"></i> Top 5 Dépenses</h3>
                <p class="card-sub">Les sorties les plus importantes</p>
            </div>
        </div>
        <?php if(count($topDep) > 0): ?>
        <div class="table-wrap" style="border:0; border-radius:0;">
            <table class="table">
                <thead><tr><th>Motif</th><th style="text-align:right;">Montant</th></tr></thead>
                <tbody>
                    <?php foreach($topDep as $d): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($d['motifDep']) ?></b></td>
                        <td style="text-align:right;"><span class="text-danger"><b>- <?= fmt($d['montantDep']) ?></b> FCFA</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-inbox"></i> Aucune dépense enregistrée.</div>
        <?php endif; ?>
    </div>

</div>