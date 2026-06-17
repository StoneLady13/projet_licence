<?php
/**
 * Exécute la migration "stock avancé" de manière idempotente.
 * À lancer une seule fois : http://localhost/web/migrations/run_migration.php
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-family:Consolas,Menlo,monospace;background:#0f172a;color:#e2e8f0;padding:24px;min-height:100vh;line-height:1.6;'>";

function step($label, callable $fn) {
    global $pdo;
    echo "\n<span style='color:#94a3b8;'>▸</span> <b>$label</b>\n";
    try {
        $fn($pdo);
        echo "  <span style='color:#22c55e;'>✓ OK</span>\n";
    } catch (Throwable $e) {
        echo "  <span style='color:#ef4444;'>✗ " . htmlspecialchars($e->getMessage()) . "</span>\n";
    }
}

function columnExists(PDO $pdo, $table, $col) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns
                       WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
    $s->execute([$table, $col]);
    return (int)$s->fetchColumn() > 0;
}

echo "<h2 style='color:#38bdf8;margin:0 0 16px 0;'>Migration : Gestion avancée du stock (FIFO/CUMP)</h2>";
echo "<span style='color:#64748b;'>Base : bd_gestioncommercial</span>\n";

/* 0. Conversion MyISAM → InnoDB pour permettre les FK */
step("Conversion produits & user vers InnoDB (requis pour FK)", function($pdo) {
    $engines = [];
    foreach ($pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                         WHERE TABLE_SCHEMA = DATABASE()
                           AND TABLE_NAME IN ('produits','user')") as $r) {
        $engines[$r['TABLE_NAME']] = $r['ENGINE'];
    }
    $converted = [];
    foreach (['produits', 'user'] as $t) {
        if (($engines[$t] ?? '') !== 'InnoDB') {
            $pdo->exec("ALTER TABLE $t ENGINE=InnoDB");
            $converted[] = $t;
        }
    }
    echo $converted ? "  (converties : " . implode(', ', $converted) . ")" : "  (déjà InnoDB)";
});

