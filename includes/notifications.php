<?php
/**
 * Notifications — génération en temps réel des alertes business
 * (sans table de persistance, calculé à la volée).
 */

if (!class_exists('NotificationCenter')) {

class NotificationCenter {
    private $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    /**
     * Renvoie un array de notifications [['icon','tile','title','desc','url','time','unread']].
     */
    public function all() {
        $list = [];

        // 1. Ruptures de stock
        try {
            $rupt = $this->pdo->query(
                "SELECT libelleProd, qteStok, seuilAlerte
                 FROM produits WHERE seuilAlerte > 0 AND qteStok <= seuilAlerte
                 ORDER BY qteStok ASC LIMIT 5"
            )->fetchAll();
            foreach ($rupt as $p) {
                $list[] = [
                    'icon' => $p['qteStok'] == 0 ? 'fa-times-circle' : 'fa-exclamation-triangle',
                    'tile' => $p['qteStok'] == 0 ? 'icon-tile-danger' : 'icon-tile-warning',
                    'title' => $p['qteStok'] == 0 ? "Rupture : {$p['libelleProd']}" : "Stock faible : {$p['libelleProd']}",
                    'desc' => "{$p['qteStok']} en stock (seuil {$p['seuilAlerte']}). Réapprovisionner.",
                    'url' => 'accueil.php?page=stock_entrees',
                    'time' => 'Stock',
                    'unread' => true,
                ];
            }
        } catch (Exception $e) {}

        // 2. Factures impayées anciennes (>14 jours)
        try {
            $imp = $this->pdo->query(
                "SELECT v.numFacture, v.resteAPayer, v.dateVente, c.nomClient,
                        DATEDIFF(NOW(), v.dateVente) AS age
                 FROM vente v
                 LEFT JOIN client c ON c.idClient = v.idClient
                 WHERE v.statut IN ('partiellement_payee','impayee')
                   AND v.resteAPayer > 0
                   AND DATEDIFF(NOW(), v.dateVente) >= 14
                 ORDER BY v.dateVente ASC LIMIT 5"
            )->fetchAll();
            foreach ($imp as $f) {
                $client = $f['nomClient'] ?: 'comptoir';
                $list[] = [
                    'icon' => 'fa-clock-o',
                    'tile' => 'icon-tile-warning',
                    'title' => "Impayé ancien : {$f['numFacture']}",
                    'desc' => "$client doit " . number_format($f['resteAPayer'], 0, ',', ' ') . " depuis {$f['age']} jours.",
                    'url' => 'accueil.php?page=vente',
                    'time' => "il y a {$f['age']}j",
                    'unread' => true,
                ];
            }
        } catch (Exception $e) {}

        // 3. Produits sans vente depuis longtemps (dormants)
        try {
            $jdormant = (int)$this->pdo->query("SELECT valeur FROM parametres_app WHERE cle='stock_jours_dormant'")
                ->fetchColumn() ?: 60;
            $dorm = $this->pdo->query(
                "SELECT libelleProd, qteStok,
                        DATEDIFF(NOW(), dateDerniereSortie) AS idle
                 FROM produits
                 WHERE dateDerniereSortie IS NOT NULL
                   AND DATEDIFF(NOW(), dateDerniereSortie) >= $jdormant
                   AND qteStok > 0
                 ORDER BY dateDerniereSortie ASC LIMIT 3"
            )->fetchAll();
            foreach ($dorm as $p) {
                $list[] = [
                    'icon' => 'fa-snowflake-o',
                    'tile' => 'icon-tile-info',
                    'title' => "Produit dormant : {$p['libelleProd']}",
                    'desc' => "Pas vendu depuis {$p['idle']} jours, {$p['qteStok']} unité(s) immobilisée(s).",
                    'url' => 'accueil.php?page=produits',
                    'time' => "{$p['idle']}j sans vente",
                    'unread' => false,
                ];
            }
        } catch (Exception $e) {}

        // 4. Péremption proche
        try {
            $jper = (int)$this->pdo->query("SELECT valeur FROM parametres_app WHERE cle='stock_jours_peremption'")
                ->fetchColumn() ?: 30;
            $per = $this->pdo->query(
                "SELECT p.libelleProd, l.datePeremption, l.qteRestante,
                        DATEDIFF(l.datePeremption, NOW()) AS jrestants
                 FROM lot_stock l
                 JOIN produits p ON p.idProduit = l.idProduit
                 WHERE l.datePeremption IS NOT NULL
                   AND l.qteRestante > 0
                   AND DATEDIFF(l.datePeremption, NOW()) BETWEEN 0 AND $jper
                 ORDER BY l.datePeremption ASC LIMIT 3"
            )->fetchAll();
            foreach ($per as $l) {
                $list[] = [
                    'icon' => 'fa-calendar-times-o',
                    'tile' => 'icon-tile-danger',
                    'title' => "Péremption : {$l['libelleProd']}",
                    'desc' => "Expire dans {$l['jrestants']}j ({$l['qteRestante']} unité(s) restantes).",
                    'url' => 'accueil.php?page=stock_mouvements',
                    'time' => "{$l['jrestants']}j",
                    'unread' => true,
                ];
            }
        } catch (Exception $e) {}

        return $list;
    }

    public function unreadCount() {
        $n = 0;
        foreach ($this->all() as $item) if (!empty($item['unread'])) $n++;
        return $n;
    }
}

} // end class_exists guard
