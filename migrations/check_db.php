<?php
require_once __DIR__ . '/../config/database.php';

echo "=== TABLES dans bd_gestioncommercial ===\n";
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) echo " - $t\n";

echo "\n=== Structure produits ===\n";
foreach ($pdo->query("DESCRIBE produits") as $col) {
    echo sprintf(" %-25s %-25s %s\n", $col['Field'], $col['Type'], $col['Null']);
}

echo "\n=== Structure user ===\n";
foreach ($pdo->query("DESCRIBE user") as $col) {
    echo sprintf(" %-25s %-25s %s\n", $col['Field'], $col['Type'], $col['Null']);
}

echo "\n=== Structure vente ===\n";
foreach ($pdo->query("DESCRIBE vente") as $col) {
    echo sprintf(" %-25s %-25s %s\n", $col['Field'], $col['Type'], $col['Null']);
}

echo "\n=== Données produits (5 premières) ===\n";
foreach ($pdo->query("SELECT idProduit, libelleProd, qteStok, prixDentre, prixDeVente FROM produits LIMIT 5") as $r) {
    print_r($r);
}
