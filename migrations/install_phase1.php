<?php
/**
 * Migration Phase 1 — Coeur business
 * A lancer une seule fois via http://localhost/web/migrations/install_phase1.php
 * Idempotent : peut etre relancee sans risque.
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/html; charset=utf-8');
echo "<pre style='font-family:Consolas,Menlo,monospace;background:#0f172a;color:#e2e8f0;padding:24px;min-height:100vh;line-height:1.6;'>";

function step($label, callable $fn) {
    global $pdo;
    echo "\n<span style='color:#94a3b8;'>></span> <b>" . htmlspecialchars($label) . "</b>\n";
    try {
        $fn($pdo);
        echo "  <span style='color:#22c55e;'>OK</span>\n";
    } catch (Throwable $e) {
        echo "  <span style='color:#ef4444;'>X " . htmlspecialchars($e->getMessage()) . "</span>\n";
    }
}

function colExists(PDO $pdo, $table, $col) {
    $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns
                       WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
    $s->execute([$table, $col]);
    return (int)$s->fetchColumn() > 0;
}

function addCol(PDO $pdo, $table, $col, $ddl) {
    if (!colExists($pdo, $table, $col)) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $ddl");
        echo "  (colonne ajoutee)";
    } else {
        echo "  (deja presente)";
    }
}

echo "<h2 style='color:#38bdf8;margin:0 0 16px 0;'>Phase 1 : Clients, factures, ventes</h2>";

step("Conversion vente vers InnoDB", function($pdo) {
    $eng = $pdo->query("SELECT ENGINE FROM information_schema.TABLES
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vente'")->fetchColumn();
    if ($eng !== 'InnoDB') { $pdo->exec("ALTER TABLE vente ENGINE=InnoDB"); echo "  (convertie)"; }
    else echo "  (deja InnoDB)";
});

step("Detection ancien schema 'client'", function($pdo) {
    $old = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns
                             WHERE table_schema = DATABASE() AND table_name = 'client'
                             AND column_name = 'idVente'")->fetchColumn();
    $new = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns
                             WHERE table_schema = DATABASE() AND table_name = 'client'
                             AND column_name = 'dateCreation'")->fetchColumn();
    if ($old && !$new) {
        $nb = (int)$pdo->query("SELECT COUNT(*) FROM client")->fetchColumn();
        if ($nb > 0) throw new RuntimeException("Ancien schema 'client' avec $nb lignes - migration manuelle requise.");
        $pdo->exec("DROP TABLE client");
        echo "  (ancien schema vide supprime)";
    } else if ($new) echo "  (nouveau schema deja present)";
    else echo "  (table absente, a creer)";
});

step("Creation table 'client'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS client (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

step("Ajout vente.numFacture",   function($pdo) { addCol($pdo, 'vente', 'numFacture',   "numFacture VARCHAR(40) NULL AFTER idVente"); });
step("Ajout vente.idClient",     function($pdo) { addCol($pdo, 'vente', 'idClient',     "idClient INT NULL AFTER idUtilisateur"); });
step("Ajout vente.sousTotal",    function($pdo) { addCol($pdo, 'vente', 'sousTotal',    "sousTotal DECIMAL(15,2) DEFAULT 0 AFTER montantVente"); });
step("Ajout vente.remise",       function($pdo) { addCol($pdo, 'vente', 'remise',       "remise DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.tauxRemise",   function($pdo) { addCol($pdo, 'vente', 'tauxRemise',   "tauxRemise DECIMAL(5,2) DEFAULT 0"); });
step("Ajout vente.totalHT",      function($pdo) { addCol($pdo, 'vente', 'totalHT',      "totalHT DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.tauxTva",      function($pdo) { addCol($pdo, 'vente', 'tauxTva',      "tauxTva DECIMAL(5,2) DEFAULT 0"); });
step("Ajout vente.montantTva",   function($pdo) { addCol($pdo, 'vente', 'montantTva',   "montantTva DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.totalTTC",     function($pdo) { addCol($pdo, 'vente', 'totalTTC',     "totalTTC DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.acompte",      function($pdo) { addCol($pdo, 'vente', 'acompte',      "acompte DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.resteAPayer",  function($pdo) { addCol($pdo, 'vente', 'resteAPayer',  "resteAPayer DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.modePaiement", function($pdo) { addCol($pdo, 'vente', 'modePaiement', "modePaiement ENUM('especes','mobile_money','virement','cheque','credit') DEFAULT 'especes'"); });
step("Ajout vente.statut",       function($pdo) { addCol($pdo, 'vente', 'statut',       "statut ENUM('payee','partiellement_payee','impayee','annulee') DEFAULT 'payee'"); });
step("Ajout vente.coutTotal",    function($pdo) { addCol($pdo, 'vente', 'coutTotal',    "coutTotal DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.margeReelle",  function($pdo) { addCol($pdo, 'vente', 'margeReelle',  "margeReelle DECIMAL(15,2) DEFAULT 0"); });
step("Ajout vente.observations", function($pdo) { addCol($pdo, 'vente', 'observations', "observations TEXT"); });

step("Creation table 'ligne_vente'", function($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS ligne_vente (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
});

step("Insertion parametres entreprise par defaut", function($pdo) {
    $defaults = [
        ['entreprise_nom',        'GEEK APPLI',  'Nom commercial affiche sur les factures'],
        ['entreprise_slogan',     '',            'Slogan / accroche'],
        ['entreprise_adresse',    '',            'Adresse postale'],
        ['entreprise_telephone',  '',            'Telephone'],
        ['entreprise_email',      '',            'Email contact'],
        ['entreprise_site',       '',            'Site web'],
        ['entreprise_ninea',      '',            'NINEA'],
        ['entreprise_rc',         '',            'Registre du commerce'],
        ['entreprise_devise',     'FCFA',        'Devise affichee'],
        ['entreprise_logo',       '',            'Chemin du logo'],
        ['vente_tva_taux',        '0',           'Taux de TVA en %'],
        ['vente_prefix_facture',  'FAC',         'Prefixe numero de facture'],
        ['facture_mention_legale','',            'Mention legale en pied de facture'],
    ];
    $s = $pdo->prepare("INSERT INTO parametres_app (cle, valeur, description)
                       VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE description = VALUES(description)");
    foreach ($defaults as $d) $s->execute($d);
    echo "  (" . count($defaults) . " cles)";
});

step("Backfill ventes existantes", function($pdo) {
    $n = $pdo->exec("UPDATE vente
                    SET totalTTC = montantVente, sousTotal = montantVente
                    WHERE (totalTTC IS NULL OR totalTTC = 0) AND montantVente > 0");
    $n2 = $pdo->exec("UPDATE vente SET statut = 'payee' WHERE statut IS NULL OR statut = ''");
    echo "  ($n totaux, $n2 statuts)";
});

step("Creation du dossier uploads/", function() {
    $dir = __DIR__ . '/../uploads';
    if (!is_dir($dir)) {
        if (mkdir($dir, 0755, true)) echo "  (cree)";
        else throw new RuntimeException("Impossible de creer le dossier $dir");
    } else echo "  (deja present)";
});

echo "\n\n<span style='color:#22c55e;font-size:18px;'>Migration Phase 1 terminee.</span>\n";
echo "<a href='../accueil.php?page=parametres_entreprise' style='color:#38bdf8;display:inline-block;margin-top:16px;'>=> Configurer les parametres entreprise</a>";
echo "</pre>";
