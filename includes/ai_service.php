<?php
/**
 * AI Service — abstraction d'un fournisseur d'IA pour GEEK APPLI.
 *
 * Implémentation actuelle : STUB intelligent.
 * Génère des réponses basées sur des règles + données métier réelles.
 * Pour brancher la vraie IA :
 *   1. Renseigner AI_PROVIDER + AI_API_KEY en bas du fichier
 *   2. Décommenter callRealAPI() et adapter le payload
 */

if (!class_exists('AIService')) {

class AIService {
    private $pdo;
    private $devise;
    private $entreprise;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
        $this->devise = $this->getParam('entreprise_devise', 'FCFA');
        $this->entreprise = $this->getParam('entreprise_nom', 'GEEK APPLI');
    }

    private function getParam($cle, $default = '') {
        try {
            $stmt = $this->pdo->prepare("SELECT valeur FROM parametres_app WHERE cle = ?");
            $stmt->execute([$cle]);
            $v = $stmt->fetchColumn();
            return $v !== false ? $v : $default;
        } catch (Exception $e) { return $default; }
    }

    /**
     * Répond à une question utilisateur. Détecte l'intention et compose
     * une réponse data-driven.
     */
    public function respond($question) {
        $q = mb_strtolower(trim($question));
        $context = $this->snapshot();

        // Routage par intention
        if ($this->matchAny($q, ['ca','chiffre','affaire','revenu','vente'])) {
            return $this->answerCA($context);
        }
        if ($this->matchAny($q, ['rupture','stock','epuise','epuisé','manque'])) {
            return $this->answerStock($context);
        }
        if ($this->matchAny($q, ['client','meilleur','top'])) {
            return $this->answerTopClients($context);
        }
        if ($this->matchAny($q, ['produit','best','populaire','vendu'])) {
            return $this->answerTopProducts($context);
        }
        if ($this->matchAny($q, ['impayé','impaye','créance','dette','dû','du'])) {
            return $this->answerCreances($context);
        }
        if ($this->matchAny($q, ['marge','benefice','profit','rentab'])) {
            return $this->answerMarge($context);
        }
        if ($this->matchAny($q, ['depense','dépense','sortie','cout','coût'])) {
            return $this->answerDepenses($context);
        }
        if ($this->matchAny($q, ['anomal','suspect','etrange','étrange','bizarre','inhabituel'])) {
            return $this->answerAnomalies($context);
        }
        if ($this->matchAny($q, ['recommand','conseil','suggest','que faire','action'])) {
            return $this->answerRecommendations($context);
        }
        if ($this->matchAny($q, ['bonjour','salut','hello','hi','hey','bonsoir'])) {
            return "Bonjour ! Je suis l'assistant IA de {$this->entreprise}. Je peux analyser votre activité commerciale en temps réel : ventes, marges, stocks, créances clients, anomalies. Posez-moi une question ou choisissez une suggestion.";
        }

        // Réponse par défaut : récap global
        return $this->answerOverview($context);
    }

    /**
     * Liste d'insights auto-générés pour le dashboard.
     * Renvoie un array de ['severity', 'icon', 'badge', 'title', 'body', 'action_label', 'action_url'].
     */
    public function dailyInsights() {
        $insights = [];
        $ctx = $this->snapshot();

        // Insight 1 : croissance du CA
        if ($ctx['ca_growth_pct'] >= 10) {
            $insights[] = [
                'severity' => 'success',
                'icon' => 'fa-rocket',
                'badge' => 'Croissance',
                'title' => "Votre CA progresse de +{$ctx['ca_growth_pct']}% vs la semaine dernière",
                'body' => "Belle dynamique : " . $this->fmt($ctx['ca_week']) . " {$this->devise} cette semaine contre " . $this->fmt($ctx['ca_week_prev']) . " {$this->devise} la précédente. Capitalisez sur les produits qui tirent la croissance.",
                'action_label' => 'Voir les meilleures ventes',
                'action_url' => 'accueil.php?page=vente',
            ];
        } elseif ($ctx['ca_growth_pct'] <= -10) {
            $insights[] = [
                'severity' => 'warning',
                'icon' => 'fa-arrow-down',
                'badge' => 'Alerte',
                'title' => "Votre CA recule de {$ctx['ca_growth_pct']}% vs la semaine dernière",
                'body' => "Cette semaine : " . $this->fmt($ctx['ca_week']) . " {$this->devise} contre " . $this->fmt($ctx['ca_week_prev']) . " {$this->devise} avant. Vérifiez les promotions concurrentes et l'état du stock des best-sellers.",
                'action_label' => 'Analyser les ventes',
                'action_url' => 'accueil.php?page=finance_dash',
            ];
        }

        // Insight 2 : rupture de stock imminente (prédictif)
        if (!empty($ctx['rupture_imminente'])) {
            $top = $ctx['rupture_imminente'][0];
            $insights[] = [
                'severity' => 'danger',
                'icon' => 'fa-exclamation-triangle',
                'badge' => 'Prédiction stock',
                'title' => "Rupture imminente : {$top['libelle']}",
                'body' => "Au rythme de vente actuel, rupture probable dans ~{$top['jours_restants']} jour(s). Stock actuel : {$top['qte']} unité(s), seuil d'alerte : {$top['seuil']}.",
                'action_label' => 'Commander',
                'action_url' => 'accueil.php?page=stock_entrees',
            ];
        }

        // Insight 3 : créances clients
        if ($ctx['creances_total'] > 0 && $ctx['nb_impayees'] >= 3) {
            $insights[] = [
                'severity' => 'warning',
                'icon' => 'fa-clock-o',
                'badge' => 'Cash flow',
                'title' => "{$ctx['nb_impayees']} factures impayées totalisent " . $this->fmt($ctx['creances_total']) . " {$this->devise}",
                'body' => "Pensez à relancer vos clients. La plus ancienne facture impayée date de {$ctx['plus_vieille_impayee']}.",
                'action_label' => 'Voir les impayés',
                'action_url' => 'accueil.php?page=vente',
            ];
        }

        // Insight 4 : marge en hausse / baisse
        if (abs($ctx['marge_pct_var']) >= 3) {
            $sev = $ctx['marge_pct_var'] > 0 ? 'success' : 'warning';
            $sign = $ctx['marge_pct_var'] > 0 ? '+' : '';
            $insights[] = [
                'severity' => $sev,
                'icon' => 'fa-percent',
                'badge' => 'Marge',
                'title' => "Votre taux de marge varie de {$sign}{$ctx['marge_pct_var']}pts",
                'body' => "Marge actuelle : {$ctx['marge_pct']}% du CA. " . ($ctx['marge_pct_var'] > 0
                    ? "Vous gagnez plus par vente — excellent."
                    : "Vérifiez les coûts d'achat ou les remises accordées."),
                'action_label' => 'Voir les marges',
                'action_url' => 'accueil.php?page=finance_dash',
            ];
        }

        // Insight 5 : anomalie de dépenses
        if ($ctx['depenses_anormales']) {
            $insights[] = [
                'severity' => 'warning',
                'icon' => 'fa-search',
                'badge' => 'Anomalie détectée',
                'title' => "Dépenses du jour 3x supérieures à la moyenne",
                'body' => "Aujourd'hui : " . $this->fmt($ctx['depenses_jour']) . " {$this->devise}, moyenne 7 derniers jours : " . $this->fmt($ctx['depenses_moy7']) . " {$this->devise}. Vérifiez qu'il ne s'agit pas d'une erreur de saisie.",
                'action_label' => 'Vérifier les dépenses',
                'action_url' => 'accueil.php?page=depenses',
            ];
        }

        // Insight 6 : pas de vente aujourd'hui
        if ($ctx['ca_jour'] == 0 && date('H') >= 14) {
            $insights[] = [
                'severity' => 'warning',
                'icon' => 'fa-coffee',
                'badge' => 'Activité',
                'title' => "Aucune vente enregistrée aujourd'hui",
                'body' => "Il est " . date('H') . "h et aucune transaction n'a été saisie. Pensez à enregistrer vos ventes au fil de l'eau pour des indicateurs fiables.",
                'action_label' => 'Nouvelle vente',
                'action_url' => 'accueil.php?page=vente',
            ];
        }

        // Insight 7 : top performer (encouragement)
        if (!empty($ctx['top_produit']) && empty($insights)) {
            $insights[] = [
                'severity' => 'info',
                'icon' => 'fa-trophy',
                'badge' => 'Top produit',
                'title' => "{$ctx['top_produit']['libelle']} reste votre best-seller",
                'body' => "Il a généré " . $this->fmt($ctx['top_produit']['ca']) . " {$this->devise} sur les 30 derniers jours. Assurez-vous que son stock reste suffisant.",
                'action_label' => 'Voir le produit',
                'action_url' => 'accueil.php?page=produits',
            ];
        }

        if (empty($insights)) {
            $insights[] = [
                'severity' => 'info',
                'icon' => 'fa-lightbulb-o',
                'badge' => 'Tout va bien',
                'title' => "Aucune alerte critique pour le moment",
                'body' => "Votre activité semble équilibrée. Continuez à enregistrer ventes et dépenses pour que l'assistant détecte tendances et opportunités.",
                'action_label' => 'Voir le détail',
                'action_url' => 'accueil.php?page=finance_dash',
            ];
        }

        return $insights;
    }

    /**
     * Suggestions de questions pour amorcer le chat.
     */
    public function suggestions() {
        return [
            "Comment va mon chiffre d'affaires ?",
            "Quels produits risquent la rupture ?",
            "Combien me doivent mes clients ?",
            "Quels sont mes meilleurs clients ?",
            "Détecte des anomalies",
            "Que me conseilles-tu ?",
        ];
    }

    /* ============================================================
       Snapshot data métier (cache requête lourde par appel)
       ============================================================ */
    private $_snapshot = null;
    private function snapshot() {
        if ($this->_snapshot !== null) return $this->_snapshot;

        $s = [];
        $s['devise'] = $this->devise;

        try {
            // CA total (hors annulées)
            $s['ca_total'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();

            // CA semaine courante (lundi → aujourd'hui)
            $s['ca_week'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente
                 WHERE YEARWEEK(dateVente, 1) = YEARWEEK(NOW(), 1)
                   AND (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();

            // CA semaine précédente
            $s['ca_week_prev'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente
                 WHERE YEARWEEK(dateVente, 1) = YEARWEEK(DATE_SUB(NOW(), INTERVAL 1 WEEK), 1)
                   AND (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();

            // CA aujourd'hui
            $s['ca_jour'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0)
                 FROM vente WHERE DATE(dateVente) = CURDATE()
                   AND (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();

            $s['ca_growth_pct'] = $s['ca_week_prev'] > 0
                ? round(($s['ca_week'] - $s['ca_week_prev']) / $s['ca_week_prev'] * 100, 1)
                : 0;

            // Marge
            $s['marge_total'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(margeReelle), 0) FROM vente
                 WHERE (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();
            $s['marge_pct'] = $s['ca_total'] > 0 ? round($s['marge_total'] / $s['ca_total'] * 100, 1) : 0;

            // Marge précédente (mois -1)
            $margePrev = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(margeReelle), 0) / NULLIF(SUM(CASE WHEN totalTTC > 0 THEN totalTTC ELSE montantVente END), 0) * 100
                 FROM vente
                 WHERE MONTH(dateVente) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
                   AND YEAR(dateVente) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
                   AND (statut IS NULL OR statut != 'annulee')"
            )->fetchColumn();
            $s['marge_pct_var'] = $margePrev ? round($s['marge_pct'] - $margePrev, 1) : 0;

            // Créances
            $s['creances_total'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(resteAPayer), 0) FROM vente
                 WHERE statut IN ('partiellement_payee', 'impayee')"
            )->fetchColumn();
            $s['nb_impayees'] = (int)$this->pdo->query(
                "SELECT COUNT(*) FROM vente WHERE statut IN ('partiellement_payee', 'impayee')"
            )->fetchColumn();
            $vieille = $this->pdo->query(
                "SELECT DATE_FORMAT(MIN(dateVente), '%d/%m/%Y') FROM vente
                 WHERE statut IN ('partiellement_payee', 'impayee')"
            )->fetchColumn();
            $s['plus_vieille_impayee'] = $vieille ?: '—';

            // Dépenses
            $s['depenses_jour'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(montantDep), 0) FROM depenses WHERE DATE(dateDep) = CURDATE()"
            )->fetchColumn();
            $s['depenses_moy7'] = (float)$this->pdo->query(
                "SELECT COALESCE(SUM(montantDep), 0) / 7 FROM depenses
                 WHERE dateDep BETWEEN DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND CURDATE()"
            )->fetchColumn();
            $s['depenses_anormales'] = $s['depenses_moy7'] > 0
                && $s['depenses_jour'] >= 3 * $s['depenses_moy7']
                && $s['depenses_jour'] > 0;

            // Rupture imminente — produits dont qteStok <= seuilAlerte * 1.5
            $s['rupture_imminente'] = [];
            $rows = $this->pdo->query(
                "SELECT libelleProd, qteStok, seuilAlerte
                 FROM produits
                 WHERE seuilAlerte > 0
                   AND qteStok <= seuilAlerte * 2
                 ORDER BY (qteStok / NULLIF(seuilAlerte, 0)) ASC
                 LIMIT 5"
            )->fetchAll();
            foreach ($rows as $r) {
                // Vitesse de vente : qte vendue / 30 jours
                $stmt = $this->pdo->prepare(
                    "SELECT COALESCE(SUM(lv.quantite), 0) / 30 AS rythme
                     FROM ligne_vente lv
                     JOIN vente v ON v.idVente = lv.idVente
                     JOIN produits p ON p.idProduit = lv.idProduit
                     WHERE p.libelleProd = ?
                       AND v.dateVente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                       AND (v.statut IS NULL OR v.statut != 'annulee')"
                );
                $stmt->execute([$r['libelleProd']]);
                $rythme = (float)$stmt->fetchColumn();
                $jours = $rythme > 0 ? max(0, (int)floor($r['qteStok'] / $rythme)) : 999;
                $s['rupture_imminente'][] = [
                    'libelle' => $r['libelleProd'],
                    'qte' => (int)$r['qteStok'],
                    'seuil' => (int)$r['seuilAlerte'],
                    'jours_restants' => $jours,
                ];
            }

            // Top produit (30j)
            $top = $this->pdo->query(
                "SELECT lv.libelleProduit AS libelle,
                        SUM(lv.montantLigne) AS ca,
                        SUM(lv.quantite) AS qte
                 FROM ligne_vente lv
                 JOIN vente v ON v.idVente = lv.idVente
                 WHERE v.dateVente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                   AND (v.statut IS NULL OR v.statut != 'annulee')
                 GROUP BY lv.libelleProduit
                 ORDER BY ca DESC LIMIT 1"
            )->fetch();
            $s['top_produit'] = $top ?: null;

            // Top client (30j)
            $tc = $this->pdo->query(
                "SELECT c.nomClient AS nom,
                        SUM(CASE WHEN v.totalTTC > 0 THEN v.totalTTC ELSE v.montantVente END) AS ca,
                        COUNT(*) AS nb_ventes
                 FROM vente v
                 JOIN client c ON c.idClient = v.idClient
                 WHERE v.dateVente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                   AND (v.statut IS NULL OR v.statut != 'annulee')
                 GROUP BY c.idClient
                 ORDER BY ca DESC LIMIT 1"
            )->fetch();
            $s['top_client'] = $tc ?: null;

        } catch (Exception $e) {
            // Si certaines tables n'existent pas, on continue avec ce qu'on a
        }

        return $this->_snapshot = $s;
    }

    /* ---------- Réponses formatées ---------- */
    private function answerCA($c) {
        $sign = $c['ca_growth_pct'] >= 0 ? '+' : '';
        $tendance = $c['ca_growth_pct'] > 0 ? "en hausse 📈" : ($c['ca_growth_pct'] < 0 ? "en baisse 📉" : "stable");
        return "Voici votre chiffre d'affaires :\n\n"
            . "• Aujourd'hui : " . $this->fmt($c['ca_jour']) . " {$this->devise}\n"
            . "• Cette semaine : " . $this->fmt($c['ca_week']) . " {$this->devise}\n"
            . "• Semaine précédente : " . $this->fmt($c['ca_week_prev']) . " {$this->devise}\n"
            . "• Total cumulé : " . $this->fmt($c['ca_total']) . " {$this->devise}\n\n"
            . "Évolution hebdo : {$sign}{$c['ca_growth_pct']}% — {$tendance}.";
    }

    private function answerStock($c) {
        if (empty($c['rupture_imminente'])) {
            return "Bonne nouvelle : aucun produit n'est en rupture imminente. Tous vos stocks sont au-dessus du seuil critique.";
        }
        $msg = "⚠️ Produits à surveiller (rupture probable) :\n\n";
        foreach ($c['rupture_imminente'] as $p) {
            $j = $p['jours_restants'] >= 999 ? "—" : "{$p['jours_restants']} j";
            $msg .= "• {$p['libelle']} : {$p['qte']} en stock (seuil {$p['seuil']}) — autonomie ~{$j}\n";
        }
        $msg .= "\nJe vous conseille de passer commande pour les 2-3 premiers de la liste.";
        return $msg;
    }

    private function answerTopClients($c) {
        if (empty($c['top_client'])) {
            return "Pas encore assez de données client sur les 30 derniers jours pour identifier un top.";
        }
        $tc = $c['top_client'];
        return "Votre meilleur client sur 30 jours : **{$tc['nom']}** avec "
            . $this->fmt($tc['ca']) . " {$this->devise} de CA sur {$tc['nb_ventes']} vente(s). Pensez à le fidéliser (remise spéciale, message personnalisé).";
    }

    private function answerTopProducts($c) {
        if (empty($c['top_produit'])) {
            return "Aucune vente sur les 30 derniers jours pour identifier un top produit.";
        }
        $p = $c['top_produit'];
        return "🏆 Votre best-seller du mois : **{$p['libelle']}**\n\n"
            . "• CA généré : " . $this->fmt($p['ca']) . " {$this->devise}\n"
            . "• Quantité vendue : {$p['qte']} unités\n\n"
            . "C'est votre produit moteur — assurez-vous que le stock suit.";
    }

    private function answerCreances($c) {
        if ($c['creances_total'] == 0) {
            return "Aucune créance client en attente. 100% des ventes sont encaissées. 👍";
        }
        return "Vos clients vous doivent " . $this->fmt($c['creances_total']) . " {$this->devise} "
            . "réparti(s) sur {$c['nb_impayees']} facture(s). La plus ancienne date du {$c['plus_vieille_impayee']}. "
            . "Pensez à les relancer cette semaine.";
    }

    private function answerMarge($c) {
        $sign = $c['marge_pct_var'] >= 0 ? '+' : '';
        $tendance = $c['marge_pct_var'] > 0 ? "en progression" : ($c['marge_pct_var'] < 0 ? "en érosion" : "stable");
        return "Votre marge réelle : " . $this->fmt($c['marge_total']) . " {$this->devise} "
            . "({$c['marge_pct']}% du CA).\n\n"
            . "Variation vs mois précédent : {$sign}{$c['marge_pct_var']} pts — marge {$tendance}.\n\n"
            . ($c['marge_pct'] < 15 ? "⚠️ La marge est faible. Vérifiez vos coûts d'achat ou la politique de remise." : "✅ Marge saine.");
    }

    private function answerDepenses($c) {
        $msg = "Dépenses :\n\n"
            . "• Aujourd'hui : " . $this->fmt($c['depenses_jour']) . " {$this->devise}\n"
            . "• Moyenne 7 derniers jours : " . $this->fmt($c['depenses_moy7']) . " {$this->devise}/jour\n\n";
        if ($c['depenses_anormales']) {
            $msg .= "⚠️ Les dépenses du jour sont anormalement élevées (>3x la moyenne). Vérifiez les dernières saisies.";
        } else {
            $msg .= "Niveau de dépenses conforme à votre moyenne récente.";
        }
        return $msg;
    }

    private function answerAnomalies($c) {
        $anomalies = [];
        if ($c['depenses_anormales']) {
            $anomalies[] = "• Dépenses du jour 3x supérieures à la moyenne (" . $this->fmt($c['depenses_jour']) . " {$this->devise})";
        }
        if ($c['ca_growth_pct'] <= -20) {
            $anomalies[] = "• Chute du CA de {$c['ca_growth_pct']}% vs semaine -1";
        }
        if ($c['marge_pct_var'] <= -5) {
            $anomalies[] = "• Marge en érosion de {$c['marge_pct_var']} pts vs mois -1";
        }
        if (!empty($c['rupture_imminente']) && $c['rupture_imminente'][0]['jours_restants'] <= 3) {
            $anomalies[] = "• Rupture imminente sur {$c['rupture_imminente'][0]['libelle']} (≤3 jours)";
        }
        if (empty($anomalies)) {
            return "Aucune anomalie significative détectée sur les indicateurs actuels. Tout est sous contrôle. ✅";
        }
        return "🔍 Anomalies détectées :\n\n" . implode("\n", $anomalies) . "\n\nJe vous conseille d'investiguer les points ci-dessus.";
    }

    private function answerRecommendations($c) {
        $reco = [];
        if (!empty($c['rupture_imminente'])) {
            $reco[] = "• 📦 Commander urgent : {$c['rupture_imminente'][0]['libelle']}";
        }
        if ($c['creances_total'] > 0 && $c['nb_impayees'] >= 2) {
            $reco[] = "• 📞 Relancer {$c['nb_impayees']} clients pour " . $this->fmt($c['creances_total']) . " {$this->devise} d'impayés";
        }
        if ($c['marge_pct'] < 15) {
            $reco[] = "• 💰 Revoir les prix d'achat — marge actuelle trop faible ({$c['marge_pct']}%)";
        }
        if ($c['ca_growth_pct'] < 0) {
            $reco[] = "• 📊 Lancer une promotion sur les best-sellers — CA en baisse";
        }
        if (empty($c['top_produit'])) {
            $reco[] = "• 🛒 Aucune vente récente : enregistrer les transactions au fil de l'eau";
        }
        if (empty($reco)) {
            return "Votre activité est bien tenue — pas d'action critique. Continuez à enregistrer ventes et dépenses pour des indicateurs fiables.";
        }
        return "📋 Actions recommandées (par priorité) :\n\n" . implode("\n", $reco);
    }

    private function answerOverview($c) {
        return "📊 Récap de {$this->entreprise} :\n\n"
            . "• CA total : " . $this->fmt($c['ca_total']) . " {$this->devise}\n"
            . "• Marge : {$c['marge_pct']}% du CA\n"
            . "• Créances : " . $this->fmt($c['creances_total']) . " {$this->devise} ({$c['nb_impayees']} factures)\n"
            . "• Croissance semaine : " . ($c['ca_growth_pct'] >= 0 ? '+' : '') . "{$c['ca_growth_pct']}%\n\n"
            . "Posez-moi une question précise : CA, stocks, clients, marges, anomalies, recommandations…";
    }

    /* ---------- Utils ---------- */
    private function matchAny($q, $words) {
        foreach ($words as $w) {
            if (mb_stripos($q, $w) !== false) return true;
        }
        return false;
    }
    private function fmt($n) { return number_format((float)$n, 0, ',', ' '); }

    /* ============================================================
       TODO — Vraie API (Claude / OpenAI)
       Décommentez et adaptez quand vous avez la clé.
       ============================================================ */
    /*
    private function callRealAPI($question, $context) {
        $apiKey = getenv('CLAUDE_API_KEY') ?: '';
        if (!$apiKey) return null;

        $payload = [
            'model' => 'claude-haiku-4-5-20251001',
            'max_tokens' => 1024,
            'system' => "Tu es l'assistant IA d'une PME de gestion commerciale. Réponds en français, concis, data-driven. Contexte business : " . json_encode($context, JSON_UNESCAPED_UNICODE),
            'messages' => [['role' => 'user', 'content' => $question]],
        ];
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        $data = json_decode($res, true);
        return $data['content'][0]['text'] ?? null;
    }
    */
}

} // end class_exists guard
