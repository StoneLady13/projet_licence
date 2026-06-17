<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";

$sm = stock();
$methode = $sm->getMethode();

/* === Indicateurs globaux === */
$totalProduits = (int)$pdo->query("SELECT COUNT(*) FROM produits")->fetchColumn();
$totalStock    = (int)$pdo->query("SELECT COALESCE(SUM(qteStok),0) FROM produits")->fetchColumn();
$valFifo       = $sm->valorisationFifo();
$valCump       = $sm->valorisationCump();
$valVente      = (float)$pdo->query("SELECT COALESCE(SUM(qteStok * prixDeVente),0) FROM produits")->fetchColumn();
$margePot      = $valVente - ($methode === 'FIFO' ? $valFifo : $valCump);
$ecart         = $valFifo - $valCump;
$ecartPct      = $valCump > 0 ? round(($ecart / $valCump) * 100, 2) : 0;

/* === Alertes === */
$alertesFaible  = $sm->alertesStockFaible();
$alertesRupture = $sm->alertesRupture();
$alertesPerem   = $sm->alertesPeremption();
$alertesDormant = $sm->alertesDormants();

/* === Rotation 30j === */
$rotation = $sm->rotationProduits(30);
$topRotation = array_slice(array_filter($rotation, fn($r) => $r['qteSortie'] > 0), 0, 5);
$basRotation = array_slice(array_reverse(array_filter($rotation, fn($r) => $r['qteStok'] > 0)), 0, 5);

