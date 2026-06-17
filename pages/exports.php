<?php
require_once "config/database.php";
require_once "includes/exporters.php";

$devise = $pdo->query("SELECT valeur FROM parametres_app WHERE cle='entreprise_devise'")->fetchColumn() ?: 'FCFA';
$entNom = $pdo->query("SELECT valeur FROM parametres_app WHERE cle='entreprise_nom'")->fetchColumn() ?: 'GEEK APPLI';

/* Endpoints AJAX/DL */
if (isset($_GET['action'])) {
    $type = $_GET['type'] ?? '';
    $fmt  = $_GET['fmt'] ?? 'csv';

    if ($type === 'ventes') {
        $rows = $pdo->query("
            SELECT v.numFacture, v.dateVente, COALESCE(c.nomClient,'comptoir') AS client,
                   v.modePaiement, v.statut,
                   COALESCE(v.totalTTC, v.montantVente) AS total,
                   v.acompte, v.resteAPayer
            FROM vente v
            LEFT JOIN client c ON c.idClient = v.idClient
            ORDER BY v.dateVente DESC
        ")->fetchAll();

        $cols = [
            'N° Facture' => 'numFacture',
            'Date' => 'dateVente',
            'Client' => 'client',
            'Paiement' => 'modePaiement',
            'Statut' => 'statut',
            'Total' => 'total',
            'Acompte' => 'acompte',
            'Reste à payer' => 'resteAPayer',
        ];

        if ($fmt === 'csv') {
            Exporter::csv("ventes_" . date('Ymd'), $cols, $rows);
        } else {
            $header = "<h1>$entNom</h1><div class='meta'>Rapport ventes · " . date('d/m/Y H:i') . "</div><h2>Liste des ventes</h2>";
            $total = array_sum(array_column($rows, 'total'));
            $body = Exporter::htmlTable($cols, $rows);
            $body .= "<p class='total'>Total général : " . number_format($total, 0, ',', ' ') . " $devise</p>";
            Exporter::htmlPrint("Rapport ventes", $header, $body);
        }
    }

    if ($type === 'clients') {
        $rows = $pdo->query("
            SELECT c.nomClient, c.telephone, c.email, c.typeClient,
                   COUNT(v.idVente) AS nb_ventes,
                   COALESCE(SUM(CASE WHEN v.totalTTC > 0 THEN v.totalTTC ELSE v.montantVente END), 0) AS ca
            FROM client c
            LEFT JOIN vente v ON v.idClient = c.idClient AND (v.statut IS NULL OR v.statut != 'annulee')
            GROUP BY c.idClient
            ORDER BY ca DESC
        ")->fetchAll();
        $cols = [
            'Nom' => 'nomClient', 'Téléphone' => 'telephone', 'Email' => 'email',
            'Type' => 'typeClient', 'Ventes' => 'nb_ventes', 'CA total' => 'ca',
        ];
        if ($fmt === 'csv') {
            Exporter::csv("clients_" . date('Ymd'), $cols, $rows);
        } else {
            $header = "<h1>$entNom</h1><div class='meta'>Annuaire clients · " . date('d/m/Y H:i') . "</div><h2>Fichier client</h2>";
            Exporter::htmlPrint("Fichier client", $header, Exporter::htmlTable($cols, $rows));
        }
    }

    if ($type === 'stock') {
        $rows = $pdo->query("
            SELECT libelleProd, qteStok, seuilAlerte, prixDeVente, cump, dateDerniereSortie
            FROM produits ORDER BY libelleProd
        ")->fetchAll();
        $cols = [
            'Produit' => 'libelleProd', 'Quantité' => 'qteStok', 'Seuil' => 'seuilAlerte',
            'Prix vente' => 'prixDeVente', 'CUMP' => 'cump', 'Dernière sortie' => 'dateDerniereSortie',
        ];
        if ($fmt === 'csv') {
            Exporter::csv("stock_" . date('Ymd'), $cols, $rows);
        } else {
            $header = "<h1>$entNom</h1><div class='meta'>État du stock · " . date('d/m/Y H:i') . "</div><h2>Inventaire</h2>";
            Exporter::htmlPrint("État du stock", $header, Exporter::htmlTable($cols, $rows));
        }
    }

    if ($type === 'finance') {
        $rev = (float)$pdo->query("SELECT COALESCE(SUM(montantRevenu),0) FROM revenu")->fetchColumn();
        $vente = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN totalTTC>0 THEN totalTTC ELSE montantVente END),0) FROM vente WHERE (statut IS NULL OR statut!='annulee')")->fetchColumn();
        $dep = (float)$pdo->query("SELECT COALESCE(SUM(montantDep),0) FROM depenses")->fetchColumn();
        $solde = $rev + $vente - $dep;
        $rows = [
            ['poste' => 'Revenus directs', 'montant' => $rev],
            ['poste' => 'Ventes (CA)', 'montant' => $vente],
            ['poste' => 'Dépenses', 'montant' => -$dep],
            ['poste' => 'SOLDE NET', 'montant' => $solde],
        ];
        $cols = ['Poste' => 'poste', 'Montant' => 'montant'];
        if ($fmt === 'csv') {
            Exporter::csv("finance_" . date('Ymd'), $cols, $rows);
        } else {
            $header = "<h1>$entNom</h1><div class='meta'>Bilan financier · " . date('d/m/Y H:i') . "</div><h2>Bilan synthétique</h2>";
            $body = Exporter::htmlTable($cols, $rows);
            $body .= "<p class='total'>Solde net : " . number_format($solde, 0, ',', ' ') . " $devise</p>";
            Exporter::htmlPrint("Bilan financier", $header, $body);
        }
    }
    exit;
}

/* Vue page : centre d'exports */
?>
<div class="grid grid-2">
    <?php
    $items = [
        ['type' => 'ventes',   'icon' => 'fa-shopping-bag', 'tile' => 'brand',   'title' => 'Ventes',   'desc' => 'Liste complète des factures avec statut, paiement et montants.'],
        ['type' => 'clients',  'icon' => 'fa-users',        'tile' => 'info',    'title' => 'Clients',  'desc' => 'Annuaire clients avec historique d\'achat et CA total.'],
        ['type' => 'stock',    'icon' => 'fa-cube',         'tile' => 'warning', 'title' => 'Stock',    'desc' => 'Inventaire détaillé : quantités, seuils, prix, CUMP.'],
        ['type' => 'finance',  'icon' => 'fa-balance-scale','tile' => 'success', 'title' => 'Finance',  'desc' => 'Bilan synthétique : revenus, ventes, dépenses, solde.'],
    ];
    foreach ($items as $it):
    ?>
    <div class="card">
        <div class="flex-row" style="gap:14px; margin-bottom:12px;">
            <span class="kpi-icon icon-tile-<?= $it['tile'] ?>" style="margin:0;">
                <i class="fa <?= $it['icon'] ?>"></i>
            </span>
            <div>
                <h3 class="card-title" style="margin:0;"><?= $it['title'] ?></h3>
                <p class="card-sub" style="margin:2px 0 0;"><?= $it['desc'] ?></p>
            </div>
        </div>
        <div class="flex-row" style="gap:8px;">
            <a href="accueil.php?page=exports&action=download&type=<?= $it['type'] ?>&fmt=csv" class="btn btn-secondary btn-sm">
                <i class="fa fa-file-excel-o"></i> Excel (.csv)
            </a>
            <a href="accueil.php?page=exports&action=download&type=<?= $it['type'] ?>&fmt=pdf" target="_blank" class="btn btn-outline btn-sm">
                <i class="fa fa-file-pdf-o"></i> PDF imprimable
            </a>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="alert alert-info mt-5">
    <i class="fa fa-info-circle"></i>
    <div>
        <strong>Astuce :</strong> les exports PDF s'ouvrent dans une nouvelle fenêtre avec un dialogue d'impression — choisissez « Enregistrer en PDF » comme destination.
    </div>
</div>
