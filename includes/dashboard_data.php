<?php
/**
 * DashboardData — agrégation intelligente des KPIs avec tendances,
 * comparaisons (N-1) et séries temporelles pour graphiques.
 */

if (!class_exists('DashboardData')) {

class DashboardData {
    private $pdo;
    private $devise;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
        $stmt = $this->pdo->prepare("SELECT valeur FROM parametres_app WHERE cle='entreprise_devise'");
        $stmt->execute();
        $this->devise = $stmt->fetchColumn() ?: 'FCFA';
    }

    public function devise() { return $this->devise; }

    /**
     * KPIs avec sparkline + delta vs période N-1.
     * Renvoie une liste de cards prêtes à afficher.
     */
    public function kpis() {
        $kpis = [];

        // 1. CA 30 derniers jours vs 30 jours précédents
        $ca30   = $this->sumVenteRange(30, 0);
        $ca30p  = $this->sumVenteRange(60, 30);
        $kpis[] = $this->buildKpi(
            'Chiffre d\'affaires (30j)',
            $ca30,
            $ca30p,
            'fa-shopping-bag',
            'brand',
            $this->sparkVenteDaily(30)
        );

        // 2. Marge 30j
        $marge30  = $this->sumMargeRange(30, 0);
        $marge30p = $this->sumMargeRange(60, 30);
        $kpis[] = $this->buildKpi(
            'Marge réelle (30j)',
            $marge30,
            $marge30p,
            'fa-line-chart',
            'success',
            $this->sparkMargeDaily(30)
        );

        // 3. Créances clients
        $creances = (float)$this->pdo->query(
            "SELECT COALESCE(SUM(resteAPayer), 0) FROM vente WHERE statut IN ('partiellement_payee','impayee')"
        )->fetchColumn();
        $nbImp = (int)$this->pdo->query(
            "SELECT COUNT(*) FROM vente WHERE statut IN ('partiellement_payee','impayee')"
        )->fetchColumn();
        $kpis[] = [
            'label' => 'Créances clients',
            'value' => $this->fmt($creances),
            'unit'  => $this->devise,
            'icon'  => 'fa-clock-o',
            'tile'  => 'warning',
            'delta' => null,
            'delta_label' => "$nbImp facture(s) à recouvrer",
            'spark' => null,
        ];

        // 4. Trésorerie (revenus + ventes - dépenses)
        $revenus  = (float)$this->pdo->query("SELECT COALESCE(SUM(montantRevenu), 0) FROM revenu")->fetchColumn();
        $ventes   = (float)$this->pdo->query(
            "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
             FROM vente WHERE (statut IS NULL OR statut != 'annulee')"
        )->fetchColumn();
        $depen    = (float)$this->pdo->query("SELECT COALESCE(SUM(montantDep), 0) FROM depenses")->fetchColumn();
        $depan    = (float)$this->pdo->query("SELECT COALESCE(SUM(prixDepannage), 0) FROM depannage")->fetchColumn();
        $solde    = $revenus + $ventes + $depan - $depen;
        $kpis[] = [
            'label' => 'Trésorerie nette',
            'value' => ($solde >= 0 ? '+ ' : '') . $this->fmt($solde),
            'unit'  => $this->devise,
            'icon'  => 'fa-balance-scale',
            'tile'  => $solde >= 0 ? 'success' : 'danger',
            'delta' => null,
            'delta_label' => $solde >= 0 ? 'Activité bénéficiaire' : 'Solde négatif',
            'spark' => null,
        ];

        return $kpis;
    }

    /**
     * Série pour graphique CA hebdo (7 derniers jours)
     */
    public function caWeekly() {
        $labels = []; $data = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $labels[] = $this->shortDayLabel($date);
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE DATE(dateVente) = ? AND (statut IS NULL OR statut != 'annulee')"
            );
            $stmt->execute([$date]);
            $data[] = (float)$stmt->fetchColumn();
        }
        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Série pour graphique CA mensuel (12 derniers mois)
     */
    public function caMonthly() {
        $labels = []; $data = [];
        for ($i = 11; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-$i months"));
            $labels[] = $this->shortMonthLabel($month);
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE DATE_FORMAT(dateVente, '%Y-%m') = ?
                   AND (statut IS NULL OR statut != 'annulee')"
            );
            $stmt->execute([$month]);
            $data[] = (float)$stmt->fetchColumn();
        }
        return ['labels' => $labels, 'data' => $data];
    }

    /**
     * Top produits (donut)
     */
    public function topProduits($limit = 5) {
        $rows = $this->pdo->query(
            "SELECT lv.libelleProduit AS label, SUM(lv.montantLigne) AS value
             FROM ligne_vente lv
             JOIN vente v ON v.idVente = lv.idVente
             WHERE v.dateVente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
               AND (v.statut IS NULL OR v.statut != 'annulee')
             GROUP BY lv.libelleProduit
             ORDER BY value DESC LIMIT $limit"
        )->fetchAll();
        return $rows ?: [];
    }

    /**
     * Cash flow comparatif (Revenus vs Dépenses sur 6 mois)
     */
    public function cashFlow() {
        $labels = []; $rev = []; $dep = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-$i months"));
            $labels[] = $this->shortMonthLabel($month);

            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(montantRevenu), 0) FROM revenu WHERE DATE_FORMAT(dateRev, '%Y-%m') = ?"
            );
            $stmt->execute([$month]);
            $r = (float)$stmt->fetchColumn();

            $stmtV = $this->pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE DATE_FORMAT(dateVente, '%Y-%m') = ?
                   AND (statut IS NULL OR statut != 'annulee')"
            );
            $stmtV->execute([$month]);
            $r += (float)$stmtV->fetchColumn();

            $stmt2 = $this->pdo->prepare(
                "SELECT COALESCE(SUM(montantDep), 0) FROM depenses WHERE DATE_FORMAT(dateDep, '%Y-%m') = ?"
            );
            $stmt2->execute([$month]);
            $d = (float)$stmt2->fetchColumn();

            $rev[] = $r;
            $dep[] = $d;
        }
        return ['labels' => $labels, 'revenus' => $rev, 'depenses' => $dep];
    }

    /**
     * Activité récente (feed) : ventes, dépenses, mouvements stock
     */
    public function recentActivity($limit = 8) {
        $items = [];
        // Ventes récentes
        $stmt = $this->pdo->query(
            "SELECT v.idVente AS id, v.numFacture, v.dateVente AS ts,
                    CASE WHEN v.totalTTC > 0 THEN v.totalTTC ELSE v.montantVente END AS montant,
                    COALESCE(c.nomClient, u.nomUtilisateur, 'comptoir') AS qui
             FROM vente v
             LEFT JOIN client c ON c.idClient = v.idClient
             LEFT JOIN user u ON u.idUtilisateur = v.idUtilisateur
             WHERE (v.statut IS NULL OR v.statut != 'annulee')
             ORDER BY v.dateVente DESC LIMIT $limit"
        );
        while ($r = $stmt->fetch()) {
            $items[] = [
                'type' => 'vente',
                'icon' => 'fa-shopping-bag',
                'tile' => 'brand',
                'title' => "Vente <b>{$r['numFacture']}</b> à <b>{$r['qui']}</b>",
                'meta' => $this->fmt($r['montant']) . " {$this->devise} · " . $this->timeAgo($r['ts']),
                'ts' => $r['ts'],
            ];
        }

        // Dépenses récentes
        try {
            $stmtD = $this->pdo->query(
                "SELECT idDep AS id, motifDep, montantDep, dateDep AS ts FROM depenses ORDER BY dateDep DESC LIMIT 4"
            );
            while ($r = $stmtD->fetch()) {
                $items[] = [
                    'type' => 'depense',
                    'icon' => 'fa-arrow-down',
                    'tile' => 'danger',
                    'title' => "Dépense <b>" . htmlspecialchars($r['motifDep'] ?? '') . "</b>",
                    'meta' => '-' . $this->fmt($r['montantDep']) . " {$this->devise} · " . $this->timeAgo($r['ts']),
                    'ts' => $r['ts'],
                ];
            }
        } catch (Exception $e) {}

        // Tri par ts décroissant
        usort($items, function($a, $b) { return strcmp($b['ts'], $a['ts']); });
        return array_slice($items, 0, $limit);
    }

    /* ---------- Helpers privés ---------- */
    private function sumVenteRange($daysAgoStart, $daysAgoEnd) {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
             FROM vente
             WHERE dateVente >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
               AND dateVente <  DATE_SUB(CURDATE(), INTERVAL ? DAY)
               AND (statut IS NULL OR statut != 'annulee')"
        );
        $stmt->execute([$daysAgoStart, $daysAgoEnd]);
        return (float)$stmt->fetchColumn();
    }
    private function sumMargeRange($daysAgoStart, $daysAgoEnd) {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(margeReelle), 0)
             FROM vente
             WHERE dateVente >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
               AND dateVente <  DATE_SUB(CURDATE(), INTERVAL ? DAY)
               AND (statut IS NULL OR statut != 'annulee')"
        );
        $stmt->execute([$daysAgoStart, $daysAgoEnd]);
        return (float)$stmt->fetchColumn();
    }
    private function sparkVenteDaily($n) {
        $points = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE DATE(dateVente) = DATE_SUB(CURDATE(), INTERVAL ? DAY)
                   AND (statut IS NULL OR statut != 'annulee')"
            );
            $stmt->execute([$i]);
            $points[] = (float)$stmt->fetchColumn();
        }
        return $points;
    }
    private function sparkMargeDaily($n) {
        $points = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(margeReelle), 0) FROM vente
                 WHERE DATE(dateVente) = DATE_SUB(CURDATE(), INTERVAL ? DAY)
                   AND (statut IS NULL OR statut != 'annulee')"
            );
            $stmt->execute([$i]);
            $points[] = (float)$stmt->fetchColumn();
        }
        return $points;
    }
    private function buildKpi($label, $cur, $prev, $icon, $tile, $sparkPoints) {
        $delta = null; $deltaClass = 'flat'; $deltaLabel = '—';
        if ($prev > 0) {
            $delta = round(($cur - $prev) / $prev * 100, 1);
            $deltaClass = $delta > 0.1 ? 'up' : ($delta < -0.1 ? 'down' : 'flat');
            $sign = $delta >= 0 ? '+' : '';
            $deltaLabel = "{$sign}{$delta}% vs période précédente";
        } elseif ($cur > 0) {
            $deltaClass = 'up'; $deltaLabel = 'Nouvelle activité';
        }
        return [
            'label' => $label,
            'value' => $this->fmt($cur),
            'unit'  => $this->devise,
            'icon'  => $icon,
            'tile'  => $tile,
            'delta' => $delta,
            'delta_class' => $deltaClass,
            'delta_label' => $deltaLabel,
            'spark' => $sparkPoints,
        ];
    }
    private function fmt($n) { return number_format((float)$n, 0, ',', ' '); }
    private function shortDayLabel($date) {
        $jours = ['Dim','Lun','Mar','Mer','Jeu','Ven','Sam'];
        return $jours[(int)date('w', strtotime($date))] . ' ' . date('d', strtotime($date));
    }
    private function shortMonthLabel($yyyymm) {
        $mois = ['Jan','Fév','Mar','Avr','Mai','Juin','Juil','Aoû','Sep','Oct','Nov','Déc'];
        $ts = strtotime($yyyymm . '-01');
        return $mois[(int)date('n', $ts) - 1] . ' ' . date('y', $ts);
    }
    private function timeAgo($ts) {
        $diff = time() - strtotime($ts);
        if ($diff < 60) return "à l'instant";
        if ($diff < 3600) return floor($diff / 60) . " min";
        if ($diff < 86400) return floor($diff / 3600) . " h";
        if ($diff < 604800) return floor($diff / 86400) . " j";
        return date('d/m/Y', strtotime($ts));
    }

    /**
     * Génère le SVG d'une sparkline à partir d'une série de points.
     */
    public static function svgSparkline($points, $w = 80, $h = 28) {
        if (empty($points) || count($points) < 2) {
            return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '"></svg>';
        }
        $min = min($points); $max = max($points);
        $range = $max - $min ?: 1;
        $n = count($points);
        $dx = $w / ($n - 1);
        $coords = [];
        foreach ($points as $i => $v) {
            $x = $i * $dx;
            $y = $h - (($v - $min) / $range) * ($h - 4) - 2;
            $coords[] = round($x, 1) . ',' . round($y, 1);
        }
        $linePath = 'M ' . implode(' L ', $coords);
        $areaPath = $linePath . ' L ' . round(($n - 1) * $dx, 1) . ',' . $h . ' L 0,' . $h . ' Z';
        $cls = $points[$n - 1] >= $points[0] ? 'up' : 'down';
        return '<svg class="spark ' . $cls . '" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">'
            . '<path class="spark-area" d="' . $areaPath . '"/>'
            . '<path class="spark-line" d="' . $linePath . '"/>'
            . '</svg>';
    }
}

} // end class_exists guard
