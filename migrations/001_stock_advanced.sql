/* ============================================================ */
/*  Migration : Gestion avancée du stock (FIFO / CUMP)           */
/*  Date     : 2026-06-03                                        */
/*  Base     : bd_gestioncommercial                              */
/* ============================================================ */

USE bd_gestioncommercial;

/* ------------------------------------------------------------ */
/* 1. Table FOURNISSEUR                                          */
/* ------------------------------------------------------------ */
CREATE TABLE IF NOT EXISTS fournisseur (
    idFournisseur     INT NOT NULL AUTO_INCREMENT,
    nomFournisseur    VARCHAR(254) NOT NULL,
    telephone         VARCHAR(40),
    email             VARCHAR(180),
    adresse           VARCHAR(254),
    dateCreation      DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idFournisseur),
    INDEX idx_fournisseur_nom (nomFournisseur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* ------------------------------------------------------------ */
/* 2. Paramètres globaux de l'application                        */
/* ------------------------------------------------------------ */
CREATE TABLE IF NOT EXISTS parametres_app (
    cle               VARCHAR(80) NOT NULL,
    valeur            VARCHAR(254),
    description       VARCHAR(254),
    dateMaj           DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (cle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO parametres_app (cle, valeur, description) VALUES
    ('stock_methode',       'FIFO', 'Méthode de valorisation des sorties : FIFO ou CUMP'),
    ('stock_seuil_default', '5',    'Seuil d''alerte stock faible par défaut'),
    ('stock_jours_peremption', '30','Nombre de jours avant péremption pour déclencher une alerte'),
    ('stock_jours_dormant',  '60', 'Nombre de jours sans vente pour qu''un produit soit considéré dormant')
ON DUPLICATE KEY UPDATE description = VALUES(description);

/* ------------------------------------------------------------ */
/* 3. Lots de stock (utilisés en FIFO et CUMP)                   */
/* ------------------------------------------------------------ */
CREATE TABLE IF NOT EXISTS lot_stock (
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
    CONSTRAINT FK_lot_produit     FOREIGN KEY (idProduit)     REFERENCES produits (idProduit)     ON DELETE CASCADE,
    CONSTRAINT FK_lot_fournisseur FOREIGN KEY (idFournisseur) REFERENCES fournisseur (idFournisseur) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* ------------------------------------------------------------ */
/* 4. Mouvements de stock (journal entrées / sorties / ajust.)   */
/* ------------------------------------------------------------ */
CREATE TABLE IF NOT EXISTS mouvement_stock (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* ------------------------------------------------------------ */
/* 5. Enrichissement de la table PRODUITS                        */
/* ------------------------------------------------------------ */
/* Note : on n'utilise pas IF NOT EXISTS dans ALTER (MySQL <8)   */
/* Les ALTER peuvent échouer si la colonne existe déjà : ignore. */

ALTER TABLE produits ADD COLUMN cump          DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER prixDentre;
ALTER TABLE produits ADD COLUMN seuilAlerte   INT NOT NULL DEFAULT 5 AFTER margeBenificiaire;
ALTER TABLE produits ADD COLUMN dateDerniereSortie DATETIME NULL AFTER seuilAlerte;

/* ------------------------------------------------------------ */
/* 6. Migration : créer un lot initial pour chaque produit       */
/*    existant qui a du stock                                    */
/* ------------------------------------------------------------ */
INSERT INTO lot_stock (idProduit, idFournisseur, numLot, dateEntree, datePeremption, qteEntree, qteRestante, prixUnitaire)
SELECT
    p.idProduit,
    NULL                                          AS idFournisseur,
    CONCAT('LOT-INIT-', p.idProduit)              AS numLot,
    NOW()                                         AS dateEntree,
    p.dateExp                                     AS datePeremption,
    p.qteStok                                     AS qteEntree,
    p.qteStok                                     AS qteRestante,
    COALESCE(p.prixDentre, 0)                     AS prixUnitaire
FROM produits p
WHERE p.qteStok > 0
  AND NOT EXISTS (SELECT 1 FROM lot_stock l WHERE l.idProduit = p.idProduit);

/* Mouvement correspondant à l'entrée initiale */
INSERT INTO mouvement_stock (idProduit, idLot, type, quantite, prixUnitaire, valeurTotale, motif, dateMouvement)
SELECT
    l.idProduit, l.idLot, 'entree', l.qteEntree, l.prixUnitaire,
    l.qteEntree * l.prixUnitaire, 'Migration : stock initial', l.dateEntree
FROM lot_stock l
WHERE l.numLot LIKE 'LOT-INIT-%'
  AND NOT EXISTS (
      SELECT 1 FROM mouvement_stock m
      WHERE m.idLot = l.idLot AND m.type = 'entree'
  );

/* Initialiser le CUMP = prix d'entrée actuel pour chaque produit */
UPDATE produits SET cump = COALESCE(prixDentre, 0) WHERE cump = 0;
