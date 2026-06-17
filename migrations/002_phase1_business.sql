/* ============================================================ */
/*  Migration Phase 1 : Cœur business                            */
/*  - Table client                                               */
/*  - Lignes de vente (ligne_vente)                              */
/*  - Enrichissement table vente (facture, remise, TVA, etc.)    */
/*  - Paramètres entreprise (parametres_app)                     */
/*  Date : 2026-06-15                                            */
/* ============================================================ */

USE bd_gestioncommercial;

/* ---------------------------------------------------------- */
/* 1. Table CLIENT                                            */
/* ---------------------------------------------------------- */
CREATE TABLE IF NOT EXISTS client (
    idClient        INT NOT NULL AUTO_INCREMENT,
    nomClient       VARCHAR(180) NOT NULL,
    telephone       VARCHAR(40),
    email           VARCHAR(180),
    adresse         VARCHAR(254),
    typeClient      ENUM('particulier','entreprise') DEFAULT 'particulier',
    ninea           VARCHAR(40),
    rc              VARCHAR(40),
    notes           TEXT,
    dateCreation    DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idClient),
    INDEX idx_client_nom (nomClient(150)),
    INDEX idx_client_tel (telephone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* ---------------------------------------------------------- */
/* 2. Enrichissement table VENTE                              */
/*    Ajout : numFacture, idClient, totaux, remise, TVA,      */
/*    acompte, mode de paiement, statut, marge réelle         */
/* ---------------------------------------------------------- */
ALTER TABLE vente ADD COLUMN numFacture     VARCHAR(40) NULL AFTER idVente;
ALTER TABLE vente ADD COLUMN idClient       INT NULL AFTER idUtilisateur;
ALTER TABLE vente ADD COLUMN sousTotal      DECIMAL(15,2) DEFAULT 0 AFTER montantVente;
ALTER TABLE vente ADD COLUMN remise         DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN tauxRemise     DECIMAL(5,2)  DEFAULT 0;
ALTER TABLE vente ADD COLUMN totalHT        DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN tauxTva        DECIMAL(5,2)  DEFAULT 0;
ALTER TABLE vente ADD COLUMN montantTva     DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN totalTTC       DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN acompte        DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN resteAPayer    DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN modePaiement   ENUM('especes','mobile_money','virement','cheque','credit') DEFAULT 'especes';
ALTER TABLE vente ADD COLUMN statut         ENUM('payee','partiellement_payee','impayee','annulee') DEFAULT 'payee';
ALTER TABLE vente ADD COLUMN coutTotal      DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN margeReelle    DECIMAL(15,2) DEFAULT 0;
ALTER TABLE vente ADD COLUMN observations   TEXT;

/* ---------------------------------------------------------- */
/* 3. Table LIGNE_VENTE                                        */
/*    Une ligne par produit vendu dans une vente.              */
/* ---------------------------------------------------------- */
CREATE TABLE IF NOT EXISTS ligne_vente (
    idLigne         INT NOT NULL AUTO_INCREMENT,
    idVente         INT NOT NULL,
    idProduit       INT NOT NULL,
    libelleProduit  VARCHAR(254) NOT NULL,
    quantite        INT NOT NULL,
    prixUnitaire    DECIMAL(15,2) NOT NULL,
    coutUnitaire    DECIMAL(15,2) DEFAULT 0,
    montantLigne    DECIMAL(15,2) NOT NULL,
    coutLigne       DECIMAL(15,2) DEFAULT 0,
    PRIMARY KEY (idLigne),
    INDEX idx_ligne_vente (idVente),
    INDEX idx_ligne_produit (idProduit),
    CONSTRAINT FK_ligne_vente   FOREIGN KEY (idVente)   REFERENCES vente(idVente)     ON DELETE CASCADE,
    CONSTRAINT FK_ligne_produit FOREIGN KEY (idProduit) REFERENCES produits(idProduit) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

/* ---------------------------------------------------------- */
/* 4. Paramètres entreprise + facture                          */
/* ---------------------------------------------------------- */
INSERT INTO parametres_app (cle, valeur, description) VALUES
    ('entreprise_nom',        'GEEK APPLI',  'Nom commercial affiché sur les factures'),
    ('entreprise_slogan',     '',            'Slogan / accroche'),
    ('entreprise_adresse',    '',            'Adresse postale'),
    ('entreprise_telephone',  '',            'Téléphone'),
    ('entreprise_email',      '',            'Email contact'),
    ('entreprise_site',       '',            'Site web'),
    ('entreprise_ninea',      '',            'NINEA (Sénégal)'),
    ('entreprise_rc',         '',            'Registre du commerce'),
    ('entreprise_devise',     'FCFA',        'Devise affichée'),
    ('entreprise_logo',       '',            'Chemin du logo (relatif à la racine web)'),
    ('vente_tva_taux',        '0',           'Taux de TVA en % appliqué aux ventes (0 = pas de TVA)'),
    ('vente_prefix_facture',  'FAC',         'Préfixe numéro de facture'),
    ('facture_mention_legale','',            'Mention légale en pied de facture (TVA, conditions...)')
ON DUPLICATE KEY UPDATE description = VALUES(description);
