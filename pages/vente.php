<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";
if (session_status() === PHP_SESSION_NONE) session_start();

/* Helper : lire un paramètre app */
function p_get(PDO $pdo, string $cle, string $def = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach ($pdo->query("SELECT cle, valeur FROM parametres_app") as $r) $cache[$r['cle']] = $r['valeur'];
    }
    return $cache[$cle] ?? $def;
}

/* Génère un numéro de facture : PREFIX-YYYY-NNNN */
function genererNumFacture(PDO $pdo): string {
    $prefix = p_get($pdo, 'vente_prefix_facture', 'FAC');
    $year = date('Y');
    $like = $prefix . '-' . $year . '-%';
    $stmt = $pdo->prepare("SELECT numFacture FROM vente WHERE numFacture LIKE ?
                           ORDER BY CAST(SUBSTRING_INDEX(numFacture, '-', -1) AS UNSIGNED) DESC LIMIT 1");
    $stmt->execute([$like]);
    $last = $stmt->fetchColumn();
    $n = 1;
    if ($last) {
        $parts = explode('-', $last);
        $n = (int)end($parts) + 1;
    }
    return sprintf('%s-%s-%04d', $prefix, $year, $n);
}

/* ================= AJAX BACKEND ================= */
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    /* ---- LISTE des ventes (HTML) ---- */
    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $statut = $_GET['statut'] ?? '';
        $dateDebut = $_GET['date_debut'] ?? '';
        $dateFin   = $_GET['date_fin'] ?? '';
        $where = "1=1";
        $params = [':s' => "%$search%"];
        $where .= " AND (v.numFacture LIKE :s OR c.nomClient LIKE :s OR u.nomUtilisateur LIKE :s OR CAST(v.idVente AS CHAR) LIKE :s)";
        if (in_array($statut, ['payee','partiellement_payee','impayee','annulee'])) {
            $where .= " AND v.statut = :st";
            $params[':st'] = $statut;
        }
        if ($dateDebut) { $where .= " AND v.dateVente >= :dd"; $params[':dd'] = $dateDebut . ' 00:00:00'; }
        if ($dateFin)   { $where .= " AND v.dateVente <= :df"; $params[':df'] = $dateFin   . ' 23:59:59'; }

        $stmt = $pdo->prepare("
            SELECT v.*,
                   u.nomUtilisateur,
                   c.nomClient,
                   (SELECT COUNT(*) FROM ligne_vente lv WHERE lv.idVente = v.idVente) AS nbArticles
            FROM vente v
            LEFT JOIN user u   ON v.idUtilisateur = u.idUtilisateur
            LEFT JOIN client c ON v.idClient = c.idClient
            WHERE $where
            ORDER BY v.idVente DESC
        ");
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-shopping-bag"></i>Aucune vente trouvée.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allVente"></th>';
        echo '<th>Facture</th><th>Date</th><th>Client</th><th>Vendeur</th>';
        echo '<th>Articles</th><th>Total TTC</th><th>Reste</th><th>Statut</th>';
        echo '<th style="width:200px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $v) {
            $id = (int)$v['idVente'];
            $num = htmlspecialchars($v['numFacture'] ?: ('#' . $id));
            $date = htmlspecialchars(substr($v['dateVente'] ?? '', 0, 16));
            $client = htmlspecialchars($v['nomClient'] ?? 'Client de passage');
            $vendeur = htmlspecialchars($v['nomUtilisateur'] ?? 'N/A');
            $nbArt = (int)$v['nbArticles'];
            $totalTtc = (float)$v['totalTTC'];
            $reste = (float)$v['resteAPayer'];
            $statut = $v['statut'] ?? 'payee';

            $statutBadgeMap = [
                'payee'               => "<span class='badge bg-success'>Payée</span>",
                'partiellement_payee' => "<span class='badge bg-warning'>Partielle</span>",
                'impayee'             => "<span class='badge bg-danger'>Impayée</span>",
                'annulee'             => "<span class='badge bg-slate'>Annulée</span>",
            ];
            $statutBadge = $statutBadgeMap[$statut] ?? "<span class='badge bg-slate'>—</span>";
            $resteCell = $reste > 0
                ? "<b class='text-warning'>" . number_format($reste,0,',',' ') . "</b>"
                : "<span class='text-muted'>—</span>";

            $rowDim = $statut === 'annulee' ? "style='opacity:.55;'" : "";

            $acompteVal = (float)$v['acompte'];
            $modeVal = htmlspecialchars($v['modePaiement'] ?? 'especes');
            $payData = "data-id='$id' data-total='$totalTtc' data-acompte='$acompteVal' data-mode='$modeVal'";

            echo "<tr $rowDim>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><b>$num</b></td>
                <td class='text-muted'>$date</td>
                <td>$client</td>
                <td>$vendeur</td>
                <td><span class='badge bg-info'>$nbArt</span></td>
                <td><b class='text-success'>" . number_format($totalTtc,0,',',' ') . "</b></td>
                <td>$resteCell</td>
                <td>$statutBadge</td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-vente' title='Détails' data-id='$id'><i class='fa fa-eye'></i></button>
                    <a href='accueil.php?page=facture&id=$id' target='_blank' class='btn btn-ghost btn-icon btn-sm' title='Facture'><i class='fa fa-print'></i></a>
                    <button class='btn btn-ghost btn-icon btn-sm pay-vente' title='Encaisser/Paiement' $payData " . ($statut === 'annulee' ? 'disabled' : '') . "><i class='fa fa-credit-card'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm cancel-vente' title='Annuler la vente' data-id='$id' " . ($statut === 'annulee' ? 'disabled' : '') . "><i class='fa fa-ban text-warning'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    /* ---- Recherche de produits (autocomplete panier) ---- */
    if ($action === 'search_produits') {
        header('Content-Type: application/json; charset=utf-8');
        $q = trim($_GET['q'] ?? '');
        if ($q === '') { echo json_encode([]); exit; }
        $stmt = $pdo->prepare("SELECT idProduit, libelleProd, qteStok, prixDeVente, cump
                              FROM produits
                              WHERE libelleProd LIKE :q AND qteStok > 0
                              ORDER BY libelleProd ASC LIMIT 12");
        $stmt->execute([':q' => "%$q%"]);
        echo json_encode($stmt->fetchAll()); exit;
    }

    /* ---- Détails d'une vente (HTML) ---- */
    if ($action === 'detail') {
        header('Content-Type: text/html; charset=utf-8');
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { echo '<div class="empty">Vente introuvable.</div>'; exit; }

        $v = $pdo->prepare("SELECT v.*, c.nomClient, c.telephone AS clientTel, u.nomUtilisateur
                           FROM vente v
                           LEFT JOIN client c ON v.idClient = c.idClient
                           LEFT JOIN user u   ON v.idUtilisateur = u.idUtilisateur
                           WHERE v.idVente = ?");
        $v->execute([$id]);
        $vente = $v->fetch();
        if (!$vente) { echo '<div class="empty">Vente introuvable.</div>'; exit; }

        $lignes = $pdo->prepare("SELECT * FROM ligne_vente WHERE idVente = ?");
        $lignes->execute([$id]);
        $lignes = $lignes->fetchAll();

        $statutBadgeMap = [
            'payee'               => "<span class='badge bg-success'>Payée</span>",
            'partiellement_payee' => "<span class='badge bg-warning'>Partielle</span>",
            'impayee'             => "<span class='badge bg-danger'>Impayée</span>",
            'annulee'             => "<span class='badge bg-slate'>Annulée</span>",
        ];
        $statutBadge = $statutBadgeMap[$vente['statut']] ?? "<span class='badge bg-slate'>—</span>";
        $modeMap = [
            'especes'      => 'Espèces',
            'mobile_money' => 'Mobile Money',
            'virement'     => 'Virement',
            'cheque'       => 'Chèque',
            'credit'       => 'Crédit'
        ];

        ob_start();
        ?>
        <div class="grid grid-2" style="gap:16px;margin-bottom:16px;">
            <div>
                <h6 style="font-size:11px;color:var(--slate-500);text-transform:uppercase;letter-spacing:.5px;margin:0 0 6px 0;">Facture</h6>
                <div style="font-size:18px;font-weight:700;"><?= htmlspecialchars($vente['numFacture'] ?: '#' . $vente['idVente']) ?></div>
                <div class="text-muted" style="font-size:12px;"><?= htmlspecialchars($vente['dateVente']) ?></div>
            </div>
            <div style="text-align:right;">
                <?= $statutBadge ?>
                <div style="font-size:11px;color:var(--slate-500);margin-top:4px;">
                    Paiement : <b><?= htmlspecialchars($modeMap[$vente['modePaiement']] ?? '—') ?></b>
                </div>
            </div>
        </div>

        <ul class="detail-list">
            <li><span class="label">Client</span><span class="value"><?= htmlspecialchars($vente['nomClient'] ?: 'Client de passage') ?></span></li>
            <?php if ($vente['clientTel']): ?>
            <li><span class="label">Téléphone</span><span class="value"><?= htmlspecialchars($vente['clientTel']) ?></span></li>
            <?php endif; ?>
            <li><span class="label">Vendeur</span><span class="value"><?= htmlspecialchars($vente['nomUtilisateur'] ?: '—') ?></span></li>
        </ul>

        <h6 style="margin:20px 0 8px 0;font-size:13px;color:var(--slate-600);text-transform:uppercase;letter-spacing:.5px;">Articles</h6>
        <table class="table" style="font-size:12.5px;">
            <thead><tr><th>Produit</th><th style="text-align:center;">Qté</th><th style="text-align:right;">P.U.</th><th style="text-align:right;">Total</th></tr></thead>
            <tbody>
            <?php foreach ($lignes as $l): ?>
                <tr>
                    <td><b><?= htmlspecialchars($l['libelleProduit']) ?></b></td>
                    <td style="text-align:center;"><?= (int)$l['quantite'] ?></td>
                    <td style="text-align:right;"><?= number_format($l['prixUnitaire'],0,',',' ') ?></td>
                    <td style="text-align:right;"><b><?= number_format($l['montantLigne'],0,',',' ') ?></b></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="border-top:1px solid var(--slate-200);padding-top:14px;margin-top:14px;">
            <div class="flex-row" style="justify-content:space-between;">
                <span class="text-muted">Sous-total</span>
                <b><?= number_format($vente['sousTotal'],0,',',' ') ?> FCFA</b>
            </div>
            <?php if ($vente['remise'] > 0): ?>
            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                <span class="text-muted">Remise</span>
                <span class="text-danger">- <?= number_format($vente['remise'],0,',',' ') ?> FCFA</span>
            </div>
            <?php endif; ?>
            <?php if ($vente['montantTva'] > 0): ?>
            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                <span class="text-muted">TVA (<?= rtrim(rtrim(number_format($vente['tauxTva'],2,'.',''), '0'), '.') ?>%)</span>
                <b><?= number_format($vente['montantTva'],0,',',' ') ?> FCFA</b>
            </div>
            <?php endif; ?>
            <div class="flex-row" style="justify-content:space-between;margin-top:10px;padding-top:10px;border-top:1px solid var(--slate-200);font-size:16px;">
                <b>Total TTC</b>
                <b class="text-success"><?= number_format($vente['totalTTC'],0,',',' ') ?> FCFA</b>
            </div>
            <?php if ($vente['acompte'] > 0): ?>
            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                <span class="text-muted">Acompte versé</span>
                <b class="text-info"><?= number_format($vente['acompte'],0,',',' ') ?> FCFA</b>
            </div>
            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                <span class="text-muted">Reste à payer</span>
                <b class="text-warning"><?= number_format($vente['resteAPayer'],0,',',' ') ?> FCFA</b>
            </div>
            <?php endif; ?>
            <?php if ($vente['margeReelle'] != 0): ?>
            <div class="flex-row" style="justify-content:space-between;margin-top:10px;padding-top:8px;border-top:1px dashed var(--slate-200);font-size:11.5px;color:var(--slate-500);">
                <span><i class="fa fa-info-circle"></i> Marge réelle (interne)</span>
                <b><?= number_format($vente['margeReelle'],0,',',' ') ?> FCFA</b>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($vente['observations']): ?>
        <div style="margin-top:14px;padding:12px;background:var(--slate-50);border-radius:8px;font-size:12.5px;">
            <b>Observations :</b> <?= nl2br(htmlspecialchars($vente['observations'])) ?>
        </div>
        <?php endif; ?>
        <?php
        echo ob_get_clean();
        exit;
    }

    /* ---- JSON helpers ---- */
    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s, $e=null, $m=null, $d=null) {
        echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m,'data'=>$d]); exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    /* ---- CREATION VENTE ---- */
    if ($action === 'add') {
        $idUser = (int)($_SESSION['user_id'] ?? 0);
        if (!$idUser) $resp(false, null, 'Session expirée');

        $errors = [];
        $idClient = $post('idClient');
        $idClient = $idClient !== '' && ctype_digit($idClient) ? (int)$idClient : null;

        $lignesRaw = $_POST['lignes'] ?? [];
        if (!is_array($lignesRaw) || count($lignesRaw) === 0) {
            $resp(false, null, 'Ajouter au moins un produit au panier');
        }

        $lignes = [];
        foreach ($lignesRaw as $i => $ln) {
            $idP = (int)($ln['idProduit'] ?? 0);
            $qte = (int)($ln['quantite'] ?? 0);
            $pu  = (float)($ln['prixUnitaire'] ?? 0);
            if ($idP <= 0 || $qte <= 0 || $pu < 0) {
                $errors["ligne_$i"] = 'Ligne invalide';
                continue;
            }
            $stmt = $pdo->prepare("SELECT idProduit, libelleProd, qteStok FROM produits WHERE idProduit = ?");
            $stmt->execute([$idP]);
            $prod = $stmt->fetch();
            if (!$prod) { $errors["ligne_$i"] = "Produit #$idP introuvable"; continue; }
            if ($qte > (int)$prod['qteStok']) {
                $errors["ligne_$i"] = "Stock insuffisant pour {$prod['libelleProd']} (dispo : {$prod['qteStok']})";
                continue;
            }
            $lignes[] = ['idProduit' => $idP, 'libelle' => $prod['libelleProd'], 'quantite' => $qte, 'prixUnitaire' => $pu];
        }
        if (!empty($errors)) $resp(false, $errors);
        if (empty($lignes)) $resp(false, null, 'Aucune ligne valide');

        /* Calculs */
        $sousTotal = array_sum(array_map(fn($l) => $l['quantite'] * $l['prixUnitaire'], $lignes));
        $remise = max(0, (float)$post('remise'));
        $tauxRemise = max(0, (float)$post('tauxRemise'));
        if ($tauxRemise > 0) $remise = $sousTotal * ($tauxRemise / 100);
        $remise = min($remise, $sousTotal);
        $totalHT = $sousTotal - $remise;
        $tauxTva = (float)p_get($pdo, 'vente_tva_taux', '0');
        $montantTva = $totalHT * ($tauxTva / 100);
        $totalTTC = $totalHT + $montantTva;
        $acompte = max(0, min((float)$post('acompte'), $totalTTC));
        $resteAPayer = $totalTTC - $acompte;
        $mode = in_array($post('modePaiement'), ['especes','mobile_money','virement','cheque','credit'])
              ? $post('modePaiement') : 'especes';
        $statut = $resteAPayer == 0 ? 'payee' : ($acompte > 0 ? 'partiellement_payee' : 'impayee');
        $observations = $post('observations');

        $sm = stock();
        $pdo->beginTransaction();
        try {
            $numFacture = genererNumFacture($pdo);
            $stmt = $pdo->prepare("INSERT INTO vente
                (numFacture, idUtilisateur, idClient, idAgent, montantVente, sousTotal, remise, tauxRemise, totalHT,
                 tauxTva, montantTva, totalTTC, acompte, resteAPayer, modePaiement, statut, observations, dateVente)
                VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $numFacture, $idUser, $idClient,
                $totalTTC, $sousTotal, $remise, $tauxRemise, $totalHT,
                $tauxTva, $montantTva, $totalTTC, $acompte, $resteAPayer, $mode, $statut, $observations ?: null
            ]);
            $idVente = (int)$pdo->lastInsertId();

            /* Décrémenter le stock pour chaque ligne via StockManager (FIFO/CUMP), enregistrer les lignes */
            $coutTotal = 0;
            $stmtLigne = $pdo->prepare("INSERT INTO ligne_vente
                (idVente, idProduit, libelleProduit, quantite, prixUnitaire, coutUnitaire, montantLigne, coutLigne)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($lignes as $l) {
                $cout = $sm->sortie($l['idProduit'], $l['quantite'], $idVente, $idUser,
                                    "Vente $numFacture");
                $coutUnit = $l['quantite'] > 0 ? $cout / $l['quantite'] : 0;
                $coutTotal += $cout;
                $montantLigne = $l['quantite'] * $l['prixUnitaire'];
                $stmtLigne->execute([
                    $idVente, $l['idProduit'], $l['libelle'],
                    $l['quantite'], $l['prixUnitaire'], $coutUnit, $montantLigne, $cout
                ]);
            }

            $marge = $totalHT - $coutTotal;
            $pdo->prepare("UPDATE vente SET coutTotal = ?, margeReelle = ? WHERE idVente = ?")
                ->execute([$coutTotal, $marge, $idVente]);

            $pdo->commit();
            $resp(true, null, 'Vente enregistrée — ' . $numFacture, [
                'idVente' => $idVente,
                'numFacture' => $numFacture
            ]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            $resp(false, null, 'Erreur : ' . $e->getMessage());
        }
    }

    /* ---- MISE À JOUR PAIEMENT (acompte / mode / statut) ---- */
    if ($action === 'update_paiement') {
        $id = (int)$post('id');
        if (!$id) $resp(false, null, 'ID invalide');
        $v = $pdo->prepare("SELECT totalTTC, statut FROM vente WHERE idVente = ?");
        $v->execute([$id]);
        $vente = $v->fetch();
        if (!$vente) $resp(false, null, 'Vente introuvable');
        if ($vente['statut'] === 'annulee') $resp(false, null, 'Vente annulée, modification impossible');

        $acompte = max(0, min((float)$post('acompte'), (float)$vente['totalTTC']));
        $reste = (float)$vente['totalTTC'] - $acompte;
        $mode = in_array($post('modePaiement'), ['especes','mobile_money','virement','cheque','credit'])
              ? $post('modePaiement') : 'especes';
        $statut = $reste == 0 ? 'payee' : ($acompte > 0 ? 'partiellement_payee' : 'impayee');

        $pdo->prepare("UPDATE vente SET acompte = ?, resteAPayer = ?, modePaiement = ?, statut = ? WHERE idVente = ?")
            ->execute([$acompte, $reste, $mode, $statut, $id]);
        $resp(true, null, 'Paiement mis à jour');
    }

    /* ---- ANNULATION : restitue le stock ---- */
    if ($action === 'cancel') {
        $id = (int)($_GET['id'] ?? 0);
        $idUser = (int)($_SESSION['user_id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');

        $vente = $pdo->prepare("SELECT statut, numFacture FROM vente WHERE idVente = ?");
        $vente->execute([$id]);
        $vente = $vente->fetch();
        if (!$vente) $resp(false, null, 'Vente introuvable');
        if ($vente['statut'] === 'annulee') $resp(false, null, 'Déjà annulée');

        $lignes = $pdo->prepare("SELECT idProduit, libelleProduit, quantite FROM ligne_vente WHERE idVente = ?");
        $lignes->execute([$id]);
        $lignes = $lignes->fetchAll();

        $sm = stock();
        $pdo->beginTransaction();
        try {
            foreach ($lignes as $l) {
                $sm->ajustement((int)$l['idProduit'], (int)$l['quantite'],
                               "Annulation vente {$vente['numFacture']}", $idUser);
            }
            $pdo->prepare("UPDATE vente SET statut = 'annulee', resteAPayer = 0 WHERE idVente = ?")->execute([$id]);
            $pdo->commit();
            $resp(true, null, 'Vente annulée, stock restitué');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $resp(false, null, 'Erreur : ' . $e->getMessage());
        }
    }

    $resp(false, null, 'Action inconnue');
}

/* ============== Données pour le formulaire ============== */
$clients = $pdo->query("SELECT idClient, nomClient, telephone, typeClient FROM client ORDER BY nomClient ASC")->fetchAll();
$tvaTaux = (float)p_get($pdo, 'vente_tva_taux', '0');
$devise  = p_get($pdo, 'entreprise_devise', 'FCFA');
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchVente" placeholder="Rechercher (n° facture, client, vendeur)...">
        </div>
        <select id="filterStatut" class="form-control" style="max-width:180px;">
            <option value="">Tous les statuts</option>
            <option value="payee">Payée</option>
            <option value="partiellement_payee">Partielle</option>
            <option value="impayee">Impayée</option>
            <option value="annulee">Annulée</option>
        </select>
        <input type="date" id="dateDebut" class="form-control" style="max-width:160px;" title="Date début">
        <input type="date" id="dateFin"   class="form-control" style="max-width:160px;" title="Date fin">
        <div class="page-actions">
            <button class="btn btn-primary btn-sm" id="openAddVente"><i class="fa fa-plus"></i> Nouvelle vente</button>
        </div>
    </div>
    <div id="tableVente"></div>
</div>

<!-- ============ DETAIL MODAL ============ -->
<div class="modal fade modal-dialog-detail" id="detailModalVente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <div class="modal-header">
            <div class="flex-row" style="gap:12px;">
                <span class="stat-icon icon-tile-brand" style="margin:0;width:36px;height:36px;font-size:14px;border-radius:10px;"><i class="fa fa-receipt"></i></span>
                <h5 class="modal-title">Détails de la vente</h5>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="detailBodyVente">—</div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <a href="#" target="_blank" class="btn btn-primary" id="detail_printBtn"><i class="fa fa-print"></i> Imprimer la facture</a>
        </div>
    </div></div>
</div>

<!-- ============ PAIEMENT MODAL ============ -->
<div class="modal fade" id="payModalVente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="payFormVente" novalidate>
            <input type="hidden" name="id" id="pay_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-credit-card"></i> Encaisser un paiement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="stat" style="text-align:center;margin-bottom:14px;background:var(--slate-50);">
                    <div class="stat-label">Total à payer</div>
                    <div class="stat-value" id="pay_total">— FCFA</div>
                </div>
                <div class="field-group">
                    <label>Montant encaissé (acompte total)</label>
                    <input name="acompte" id="pay_acompte" type="number" min="0" step="0.01" class="form-control">
                    <small class="text-muted">Saisissez le total payé (cumulé). Pour solder, mettez la valeur du total.</small>
                </div>
                <div class="field-group">
                    <label>Mode de paiement</label>
                    <select name="modePaiement" id="pay_mode" class="form-control">
                        <option value="especes">Espèces</option>
                        <option value="mobile_money">Mobile Money</option>
                        <option value="virement">Virement</option>
                        <option value="cheque">Chèque</option>
                        <option value="credit">Crédit</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" data-loading="Mise à jour…"><i class="fa fa-check"></i> Valider</button>
            </div>
        </form>
    </div></div>
</div>

<!-- ============ NOUVELLE VENTE MODAL ============ -->
<div class="modal fade" id="addModalVente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl"><div class="modal-content">
        <form id="addFormVente" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus-circle"></i> Nouvelle vente</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <!-- Bloc client -->
                <div class="field-group">
                    <label>Client</label>
                    <select name="idClient" class="form-control" id="addClientSelect">
                        <option value="">— Client de passage —</option>
                        <?php foreach ($clients as $c): ?>
                        <option value="<?= $c['idClient'] ?>">
                            <?= htmlspecialchars($c['nomClient']) ?>
                            <?= $c['typeClient'] === 'entreprise' ? ' (Ent.)' : '' ?>
                            <?= $c['telephone'] ? ' · ' . htmlspecialchars($c['telephone']) : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Bloc recherche produit -->
                <div class="field-group" style="position:relative;">
                    <label>Ajouter un produit au panier</label>
                    <input type="text" id="prodSearch" class="form-control" placeholder="Tapez le nom du produit…" autocomplete="off">
                    <div id="prodSuggest" style="position:absolute;left:0;right:0;top:100%;background:#fff;border:1px solid var(--slate-200);border-radius:8px;box-shadow:var(--shadow-md);max-height:280px;overflow-y:auto;z-index:10;display:none;"></div>
                </div>

                <!-- Panier -->
                <div style="margin-top:16px;">
                    <h6 style="font-size:12px;color:var(--slate-500);text-transform:uppercase;letter-spacing:.5px;margin:0 0 8px 0;">Panier</h6>
                    <div id="cartList" style="border:1px solid var(--slate-200);border-radius:10px;overflow:hidden;">
                        <div class="empty" style="padding:30px;"><i class="fa fa-shopping-cart"></i>Panier vide</div>
                    </div>
                </div>

                <!-- Totaux + paiement -->
                <div class="grid grid-2" style="margin-top:16px;gap:16px;">
                    <div>
                        <h6 style="font-size:12px;color:var(--slate-500);text-transform:uppercase;letter-spacing:.5px;margin:0 0 8px 0;">Remise / Paiement</h6>
                        <div class="grid grid-2" style="gap:8px;">
                            <div class="field-group" style="margin-bottom:6px;">
                                <label>Remise %</label>
                                <input name="tauxRemise" type="number" min="0" max="100" step="0.1" class="form-control" id="cart_remisePct" placeholder="0">
                            </div>
                            <div class="field-group" style="margin-bottom:6px;">
                                <label>Remise (montant)</label>
                                <input name="remise" type="number" min="0" step="1" class="form-control" id="cart_remiseMontant" placeholder="0">
                            </div>
                        </div>
                        <div class="field-group" style="margin-bottom:6px;">
                            <label>Mode de paiement</label>
                            <select name="modePaiement" class="form-control">
                                <option value="especes">Espèces</option>
                                <option value="mobile_money">Mobile Money</option>
                                <option value="virement">Virement</option>
                                <option value="cheque">Chèque</option>
                                <option value="credit">Crédit (à payer plus tard)</option>
                            </select>
                        </div>
                        <div class="field-group" style="margin-bottom:6px;">
                            <label>Acompte versé (laisser 0 si paiement complet)</label>
                            <input name="acompte" id="cart_acompte" type="number" min="0" step="1" class="form-control" placeholder="0">
                        </div>
                        <div class="field-group">
                            <label>Observations</label>
                            <textarea name="observations" class="form-control" rows="2"></textarea>
                        </div>
                    </div>

                    <div>
                        <h6 style="font-size:12px;color:var(--slate-500);text-transform:uppercase;letter-spacing:.5px;margin:0 0 8px 0;">Récapitulatif</h6>
                        <div style="background:var(--slate-50);border-radius:10px;padding:16px;">
                            <div class="flex-row" style="justify-content:space-between;">
                                <span class="text-muted">Sous-total</span>
                                <b id="cart_sousTotal">0 <?= $devise ?></b>
                            </div>
                            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                                <span class="text-muted">Remise</span>
                                <span class="text-danger" id="cart_remiseAffichage">0 <?= $devise ?></span>
                            </div>
                            <div class="flex-row" style="justify-content:space-between;margin-top:6px;">
                                <span class="text-muted">Total HT</span>
                                <b id="cart_totalHT">0 <?= $devise ?></b>
                            </div>
                            <div class="flex-row" id="cart_tvaRow" style="justify-content:space-between;margin-top:6px;display:none;">
                                <span class="text-muted">TVA (<?= rtrim(rtrim(number_format($tvaTaux,2,'.',''),'0'),'.') ?: '0' ?>%)</span>
                                <b id="cart_tva">0 <?= $devise ?></b>
                            </div>
                            <div class="flex-row" style="justify-content:space-between;margin-top:10px;padding-top:10px;border-top:1px solid var(--slate-200);font-size:16px;">
                                <b>Total TTC</b>
                                <b class="text-success" id="cart_totalTTC">0 <?= $devise ?></b>
                            </div>
                            <div class="flex-row" style="justify-content:space-between;margin-top:8px;font-size:13px;">
                                <span class="text-muted">Acompte</span>
                                <b class="text-info" id="cart_acompteAffichage">0 <?= $devise ?></b>
                            </div>
                            <div class="flex-row" style="justify-content:space-between;margin-top:6px;font-size:13px;">
                                <span class="text-muted">Reste à payer</span>
                                <b class="text-warning" id="cart_reste">0 <?= $devise ?></b>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" id="cart_submit" data-loading="Enregistrement…" disabled><i class="fa fa-check"></i> Enregistrer la vente</button>
            </div>
        </form>
    </div></div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=vente';
    const TVA_TAUX = <?= json_encode($tvaTaux) ?>;
    const DEVISE = <?= json_encode($devise) ?>;
    const tableEl = document.getElementById('tableVente');
    const cart = [];

    function fmt(n) {
        n = Math.round((Number(n) || 0));
        return n.toLocaleString('fr-FR') + ' ' + DEVISE;
    }

    /* === Liste des ventes === */
    async function loadVentes() {
        tableLoading(tableEl, true);
        const url = BASE + '&action=fetch'
          + '&search=' + encodeURIComponent(document.getElementById('searchVente').value)
          + '&statut=' + encodeURIComponent(document.getElementById('filterStatut').value)
          + '&date_debut=' + encodeURIComponent(document.getElementById('dateDebut').value)
          + '&date_fin=' + encodeURIComponent(document.getElementById('dateFin').value);
        const { text } = await crudFetch(url);
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }
    document.getElementById('searchVente').addEventListener('input', () => {
        clearTimeout(window._sVT);
        window._sVT = setTimeout(loadVentes, 250);
    });
    document.getElementById('filterStatut').addEventListener('change', loadVentes);
    document.getElementById('dateDebut').addEventListener('change', loadVentes);
    document.getElementById('dateFin').addEventListener('change', loadVentes);

    /* === Actions sur les lignes === */
    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-vente');
        const pay  = e.target.closest('.pay-vente');
        const cancel = e.target.closest('.cancel-vente');

        if (view) {
            const id = view.dataset.id;
            const body = document.getElementById('detailBodyVente');
            body.innerHTML = '<div class="empty"><i class="fa fa-circle-o-notch fa-spin"></i> Chargement…</div>';
            document.getElementById('detail_printBtn').href = 'accueil.php?page=facture&id=' + id;
            openModal('detailModalVente');
            const { text } = await crudFetch(BASE + '&action=detail&id=' + id);
            body.innerHTML = text;
        }
        if (pay && !pay.disabled) {
            const d = pay.dataset;
            document.getElementById('pay_id').value = d.id;
            document.getElementById('pay_total').textContent = Number(d.total).toLocaleString('fr-FR') + ' ' + DEVISE;
            document.getElementById('pay_acompte').value = d.acompte || 0;
            document.getElementById('pay_acompte').max = d.total;
            document.getElementById('pay_mode').value = d.mode || 'especes';
            openModal('payModalVente');
        }
        if (cancel && !cancel.disabled) {
            confirmDelete({
                title: 'Annuler la vente',
                message: 'Cette action annule la vente et restitue les produits au stock. Continuer ?'
            }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=cancel&id=' + cancel.dataset.id);
                if (json && json.success) { toast('success', json.message); loadVentes(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    /* === Form encaissement === */
    document.getElementById('payFormVente').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update_paiement', { method:'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('payModalVente'); loadVentes(); }
        else toast('error', json?.message || 'Erreur');
    });

    /* ========================================================
       NOUVELLE VENTE — gestion panier
       ======================================================== */
    document.getElementById('openAddVente').onclick = () => {
        cart.length = 0;
        renderCart();
        const form = document.getElementById('addFormVente');
        form.reset();
        clearFormErrors(form);
        openModal('addModalVente');
        setTimeout(() => document.getElementById('prodSearch').focus(), 300);
    };

    /* Recherche produit avec debounce */
    const prodSearchEl = document.getElementById('prodSearch');
    const suggestEl = document.getElementById('prodSuggest');
    let searchTimer;
    prodSearchEl.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const q = prodSearchEl.value.trim();
        if (q.length < 1) { suggestEl.style.display = 'none'; return; }
        searchTimer = setTimeout(async () => {
            const { json } = await crudFetch(BASE + '&action=search_produits&q=' + encodeURIComponent(q));
            if (!Array.isArray(json) || json.length === 0) {
                suggestEl.innerHTML = '<div style="padding:12px;color:var(--slate-500);font-size:13px;">Aucun produit en stock</div>';
            } else {
                suggestEl.innerHTML = json.map(p => `
                    <div class="prod-suggest-item" data-id="${p.idProduit}" data-lib="${p.libelleProd.replace(/"/g,'&quot;')}" data-prix="${p.prixDeVente}" data-stock="${p.qteStok}"
                         style="padding:10px 12px;cursor:pointer;display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--slate-100);">
                        <div>
                            <div style="font-weight:600;">${p.libelleProd}</div>
                            <div style="font-size:11px;color:var(--slate-500);">Stock : ${p.qteStok} · CUMP : ${Number(p.cump).toLocaleString('fr-FR')}</div>
                        </div>
                        <div style="font-weight:700;color:var(--success);">${Number(p.prixDeVente).toLocaleString('fr-FR')}</div>
                    </div>`).join('');
            }
            suggestEl.style.display = 'block';
        }, 200);
    });

    suggestEl.addEventListener('click', e => {
        const it = e.target.closest('.prod-suggest-item');
        if (!it) return;
        const id = parseInt(it.dataset.id, 10);
        const existing = cart.find(x => x.idProduit === id);
        if (existing) {
            if (existing.quantite < parseInt(it.dataset.stock, 10)) existing.quantite++;
            else toast('warning', 'Stock max atteint');
        } else {
            cart.push({
                idProduit: id,
                libelle: it.dataset.lib,
                prixUnitaire: Number(it.dataset.prix) || 0,
                quantite: 1,
                stock: parseInt(it.dataset.stock, 10)
            });
        }
        prodSearchEl.value = '';
        suggestEl.style.display = 'none';
        renderCart();
        prodSearchEl.focus();
    });
    document.addEventListener('click', e => {
        if (!suggestEl.contains(e.target) && e.target !== prodSearchEl) suggestEl.style.display = 'none';
    });

    function renderCart() {
        const wrap = document.getElementById('cartList');
        if (cart.length === 0) {
            wrap.innerHTML = '<div class="empty" style="padding:30px;"><i class="fa fa-shopping-cart"></i>Panier vide</div>';
        } else {
            let html = '<table class="table" style="margin:0;font-size:13px;"><thead><tr><th>Produit</th><th style="width:120px;text-align:center;">Qté</th><th style="width:140px;text-align:right;">P.U.</th><th style="width:130px;text-align:right;">Total</th><th style="width:40px;"></th></tr></thead><tbody>';
            cart.forEach((c, i) => {
                html += `<tr>
                    <td><b>${c.libelle}</b><div style="font-size:11px;color:var(--slate-500);">Stock : ${c.stock}</div></td>
                    <td style="text-align:center;">
                        <input type="number" min="1" max="${c.stock}" value="${c.quantite}" class="form-control cart-qte" data-i="${i}" style="text-align:center;width:80px;display:inline-block;padding:4px;">
                    </td>
                    <td style="text-align:right;">
                        <input type="number" min="0" step="1" value="${c.prixUnitaire}" class="form-control cart-prix" data-i="${i}" style="text-align:right;width:120px;display:inline-block;padding:4px;">
                    </td>
                    <td style="text-align:right;"><b>${fmt(c.quantite * c.prixUnitaire)}</b></td>
                    <td><button type="button" class="btn btn-ghost btn-icon btn-sm cart-del" data-i="${i}" title="Retirer"><i class="fa fa-times text-danger"></i></button></td>
                </tr>`;
            });
            html += '</tbody></table>';
            wrap.innerHTML = html;
        }
        recalc();
        document.getElementById('cart_submit').disabled = cart.length === 0;
    }

    document.getElementById('cartList').addEventListener('input', e => {
        if (e.target.classList.contains('cart-qte')) {
            const i = +e.target.dataset.i;
            let v = Math.max(1, Math.min(cart[i].stock, parseInt(e.target.value) || 1));
            cart[i].quantite = v;
            e.target.value = v;
            recalc();
            // update totals row only
            e.target.closest('tr').querySelector('td:nth-child(4) b').textContent = fmt(cart[i].quantite * cart[i].prixUnitaire);
        }
        if (e.target.classList.contains('cart-prix')) {
            const i = +e.target.dataset.i;
            cart[i].prixUnitaire = Math.max(0, parseFloat(e.target.value) || 0);
            recalc();
            e.target.closest('tr').querySelector('td:nth-child(4) b').textContent = fmt(cart[i].quantite * cart[i].prixUnitaire);
        }
    });
    document.getElementById('cartList').addEventListener('click', e => {
        const del = e.target.closest('.cart-del');
        if (del) {
            cart.splice(+del.dataset.i, 1);
            renderCart();
        }
    });

    /* Recalcule totaux */
    function recalc() {
        const sousTotal = cart.reduce((s, c) => s + c.quantite * c.prixUnitaire, 0);
        const remisePct = Math.max(0, parseFloat(document.getElementById('cart_remisePct').value) || 0);
        let remiseMontant = Math.max(0, parseFloat(document.getElementById('cart_remiseMontant').value) || 0);
        if (remisePct > 0) remiseMontant = sousTotal * (remisePct / 100);
        remiseMontant = Math.min(remiseMontant, sousTotal);
        const totalHT = sousTotal - remiseMontant;
        const tva = totalHT * (TVA_TAUX / 100);
        const totalTTC = totalHT + tva;
        let acompte = Math.max(0, Math.min(totalTTC, parseFloat(document.getElementById('cart_acompte').value) || 0));
        const reste = totalTTC - acompte;

        document.getElementById('cart_sousTotal').textContent = fmt(sousTotal);
        document.getElementById('cart_remiseAffichage').textContent = '- ' + fmt(remiseMontant);
        document.getElementById('cart_totalHT').textContent = fmt(totalHT);
        document.getElementById('cart_tva').textContent = fmt(tva);
        document.getElementById('cart_totalTTC').textContent = fmt(totalTTC);
        document.getElementById('cart_acompteAffichage').textContent = fmt(acompte);
        document.getElementById('cart_reste').textContent = fmt(reste);
        document.getElementById('cart_tvaRow').style.display = TVA_TAUX > 0 ? '' : 'none';
    }

    ['cart_remisePct', 'cart_remiseMontant', 'cart_acompte'].forEach(id => {
        document.getElementById(id).addEventListener('input', recalc);
    });

    /* Submit */
    document.getElementById('addFormVente').addEventListener('submit', async e => {
        e.preventDefault();
        if (cart.length === 0) return toast('warning', 'Ajoutez au moins un produit');
        const form = e.target;
        const btn = document.getElementById('cart_submit');
        btnLoader.on(btn);

        const fd = new FormData(form);
        cart.forEach((c, i) => {
            fd.append(`lignes[${i}][idProduit]`, c.idProduit);
            fd.append(`lignes[${i}][quantite]`, c.quantite);
            fd.append(`lignes[${i}][prixUnitaire]`, c.prixUnitaire);
        });

        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: fd });
        btnLoader.off(btn);
        if (json && json.success) {
            toast('success', json.message);
            hideModal('addModalVente');
            loadVentes();
            // Propose d'ouvrir la facture
            if (json.data && json.data.idVente) {
                window.open('accueil.php?page=facture&id=' + json.data.idVente, '_blank');
            }
        } else if (json && json.errors) {
            const msgs = Object.values(json.errors).join('\n');
            toast('error', msgs || 'Corriger les erreurs');
        } else {
            toast('error', json?.message || 'Erreur');
        }
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allVente') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });

    loadVentes();
})();
</script>