/* 1. fournisseur */
step("Création table 'fournisseur'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS fournisseur (
        idFournisseur     INT NOT NULL AUTO_INCREMENT,
        nomFournisseur    VARCHAR(254) NOT NULL,
        telephone         VARCHAR(40),
        email             VARCHAR(180),
        adresse           VARCHAR(254),
        dateCreation      DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (idFournisseur),
        INDEX idx_fournisseur_nom (nomFournisseur(191))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

/* 2. parametres_app */
step("Création table 'parametres_app'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS parametres_app (
        cle               VARCHAR(80) NOT NULL,
        valeur            VARCHAR(254),
        description       VARCHAR(254),
        dateMaj           DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (cle)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

step("Insertion des paramètres par défaut", function($pdo) {
    $defaults = [
        ['stock_methode', 'FIFO', 'Méthode de valorisation des sorties : FIFO ou CUMP'],
        ['stock_seuil_default', '5', 'Seuil d\'alerte stock faible par défaut'],
        ['stock_jours_peremption', '30', 'Jours avant péremption pour alerte'],
        ['stock_jours_dormant', '60', 'Jours sans vente pour produit dormant'],
    ];
    $s = $pdo->prepare("INSERT INTO parametres_app (cle, valeur, description)
                       VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE description = VALUES(description)");
    foreach ($defaults as $d) $s->execute($d);
});

/* 3. lot_stock */
step("Création table 'lot_stock'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS lot_stock (
        idLot             INT NOT NULL AUTO_INCREMENT,
        idProduit         INT NOT NULL,
        idFournisseur     INT NULL,
        numLot            VARCHAR(80),
        dateEntree        DATETIME DEFAULT CURRENT_TIMESTAMP,
        datePeremption    DATE NULL,
        qteEntree         INT NOT NULL,
        qteRestante       INT NOT NULL,
        prixUnitaire      DECIMAL(15,2) NOT NULL DEFAULT 0,
        PRIMARY KEY (idLot),
        INDEX idx_lot_produit (idProduit),
        INDEX idx_lot_date (dateEntree),
        INDEX idx_lot_fifo (idProduit, qteRestante, dateEntree),
        CONSTRAINT FK_lot_produit FOREIGN KEY (idProduit) REFERENCES produits (idProduit) ON DELETE CASCADE,
        CONSTRAINT FK_lot_fournisseur FOREIGN KEY (idFournisseur) REFERENCES fournisseur (idFournisseur) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

/* 4. mouvement_stock */
step("Création table 'mouvement_stock'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS mouvement_stock (
        idMouvement       INT NOT NULL AUTO_INCREMENT,
        idProduit         INT NOT NULL,
        idLot             INT NULL,
        idVente           INT NULL,
        idUtilisateur     INT NULL,
        type              ENUM('entree','sortie','ajustement') NOT NULL,
        quantite          INT NOT NULL,
        prixUnitaire      DECIMAL(15,2) NOT NULL DEFAULT 0,
        valeurTotale      DECIMAL(15,2) NOT NULL DEFAULT 0,
        motif             VARCHAR(254),
        dateMouvement     DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (idMouvement),
        INDEX idx_mvt_produit (idProduit),
        INDEX idx_mvt_date (dateMouvement),
        INDEX idx_mvt_type (type),
        CONSTRAINT FK_mvt_produit FOREIGN KEY (idProduit) REFERENCES produits (idProduit) ON DELETE CASCADE,
        CONSTRAINT FK_mvt_lot     FOREIGN KEY (idLot)     REFERENCES lot_stock (idLot)    ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

/* 5. colonnes additionnelles dans produits */
step("Ajout colonne produits.cump", function($pdo) {
    if (!columnExists($pdo, 'produits', 'cump')) {
        $pdo->exec("ALTER TABLE produits ADD COLUMN cump DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER prixDentre");
    } else { echo "  (déjà présente)"; }
});
step("Ajout colonne produits.seuilAlerte", function($pdo) {
    if (!columnExists($pdo, 'produits', 'seuilAlerte')) {
        $pdo->exec("ALTER TABLE produits ADD COLUMN seuilAlerte INT NOT NULL DEFAULT 5 AFTER margeBenificiaire");
    } else { echo "  (déjà présente)"; }
});
step("Ajout colonne produits.dateDerniereSortie", function($pdo) {
    if (!columnExists($pdo, 'produits', 'dateDerniereSortie')) {
        $pdo->exec("ALTER TABLE produits ADD COLUMN dateDerniereSortie DATETIME NULL AFTER seuilAlerte");
    } else { echo "  (déjà présente)"; }
});

/* 6. migration des stocks existants en lot initial */
step("Migration des stocks existants → lots initiaux", function($pdo) {
    $n = $pdo->exec("
        INSERT INTO lot_stock (idProduit, idFournisseur, numLot, dateEntree, datePeremption, qteEntree, qteRestante, prixUnitaire)
        SELECT p.idProduit, NULL, CONCAT('LOT-INIT-', p.idProduit), NOW(), p.dateExp,
               p.qteStok, p.qteStok, COALESCE(p.prixDentre, 0)
        FROM produits p
        WHERE p.qteStok > 0
          AND NOT EXISTS (SELECT 1 FROM lot_stock l WHERE l.idProduit = p.idProduit AND l.numLot LIKE 'LOT-INIT-%')
    ");
    echo "  ($n lot(s) créé(s))";
});

step("Création des mouvements correspondants", function($pdo) {
    $n = $pdo->exec("
        INSERT INTO mouvement_stock (idProduit, idLot, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
        SELECT l.idProduit, l.idLot, 'entree', l.qteEntree, l.prixUnitaire,
               l.qteEntree * l.prixUnitaire, 'Migration : stock initial', l.dateEntree
        FROM lot_stock l
        WHERE l.numLot LIKE 'LOT-INIT-%'
          AND NOT EXISTS (
              SELECT 1 FROM mouvement_stock m WHERE m.idLot = l.idLot AND m.type = 'entree'
          )
    ");
    echo "  ($n mouvement(s) créé(s))";
});

step("Initialisation du CUMP", function($pdo) {
    $n = $pdo->exec("UPDATE produits SET cump = COALESCE(prixDentre, 0) WHERE cump = 0");
    echo "  ($n produit(s) initialisé(s))";
});

echo "\n\n<span style='color:#22c55e;font-size:18px;'>✓ Migration terminée.</span>\n";
echo "<a href='../accueil.php?page=stocks_dash' style='color:#38bdf8;display:inline-block;margin-top:16px;'>→ Aller au tableau de bord stock</a>";
echo "</pre>";
