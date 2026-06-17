<?php
require_once __DIR__ . '/../config/database.php';

echo "=== Engine & charset ===\n";
foreach ($pdo->query("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME IN ('produits','fournisseur','user')") as $r) {
    echo sprintf(" %-15s %-10s %s\n", $r['TABLE_NAME'], $r['ENGINE'], $r['TABLE_COLLATION']);
}

echo "\n=== Types exacts ===\n";
foreach ($pdo->query("SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_SET_NAME
                     FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND ((TABLE_NAME='produits' AND COLUMN_NAME='idProduit')
                         OR (TABLE_NAME='fournisseur' AND COLUMN_NAME='idFournisseur')
                         OR (TABLE_NAME='user' AND COLUMN_NAME='idUtilisateur'))") as $r) {
    echo sprintf(" %-15s %-20s %-25s %s\n",
        $r['TABLE_NAME'], $r['COLUMN_NAME'], $r['COLUMN_TYPE'], $r['CHARACTER_SET_NAME'] ?: '(numeric)');
}

echo "\n=== Tentative isolée de création lot_stock SANS FK ===\n";
try {
    $pdo->exec("DROP TABLE IF EXISTS lot_stock_test");
    $pdo->exec("CREATE TABLE lot_stock_test (
        idLot INT NOT NULL AUTO_INCREMENT,
        idProduit INT NOT NULL,
        PRIMARY KEY (idLot)
    ) ENGINE=InnoDB");
    echo " Sans FK : OK\n";

    $pdo->exec("ALTER TABLE lot_stock_test
                ADD CONSTRAINT FK_test FOREIGN KEY (idProduit) REFERENCES produits (idProduit) ON DELETE CASCADE");
    echo " Avec FK vers produits : OK\n";
} catch (Throwable $e) {
    echo " ÉCHEC : " . $e->getMessage() . "\n";
    echo "\n Détails MySQL :\n";
    foreach ($pdo->query("SHOW ENGINE INNODB STATUS") as $r) {
        $status = $r['Status'];
        if (preg_match('/LATEST FOREIGN KEY ERROR\s*-+\s*(.*?)(?:\n\n|\n-+)/s', $status, $m)) {
            echo $m[1] . "\n";
        }
    }
}

$pdo->exec("DROP TABLE IF EXISTS lot_stock_test");