/* === Évolution sur 7 jours (pour micro-graphique) === */
$evolution = $pdo->query("
    SELECT DATE(dateMouvement) AS jour,
           SUM(CASE WHEN type='entree' THEN quantite ELSE 0 END) AS entrees,
           SUM(CASE WHEN type='sortie' THEN quantite ELSE 0 END) AS sorties
    FROM mouvement_stock
    WHERE dateMouvement >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(dateMouvement)
    ORDER BY jour ASC
")->fetchAll();

$maxFlow = max(array_map(fn($e) => max($e['entrees'], $e['sorties']), $evolution) ?: [1]);

function fmt($n) { return number_format($n, 0, ',', ' '); }
?>

<!-- ============ KPI principaux ============ -->
<div class="stats-grid">
    <div class="stat">
        <div class="stat-icon icon-tile-brand"><i class="fa fa-cubes"></i></div>
        <div class="stat-label">Produits référencés</div>
        <div class="stat-value"><?= $totalProduits ?></div>
        <div class="text-muted" style="font-size:12px;margin-top:4px;"><?= fmt($totalStock) ?> unités au total</div>
    </div>

    <div class="stat">
        <div class="stat-icon icon-tile-info"><i class="fa fa-archive"></i></div>
        <div class="stat-label">Valeur stock (FIFO)</div>
        <div class="stat-value"><?= fmt($valFifo) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="text-muted" style="font-size:12px;margin-top:4px;">Selon lots restants</div>
    </div>

    <div class="stat">
        <div class="stat-icon icon-tile-warning"><i class="fa fa-balance-scale"></i></div>
        <div class="stat-label">Valeur stock (CUMP)</div>
        <div class="stat-value"><?= fmt($valCump) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="text-muted" style="font-size:12px;margin-top:4px;">
            <?php if (abs($ecartPct) > 0.01): ?>
                Écart : <span style="color:<?= $ecart >= 0 ? '#10b981' : '#ef4444' ?>;"><?= ($ecart >= 0 ? '+' : '') . $ecartPct ?>%</span>
            <?php else: ?>
                Identique au FIFO
            <?php endif; ?>
        </div>
    </div>

    <div class="stat">
        <div class="stat-icon icon-tile-success"><i class="fa fa-line-chart"></i></div>
        <div class="stat-label">Marge potentielle</div>
        <div class="stat-value"><?= fmt($margePot) ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
        <div class="text-muted" style="font-size:12px;margin-top:4px;">Basée sur méthode <b><?= $methode ?></b></div>
    </div>
</div>

<!-- ============ Méthode + Comparatif + Actions rapides ============ -->
<div class="grid grid-2" style="margin-top:18px;">

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-cogs"></i> Méthode de valorisation</h3>
                <p class="card-sub">Configuration actuelle du système</p>
            </div>
            <a href="accueil.php?page=stock_parametres" class="btn btn-secondary btn-sm">
                <i class="fa fa-pencil"></i> Configurer
            </a>
        </div>
        <div style="padding:16px;">
            <div class="flex-row" style="gap:14px;align-items:center;">
                <div class="stat-icon icon-tile-brand" style="margin:0;width:48px;height:48px;font-size:18px;border-radius:14px;">
                    <i class="fa fa-<?= $methode === 'FIFO' ? 'sort-amount-asc' : 'balance-scale' ?>"></i>
                </div>
                <div>
                    <div style="font-size:18px;font-weight:700;color:var(--slate-800);"><?= $methode ?></div>
                    <div class="text-muted" style="font-size:12px;">
                        <?= $methode === 'FIFO' ? 'Premier entré, premier sorti' : 'Coût Unitaire Moyen Pondéré' ?>
                    </div>
                </div>
            </div>

            <hr style="margin:16px 0;">

            <table class="table" style="margin:0;">
                <tr>
                    <td style="border:0;padding:6px 0;">Valeur stock FIFO</td>
                    <td style="border:0;padding:6px 0;text-align:right;"><b><?= fmt($valFifo) ?> FCFA</b></td>
                </tr>
                <tr>
                    <td style="border:0;padding:6px 0;">Valeur stock CUMP</td>
                    <td style="border:0;padding:6px 0;text-align:right;"><b><?= fmt($valCump) ?> FCFA</b></td>
                </tr>
                <tr>
                    <td style="border:0;padding:6px 0;">Écart</td>
                    <td style="border:0;padding:6px 0;text-align:right;">
                        <span class="badge <?= $ecart >= 0 ? 'bg-success' : 'bg-danger' ?>">
                            <?= ($ecart >= 0 ? '+' : '') . fmt($ecart) ?> FCFA
                        </span>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-bolt"></i> Actions rapides</h3>
                <p class="card-sub">Raccourcis vers les opérations courantes</p>
            </div>
        </div>
        <div style="padding:16px;display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <a href="accueil.php?page=stock_entrees" class="btn btn-primary" style="justify-content:flex-start;">
                <i class="fa fa-sign-in"></i> Nouvelle entrée
            </a>
            <a href="accueil.php?page=produits" class="btn btn-secondary" style="justify-content:flex-start;">
                <i class="fa fa-cube"></i> Gérer les produits
            </a>
            <a href="accueil.php?page=fournisseurs" class="btn btn-secondary" style="justify-content:flex-start;">
                <i class="fa fa-truck"></i> Fournisseurs
            </a>
            <a href="accueil.php?page=stock_mouvements" class="btn btn-secondary" style="justify-content:flex-start;">
                <i class="fa fa-exchange"></i> Mouvements
            </a>
        </div>

        <hr style="margin:0;">

        <div style="padding:16px;">
            <h6 style="margin-bottom:10px;"><i class="fa fa-area-chart"></i> Flux des 7 derniers jours</h6>
            <div style="display:flex;align-items:flex-end;gap:6px;height:80px;">
                <?php foreach ($evolution as $e):
                    $hE = $maxFlow > 0 ? max(2, ($e['entrees'] / $maxFlow) * 70) : 2;
                    $hS = $maxFlow > 0 ? max(2, ($e['sorties'] / $maxFlow) * 70) : 2;
                ?>
                <div style="flex:1;text-align:center;">
                    <div style="display:flex;align-items:flex-end;justify-content:center;gap:2px;height:70px;">
                        <div style="width:8px;height:<?= $hE ?>px;background:#22c55e;border-radius:3px 3px 0 0;" title="Entrées : <?= $e['entrees'] ?>"></div>
                        <div style="width:8px;height:<?= $hS ?>px;background:#ef4444;border-radius:3px 3px 0 0;" title="Sorties : <?= $e['sorties'] ?>"></div>
                    </div>
                    <div style="font-size:10px;color:var(--slate-400);margin-top:4px;"><?= date('d/m', strtotime($e['jour'])) ?></div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($evolution)): ?>
                <div class="text-muted" style="text-align:center;width:100%;font-size:12px;">Aucun mouvement récent</div>
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:14px;font-size:11px;color:var(--slate-500);margin-top:8px;">
                <span><span style="display:inline-block;width:10px;height:10px;background:#22c55e;border-radius:2px;margin-right:4px;"></span>Entrées</span>
                <span><span style="display:inline-block;width:10px;height:10px;background:#ef4444;border-radius:2px;margin-right:4px;"></span>Sorties</span>
            </div>
        </div>
    </div>
</div>

