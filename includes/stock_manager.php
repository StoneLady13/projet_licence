<?php
/**
 * StockManager — Centralise la gestion FIFO / CUMP.
 *
 *   FIFO : à la sortie, on déstocke les lots les plus anciens.
 *   CUMP : à chaque entrée, on recalcule un coût unitaire moyen pondéré
 *            CUMP = (Valeur stock + Valeur entrée) / (Qté stock + Qté entrée)
 *
 * Les deux méthodes maintiennent les lots ET les mouvements, ce qui permet :
 *   - de basculer FIFO ↔ CUMP à n'importe quel moment,
 *   - de calculer les deux valorisations en parallèle pour comparaison.
 */
class StockManager
{
    private PDO $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    /* ===== Paramètres ===== */
    public function getParam(string $cle, $default = null) {
        $s = $this->pdo->prepare("SELECT valeur FROM parametres_app WHERE cle = ?");
        $s->execute([$cle]);
        $v = $s->fetchColumn();
        return $v === false ? $default : $v;
    }

    public function setParam(string $cle, $valeur): void {
        $this->pdo->prepare("INSERT INTO parametres_app (cle, valeur) VALUES (?, ?)
                            ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")
                  ->execute([$cle, (string)$valeur]);
    }

    public function getMethode(): string {
        $m = strtoupper((string)$this->getParam('stock_methode', 'FIFO'));
        return in_array($m, ['FIFO', 'CUMP'], true) ? $m : 'FIFO';
    }

    /* ===== Entrée de stock ===== */
    /**
     * Enregistre une entrée : crée un lot, un mouvement,
     * recalcule le CUMP et le stock total du produit.
     */
    public function entree(int $idProduit, int $qte, float $prixUnit,
                           ?int $idFournisseur = null, ?string $numLot = null,
                           ?string $datePeremption = null, ?int $idUtilisateur = null,
                           string $motif = 'Entrée de stock'): int
    {
        if ($qte <= 0) throw new InvalidArgumentException("Quantité doit être > 0");
        if ($prixUnit < 0) throw new InvalidArgumentException("Prix unitaire ne peut être négatif");

        $useTx = !$this->pdo->inTransaction();
        if ($useTx) $this->pdo->beginTransaction();
        try {
            $num = $numLot ?: ('LOT-' . date('YmdHis') . '-' . $idProduit);

            $s = $this->pdo->prepare("INSERT INTO lot_stock
                (idProduit, idFournisseur, numLot, dateEntree, datePeremption, qteEntree, qteRestante, prixUnitaire)
                VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)");
            $s->execute([$idProduit, $idFournisseur, $num, $datePeremption ?: null, $qte, $qte, $prixUnit]);
            $idLot = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare("INSERT INTO mouvement_stock
                (idProduit, idLot, idUtilisateur, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
                VALUES (?, ?, ?, 'entree', ?, ?, ?, ?, NOW())")
                ->execute([$idProduit, $idLot, $idUtilisateur, $qte, $prixUnit, $qte * $prixUnit, $motif]);

            $this->recalculerProduit($idProduit, $qte, $prixUnit, true);
            if ($useTx) $this->pdo->commit();
            return $idLot;
        } catch (Throwable $e) {
            if ($useTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /* ===== Sortie de stock ===== */
    /**
     * Sortie selon la méthode globale (FIFO ou CUMP).
     * Retourne le coût total de la sortie (utile pour calcul de marge réelle).
     */
    public function sortie(int $idProduit, int $qte, ?int $idVente = null,
                           ?int $idUtilisateur = null, string $motif = 'Vente'): float
    {
        if ($qte <= 0) throw new InvalidArgumentException("Quantité doit être > 0");
        $stock = $this->getStockTotal($idProduit);
        if ($qte > $stock) {
            throw new RuntimeException("Stock insuffisant ($stock disponible, $qte demandé)");
        }

        $methode = $this->getMethode();
        $useTx = !$this->pdo->inTransaction();
        if ($useTx) $this->pdo->beginTransaction();
        try {
            $coutTotal = $methode === 'FIFO'
                ? $this->sortieFifo($idProduit, $qte, $idVente, $idUtilisateur, $motif)
                : $this->sortieCump($idProduit, $qte, $idVente, $idUtilisateur, $motif);

            $this->pdo->prepare("UPDATE produits SET qteStok = qteStok - ?, dateDerniereSortie = NOW() WHERE idProduit = ?")
                      ->execute([$qte, $idProduit]);

            if ($useTx) $this->pdo->commit();
            return $coutTotal;
        } catch (Throwable $e) {
            if ($useTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Sortie FIFO : déstocke des lots les plus anciens, lot par lot. */
    private function sortieFifo(int $idProduit, int $qte, ?int $idVente, ?int $idUser, string $motif): float
    {
        $lots = $this->pdo->prepare("SELECT idLot, qteRestante, prixUnitaire FROM lot_stock
                                    WHERE idProduit = ? AND qteRestante > 0
                                    ORDER BY dateEntree ASC, idLot ASC");
        $lots->execute([$idProduit]);

        $restant = $qte;
        $coutTotal = 0.0;
        $stmtUpdLot = $this->pdo->prepare("UPDATE lot_stock SET qteRestante = qteRestante - ? WHERE idLot = ?");
        $stmtMvt = $this->pdo->prepare("INSERT INTO mouvement_stock
            (idProduit, idLot, idVente, idUtilisateur, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
            VALUES (?, ?, ?, ?, 'sortie', ?, ?, ?, ?, NOW())");

        foreach ($lots as $lot) {
            if ($restant <= 0) break;
            $prend = min($restant, (int)$lot['qteRestante']);
            $prix = (float)$lot['prixUnitaire'];
            $valeur = $prend * $prix;

            $stmtUpdLot->execute([$prend, $lot['idLot']]);
            $stmtMvt->execute([$idProduit, $lot['idLot'], $idVente, $idUser, $prend, $prix, $valeur, $motif]);

            $coutTotal += $valeur;
            $restant -= $prend;
        }
        return $coutTotal;
    }

    /** Sortie CUMP : décrémente proportionnellement les lots, prix = CUMP courant. */
    private function sortieCump(int $idProduit, int $qte, ?int $idVente, ?int $idUser, string $motif): float
    {
        $cump = (float)$this->pdo->query("SELECT cump FROM produits WHERE idProduit = " . (int)$idProduit)->fetchColumn();
        $coutTotal = $qte * $cump;

        /* On décrémente les lots dans l'ordre FIFO aussi (cohérence physique du stock) */
        $lots = $this->pdo->prepare("SELECT idLot, qteRestante FROM lot_stock
                                    WHERE idProduit = ? AND qteRestante > 0
                                    ORDER BY dateEntree ASC, idLot ASC");
        $lots->execute([$idProduit]);

        $restant = $qte;
        $stmtUpdLot = $this->pdo->prepare("UPDATE lot_stock SET qteRestante = qteRestante - ? WHERE idLot = ?");
        foreach ($lots as $lot) {
            if ($restant <= 0) break;
            $prend = min($restant, (int)$lot['qteRestante']);
            $stmtUpdLot->execute([$prend, $lot['idLot']]);
            $restant -= $prend;
        }

        /* Un seul mouvement de sortie agrégé au prix CUMP */
        $this->pdo->prepare("INSERT INTO mouvement_stock
            (idProduit, idVente, idUtilisateur, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
            VALUES (?, ?, ?, 'sortie', ?, ?, ?, ?, NOW())")
            ->execute([$idProduit, $idVente, $idUser, $qte, $cump, $coutTotal, $motif]);

        return $coutTotal;
    }

    /* ===== Ajustement (correction d'inventaire) ===== */
    public function ajustement(int $idProduit, int $delta, string $motif, ?int $idUser = null): void
    {
        if ($delta === 0) return;
        $useTx = !$this->pdo->inTransaction();
        if ($useTx) $this->pdo->beginTransaction();
        try {
            if ($delta > 0) {
                /* Ajout : crée un mini-lot au CUMP courant */
                $cump = (float)$this->pdo->query("SELECT cump FROM produits WHERE idProduit = " . (int)$idProduit)->fetchColumn();
                $this->pdo->prepare("INSERT INTO lot_stock
                    (idProduit, numLot, dateEntree, qteEntree, qteRestante, prixUnitaire)
                    VALUES (?, ?, NOW(), ?, ?, ?)")
                    ->execute([$idProduit, 'ADJ-' . date('YmdHis'), $delta, $delta, $cump]);
                $idLot = (int)$this->pdo->lastInsertId();

                $this->pdo->prepare("INSERT INTO mouvement_stock
                    (idProduit, idLot, idUtilisateur, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
                    VALUES (?, ?, ?, 'ajustement', ?, ?, ?, ?, NOW())")
                    ->execute([$idProduit, $idLot, $idUser, $delta, $cump, $delta * $cump, $motif]);

                $this->pdo->prepare("UPDATE produits SET qteStok = qteStok + ? WHERE idProduit = ?")
                          ->execute([$delta, $idProduit]);
            } else {
                /* Retrait : on déstocke FIFO mais on tag ajustement */
                $abs = abs($delta);
                $stock = $this->getStockTotal($idProduit);
                if ($abs > $stock) throw new RuntimeException("Ajustement supérieur au stock");

                $lots = $this->pdo->prepare("SELECT idLot, qteRestante, prixUnitaire FROM lot_stock
                                            WHERE idProduit = ? AND qteRestante > 0
                                            ORDER BY dateEntree ASC");
                $lots->execute([$idProduit]);
                $restant = $abs;
                foreach ($lots as $lot) {
                    if ($restant <= 0) break;
                    $prend = min($restant, (int)$lot['qteRestante']);
                    $this->pdo->prepare("UPDATE lot_stock SET qteRestante = qteRestante - ? WHERE idLot = ?")
                              ->execute([$prend, $lot['idLot']]);
                    $this->pdo->prepare("INSERT INTO mouvement_stock
                        (idProduit, idLot, idUtilisateur, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
                        VALUES (?, ?, ?, 'ajustement', ?, ?, ?, ?, NOW())")
                        ->execute([$idProduit, $lot['idLot'], $idUser, -$prend, $lot['prixUnitaire'],
                                  -$prend * $lot['prixUnitaire'], $motif]);
                    $restant -= $prend;
                }
                $this->pdo->prepare("UPDATE produits SET qteStok = qteStok - ? WHERE idProduit = ?")
                          ->execute([$abs, $idProduit]);
            }
            if ($useTx) $this->pdo->commit();
        } catch (Throwable $e) {
            if ($useTx && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /* ===== Recalcul CUMP + qteStok après entrée ===== */
    private function recalculerProduit(int $idProduit, int $qteEntree, float $prixEntree, bool $apresEntree): void
    {
        $p = $this->pdo->prepare("SELECT qteStok, cump FROM produits WHERE idProduit = ?");
        $p->execute([$idProduit]);
        $row = $p->fetch();
        $stockAvant = (int)$row['qteStok'];
        $cumpAvant = (float)$row['cump'];

        if ($apresEntree) {
            $valeurAvant = $stockAvant * $cumpAvant;
            $valeurEntree = $qteEntree * $prixEntree;
            $nouveauStock = $stockAvant + $qteEntree;
            $nouveauCump = $nouveauStock > 0
                ? round(($valeurAvant + $valeurEntree) / $nouveauStock, 2)
                : 0;
            $this->pdo->prepare("UPDATE produits SET qteStok = ?, cump = ?, prixDentre = ? WHERE idProduit = ?")
                      ->execute([$nouveauStock, $nouveauCump, $prixEntree, $idProduit]);
        }
    }

    /* ===== Lectures ===== */
    public function getStockTotal(int $idProduit): int {
        $s = $this->pdo->prepare("SELECT COALESCE(SUM(qteRestante),0) FROM lot_stock WHERE idProduit = ?");
        $s->execute([$idProduit]);
        return (int)$s->fetchColumn();
    }

    /** Valorisation FIFO : somme(qteRestante * prixUnitaire) sur tous les lots */
    public function valorisationFifo(?int $idProduit = null): float {
        $sql = "SELECT COALESCE(SUM(qteRestante * prixUnitaire), 0) FROM lot_stock WHERE qteRestante > 0";
        if ($idProduit) $sql .= " AND idProduit = " . (int)$idProduit;
        return (float)$this->pdo->query($sql)->fetchColumn();
    }

    /** Valorisation CUMP : somme(qteStok * cump) sur tous les produits */
    public function valorisationCump(?int $idProduit = null): float {
        $sql = "SELECT COALESCE(SUM(qteStok * cump), 0) FROM produits";
        if ($idProduit) $sql .= " WHERE idProduit = " . (int)$idProduit;
        return (float)$this->pdo->query($sql)->fetchColumn();
    }

    /* ===== Alertes intelligentes ===== */
    public function alertesStockFaible(): array {
        $s = $this->pdo->query("SELECT idProduit, libelleProd, qteStok, seuilAlerte, cump
                               FROM produits
                               WHERE qteStok <= seuilAlerte AND qteStok > 0
                               ORDER BY (qteStok / NULLIF(seuilAlerte,0)) ASC");
        return $s->fetchAll();
    }

    public function alertesRupture(): array {
        return $this->pdo->query("SELECT idProduit, libelleProd, qteStok, cump
                                 FROM produits WHERE qteStok <= 0
                                 ORDER BY libelleProd")->fetchAll();
    }

    public function alertesPeremption(): array {
        $jours = (int)$this->getParam('stock_jours_peremption', 30);
        $s = $this->pdo->prepare("SELECT l.*, p.libelleProd
                                 FROM lot_stock l JOIN produits p ON p.idProduit = l.idProduit
                                 WHERE l.qteRestante > 0 AND l.datePeremption IS NOT NULL
                                   AND l.datePeremption <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                                 ORDER BY l.datePeremption ASC");
        $s->execute([$jours]);
        return $s->fetchAll();
    }

    public function alertesDormants(): array {
        $jours = (int)$this->getParam('stock_jours_dormant', 60);
        $s = $this->pdo->prepare("SELECT idProduit, libelleProd, qteStok, cump, dateDerniereSortie
                                 FROM produits
                                 WHERE qteStok > 0
                                   AND (dateDerniereSortie IS NULL OR dateDerniereSortie < DATE_SUB(NOW(), INTERVAL ? DAY))
                                 ORDER BY dateDerniereSortie ASC");
        $s->execute([$jours]);
        return $s->fetchAll();
    }

    /* ===== Analyse de rotation ===== */
    /**
     * Calcule le taux de rotation sur une période :
     *   rotation = quantité sortie / stock moyen
     * Une rotation élevée = produit qui tourne vite.
     */
    public function rotationProduits(int $jours = 30): array {
        $s = $this->pdo->prepare("
            SELECT p.idProduit, p.libelleProd, p.qteStok, p.cump,
                   COALESCE(SUM(CASE WHEN m.type='sortie' THEN m.quantite ELSE 0 END), 0) AS qteSortie,
                   COALESCE(SUM(CASE WHEN m.type='sortie' THEN m.valeurTotale ELSE 0 END), 0) AS valeurSortie,
                   CASE WHEN p.qteStok > 0
                        THEN ROUND(COALESCE(SUM(CASE WHEN m.type='sortie' THEN m.quantite ELSE 0 END),0) / p.qteStok, 2)
                        ELSE 0 END AS tauxRotation
            FROM produits p
            LEFT JOIN mouvement_stock m
                   ON m.idProduit = p.idProduit
                  AND m.dateMouvement >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY p.idProduit
            ORDER BY tauxRotation DESC
        ");
        $s->execute([$jours]);
        return $s->fetchAll();
    }
}

/* Helper global pour les pages */
function stock(): StockManager {
    global $pdo;
    static $instance = null;
    if ($instance === null) $instance = new StockManager($pdo);
    return $instance;
}
