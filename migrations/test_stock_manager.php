<?php
/**
 * Tests fonctionnels du StockManager.
 * Vérifie : entrée, recalcul CUMP, sortie FIFO, sortie CUMP, valorisations, alertes.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/stock_manager.php';

echo "=== TESTS StockManager ===\n\n";

$sm = stock();
$pass = 0; $fail = 0;
$assert = function($cond, $msg) use (&$pass, &$fail) {
    if ($cond) { echo " ✓ $msg\n"; $pass++; }
    else       { echo " ✗ $msg\n"; $fail++; }
};

/* === Cleanup : isole le test sur un produit de test === */
$pdo->exec("DELETE FROM mouvement_stock WHERE motif LIKE 'TEST%'");
$pdo->exec("DELETE FROM lot_stock WHERE numLot LIKE 'TEST%'");
$pdo->exec("DELETE FROM produits WHERE libelleProd = '_TEST_PRODUCT_'");

$pdo->exec("INSERT INTO produits (libelleProd, qteStok, prixDentre, cump, prixDeVente, margeBenificiaire, seuilAlerte)
            VALUES ('_TEST_PRODUCT_', 0, 0, 0, 200, 200, 5)");
$idProd = (int)$pdo->lastInsertId();
echo "Produit de test créé : #$idProd\n\n";

/* --- TEST 1 : Entrée initiale --- */
echo "--- Test 1 : Entrée de 10 unités à 100 FCFA ---\n";
$sm->entree($idProd, 10, 100, null, 'TEST-LOT-1', null, null, 'TEST entrée 1');
$p = $pdo->query("SELECT qteStok, cump FROM produits WHERE idProduit = $idProd")->fetch();
$assert((int)$p['qteStok'] === 10, "qteStok = 10 (a {$p['qteStok']})");
$assert((float)$p['cump'] === 100.0, "CUMP = 100 (a {$p['cump']})");

/* --- TEST 2 : 2e entrée → recalcul CUMP --- */
echo "\n--- Test 2 : Entrée de 5 unités à 120 FCFA → CUMP attendu 106.67 ---\n";
$sm->entree($idProd, 5, 120, null, 'TEST-LOT-2', null, null, 'TEST entrée 2');
$p = $pdo->query("SELECT qteStok, cump FROM produits WHERE idProduit = $idProd")->fetch();
$cumpAttendu = round((10 * 100 + 5 * 120) / 15, 2);
$assert((int)$p['qteStok'] === 15, "qteStok = 15 (a {$p['qteStok']})");
$assert(abs((float)$p['cump'] - $cumpAttendu) < 0.01, "CUMP = $cumpAttendu (a {$p['cump']})");

/* --- TEST 3 : Sortie FIFO de 12 unités --- */
echo "\n--- Test 3 : Mode FIFO, sortie de 12 unités → coût attendu 10×100 + 2×120 = 1240 ---\n";
$sm->setParam('stock_methode', 'FIFO');
$coutFifo = $sm->sortie($idProd, 12, null, null, 'TEST sortie FIFO');
$assert(abs($coutFifo - 1240) < 0.01, "Coût FIFO = 1240 (a $coutFifo)");
$assert($sm->getStockTotal($idProd) === 3, "Stock total = 3 (a " . $sm->getStockTotal($idProd) . ")");
$lots = $pdo->query("SELECT numLot, qteRestante FROM lot_stock WHERE idProduit=$idProd ORDER BY idLot")->fetchAll();
$assert($lots[0]['qteRestante'] == 0, "Lot 1 épuisé (reste {$lots[0]['qteRestante']})");
$assert($lots[1]['qteRestante'] == 3, "Lot 2 à 3 unités (reste {$lots[1]['qteRestante']})");

/* --- TEST 4 : Nouvelle entrée puis sortie CUMP ---
   CUMP avant : 106.67 (3 unités résiduelles).
   CUMP est une moyenne mobile : (3 × 106.67 + 10 × 150) / 13 = 140.00 — il ne se "souvient" pas
   que les 3 unités valaient en réalité 120 FCFA chacune (ça c'est l'info FIFO, indépendante).
*/
echo "\n--- Test 4 : Entrée 10 à 150 + bascule CUMP + sortie 5 ---\n";
$sm->entree($idProd, 10, 150, null, 'TEST-LOT-3', null, null, 'TEST entrée 3');
$p = $pdo->query("SELECT qteStok, cump FROM produits WHERE idProduit = $idProd")->fetch();
$cumpAttendu = round((3 * 106.67 + 10 * 150) / 13, 2);
$assert(abs((float)$p['cump'] - $cumpAttendu) < 0.05, "CUMP après mix = $cumpAttendu (a {$p['cump']})");

$sm->setParam('stock_methode', 'CUMP');
$coutCump = $sm->sortie($idProd, 5, null, null, 'TEST sortie CUMP');
$coutAttendu = round(5 * $cumpAttendu, 2);
$assert(abs($coutCump - $coutAttendu) < 1.0, "Coût CUMP ≈ $coutAttendu (a $coutCump)");
$assert($sm->getStockTotal($idProd) === 8, "Stock après sortie CUMP = 8 (a " . $sm->getStockTotal($idProd) . ")");

/* --- TEST 5 : Valorisations parallèles --- */
echo "\n--- Test 5 : Valorisations FIFO vs CUMP du produit test ---\n";
$valFifo = $sm->valorisationFifo($idProd);
$valCump = $sm->valorisationCump($idProd);
echo " Valorisation FIFO = $valFifo FCFA\n";
echo " Valorisation CUMP = $valCump FCFA\n";
$assert($valFifo > 0, "Valorisation FIFO > 0");
$assert($valCump > 0, "Valorisation CUMP > 0");

/* --- TEST 6 : Stock insuffisant --- */
echo "\n--- Test 6 : Tentative de sortie supérieure au stock ---\n";
try {
    $sm->sortie($idProd, 9999, null, null, 'TEST overflow');
    $assert(false, "Devrait lever RuntimeException");
} catch (RuntimeException $e) {
    $assert(true, "RuntimeException levée : " . $e->getMessage());
}

/* --- TEST 7 : Ajustement positif --- */
echo "\n--- Test 7 : Ajustement +3 ---\n";
$stockAvant = $sm->getStockTotal($idProd);
$sm->ajustement($idProd, 3, 'TEST ajust+', null);
$assert($sm->getStockTotal($idProd) === $stockAvant + 3, "Stock après +3 (a " . $sm->getStockTotal($idProd) . ")");

/* --- TEST 8 : Ajustement négatif --- */
echo "\n--- Test 8 : Ajustement -2 ---\n";
$stockAvant = $sm->getStockTotal($idProd);
$sm->ajustement($idProd, -2, 'TEST ajust-', null);
$assert($sm->getStockTotal($idProd) === $stockAvant - 2, "Stock après -2 (a " . $sm->getStockTotal($idProd) . ")");

/* --- TEST 9 : Alertes --- */
echo "\n--- Test 9 : Méthode + paramètres ---\n";
$assert(in_array($sm->getMethode(), ['FIFO','CUMP'], true), "getMethode() retourne FIFO ou CUMP : " . $sm->getMethode());
$assert((int)$sm->getParam('stock_seuil_default', 5) > 0, "seuil_default > 0");

/* === Cleanup === */
$pdo->exec("DELETE FROM mouvement_stock WHERE idProduit = $idProd");
$pdo->exec("DELETE FROM lot_stock WHERE idProduit = $idProd");
$pdo->exec("DELETE FROM produits WHERE idProduit = $idProd");
$sm->setParam('stock_methode', 'FIFO'); // remet le défaut

echo "\n=================================\n";
echo " RÉSULTAT : $pass succès / $fail échecs\n";
echo "=================================\n";
exit($fail > 0 ? 1 : 0);
