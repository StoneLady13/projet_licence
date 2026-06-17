<?php
session_start();
$_SESSION['user_id'] = 1;
chdir(__DIR__ . '/..');
require_once "config/database.php";
require_once "includes/stock_manager.php";

$pages = [
    'pages/stocks_dash.php',
    'pages/fournisseurs.php',
    'pages/stock_entrees.php',
    'pages/stock_mouvements.php',
    'pages/stock_parametres.php',
    'pages/produits.php',
];

$errors = [];
set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$errors) {
    if (!(error_reporting() & $errno)) return false;
    $errors[] = "$errstr @ " . basename($errfile) . ":$errline";
    return true;
});

echo "=== Rendu plein des pages ===\n";
foreach ($pages as $p) {
    $before = count($errors);
    ob_start();
    try { include $p; }
    catch (Throwable $e) { $errors[] = "[$p] " . $e->getMessage(); }
    $bytes = strlen(ob_get_clean());
    $after = count($errors);
    echo " " . ($after === $before ? "OK" : "KO") . " " . sprintf("%-32s", basename($p)) . " $bytes bytes\n";
}

echo "\n=== Action AJAX fetch ===\n";
foreach (['fournisseurs','stock_entrees','stock_mouvements','produits'] as $page) {
    $_GET = ['page'=>$page,'action'=>'fetch','search'=>''];
    $before = count($errors);
    ob_start();
    try { include "pages/$page.php"; }
    catch (Throwable $e) { $errors[] = "[$page fetch] " . $e->getMessage(); }
    $out = ob_get_clean();
    echo " " . (count($errors) === $before ? "OK" : "KO") . " " . sprintf("%-22s",$page) . " fetch -> " . strlen($out) . " bytes\n";
    $_GET = [];
}

echo "\n=== ADD fournisseur ===\n";
$_GET = ['page'=>'fournisseurs','action'=>'add'];
$_POST = ['nom'=>'_TEST_FOURN_','tel'=>'+221 123','email'=>'test@test.com'];
$before = count($errors);
ob_start();
try { include "pages/fournisseurs.php"; }
catch (Throwable $e) { $errors[] = "[add fourn] " . $e->getMessage(); }
$out = ob_get_clean();
echo " " . (count($errors)===$before?"OK":"KO") . " ADD fournisseur -> " . trim($out) . "\n";
$pdo->exec("DELETE FROM fournisseur WHERE nomFournisseur = '_TEST_FOURN_'");
$_GET = $_POST = [];

echo "\n=== ADD entree stock ===\n";
$idProd = (int)$pdo->query("SELECT idProduit FROM produits LIMIT 1")->fetchColumn();
$qteAvant = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit=$idProd")->fetchColumn();
$_GET = ['page'=>'stock_entrees','action'=>'add'];
$_POST = ['idProduit'=>$idProd,'qte'=>'5','prixUnit'=>'150','motif'=>'_TEST_ENTREE_'];
$before = count($errors);
ob_start();
try { include "pages/stock_entrees.php"; }
catch (Throwable $e) { $errors[] = "[add entree] " . $e->getMessage(); }
$out = ob_get_clean();
$qteApres = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit=$idProd")->fetchColumn();
echo " " . (count($errors)===$before?"OK":"KO") . " ADD entree -> " . trim($out) . "\n";
echo "   Stock avant=$qteAvant apres=$qteApres (delta=" . ($qteApres-$qteAvant) . " attendu +5)\n";
$idLot = (int)$pdo->query("SELECT idLot FROM lot_stock WHERE idProduit=$idProd ORDER BY idLot DESC LIMIT 1")->fetchColumn();
$pdo->exec("DELETE FROM mouvement_stock WHERE idLot = $idLot");
$pdo->exec("DELETE FROM lot_stock WHERE idLot = $idLot");
$pdo->exec("UPDATE produits SET qteStok = $qteAvant WHERE idProduit = $idProd");
$_GET = $_POST = [];

echo "\n=== SAVE parametres ===\n";
$_GET = ['page'=>'stock_parametres','action'=>'save'];
$_POST = ['methode'=>'CUMP','seuil'=>'7','jours_per'=>'20','jours_dormant'=>'45'];
$before = count($errors);
ob_start();
try { include "pages/stock_parametres.php"; }
catch (Throwable $e) { $errors[] = "[save params] " . $e->getMessage(); }
$out = ob_get_clean();
echo " " . (count($errors)===$before?"OK":"KO") . " SAVE -> " . trim($out) . "\n";
echo "   Methode active : " . stock()->getMethode() . " (attendu CUMP)\n";
echo "   Seuil : " . stock()->getParam('stock_seuil_default') . " (attendu 7)\n";
stock()->setParam('stock_methode','FIFO');
stock()->setParam('stock_seuil_default','5');
stock()->setParam('stock_jours_peremption','30');
stock()->setParam('stock_jours_dormant','60');
$_GET = $_POST = [];

echo "\n=== Erreurs ===\n";
if (empty($errors)) echo " Aucune erreur.\n";
else foreach ($errors as $e) echo " KO $e\n";

exit(empty($errors) ? 0 : 1);