<!-- ============ ALERTES INTELLIGENTES ============ -->
<div class="grid grid-2" style="margin-top:18px;">

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-exclamation-triangle text-danger"></i> Ruptures & stock faible</h3>
                <p class="card-sub">À réapprovisionner d'urgence</p>
            </div>
            <span class="badge bg-danger"><?= count($alertesRupture) + count($alertesFaible) ?></span>
        </div>
        <?php if(count($alertesRupture) + count($alertesFaible) > 0): ?>
        <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
                <thead><tr><th>Produit</th><th>Statut</th><th style="text-align:right;">Stock</th></tr></thead>
                <tbody>
                <?php foreach($alertesRupture as $p): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($p['libelleProd']) ?></b></td>
                        <td><span class="badge bg-danger">RUPTURE</span></td>
                        <td style="text-align:right;"><span class="badge bg-danger">0</span></td>
                    </tr>
                <?php endforeach; ?>
                <?php foreach($alertesFaible as $p): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($p['libelleProd']) ?></b></td>
                        <td><span class="badge bg-warning">Faible (seuil <?= $p['seuilAlerte'] ?>)</span></td>
                        <td style="text-align:right;"><span class="badge bg-warning"><?= $p['qteStok'] ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-check-circle text-success"></i> Aucune alerte de stock faible.</div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-calendar-times-o text-warning"></i> Péremptions imminentes</h3>
                <p class="card-sub">Lots à écouler en priorité</p>
            </div>
            <span class="badge bg-warning"><?= count($alertesPerem) ?></span>
        </div>
        <?php if(count($alertesPerem) > 0): ?>
        <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
                <thead><tr><th>Produit</th><th>Lot</th><th>Expire le</th><th style="text-align:right;">Reste</th></tr></thead>
                <tbody>
                <?php foreach($alertesPerem as $l):
                    $jours = (strtotime($l['datePeremption']) - time()) / 86400;
                    $bg = $jours < 0 ? 'bg-danger' : ($jours < 7 ? 'bg-warning' : 'bg-info');
                ?>
                    <tr>
                        <td><b><?= htmlspecialchars($l['libelleProd']) ?></b></td>
                        <td><span class="badge bg-slate"><?= htmlspecialchars($l['numLot']) ?></span></td>
                        <td><span class="badge <?= $bg ?>"><?= $l['datePeremption'] ?></span></td>
                        <td style="text-align:right;"><?= $l['qteRestante'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-check-circle text-success"></i> Aucune péremption proche.</div>
        <?php endif; ?>
    </div>
</div>

<!-- ============ ROTATION ============ -->
<div class="grid grid-2" style="margin-top:18px;">

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-trophy text-success"></i> Best-sellers (30j)</h3>
                <p class="card-sub">Produits qui tournent le plus vite</p>
            </div>
        </div>
        <?php if(count($topRotation) > 0): ?>
        <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
                <thead><tr><th>Produit</th><th>Sorties</th><th>Rotation</th><th style="text-align:right;">CA</th></tr></thead>
                <tbody>
                <?php foreach($topRotation as $r): ?>
                    <tr>
                        <td><b><?= htmlspecialchars($r['libelleProd']) ?></b></td>
                        <td><?= $r['qteSortie'] ?></td>
                        <td><span class="badge bg-success"><?= $r['tauxRotation'] ?>×</span></td>
                        <td style="text-align:right;"><b><?= fmt($r['valeurSortie']) ?></b></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-info-circle"></i> Pas de ventes sur les 30 derniers jours.</div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header-flex">
            <div>
                <h3 class="card-title"><i class="fa fa-bed text-warning"></i> Produits dormants</h3>
                <p class="card-sub">Aucune vente depuis longtemps</p>
            </div>
            <span class="badge bg-warning"><?= count($alertesDormant) ?></span>
        </div>
        <?php if(count($alertesDormant) > 0): ?>
        <div class="table-wrap" style="border:0;border-radius:0;">
            <table class="table">
                <thead><tr><th>Produit</th><th>Stock</th><th>Capital immobilisé</th><th style="text-align:right;">Dernière sortie</th></tr></thead>
                <tbody>
                <?php foreach(array_slice($alertesDormant, 0, 5) as $p):
                    $capital = $p['qteStok'] * $p['cump'];
                    $derniere = $p['dateDerniereSortie'] ? date('d/m/Y', strtotime($p['dateDerniereSortie'])) : 'Jamais';
                ?>
                    <tr>
                        <td><b><?= htmlspecialchars($p['libelleProd']) ?></b></td>
                        <td><?= $p['qteStok'] ?></td>
                        <td><b><?= fmt($capital) ?> FCFA</b></td>
                        <td style="text-align:right;" class="text-muted"><?= $derniere ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty"><i class="fa fa-check-circle text-success"></i> Tous les produits ont récemment tourné.</div>
        <?php endif; ?>
    </div>
</div>
