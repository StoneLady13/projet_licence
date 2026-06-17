<?php
/**
 * Test E2E Phase 1 — simulera l'enchaînement complet :
 *  1. Création d'un client via la logique de pages/clients.php
 *  2. Configuration des paramètres entreprise
 *  3. Création d'une vente avec 2 produits
 *  4. Vérification : stock décrémenté, marge calculée, ligne_vente créée
 *  5. Encaissement partiel puis solde
 *  6. Génération de la facture HTML
 *  7. Annulation : vérifier la restitution du stock
 *
 * À supprimer après les tests.
 */
session_start();
require_once "config/database.php";
require_once "includes/stock_manager.php";

// Couleurs ANSI désactivées (sortie HTML)
header('Content-Type: text/plain; charset=utf-8');

function ok($msg)   { echo "✓ $msg\n"; }
function fail($msg) { echo "✗ $msg\n"; }
function info($msg) { echo "ℹ $msg\n"; }
function section($title) { echo "\n=== $title ===\n"; }

// On simule un user admin connecté
$user = $pdo->query("SELECT idUtilisateur FROM user WHERE roles='admin' LIMIT 1")->fetch();
$_SESSION['user_id'] = $user['idUtilisateur'];
info("Session simulée : user_id = " . $_SESSION['user_id']);

/* ============================================================
   1. CRÉATION CLIENT
   ============================================================ */
section("1. Création d'un client");

$pdo->exec("DELETE FROM client WHERE telephone = '+221 77 999 0001'"); // nettoyage si re-run
$pdo->prepare("INSERT INTO client (nomClient, telephone, email, adresse, typeClient, ninea, rc, notes)
              VALUES (?, ?, ?, ?, 'entreprise', ?, ?, ?)")
    ->execute(['Société TEST SARL', '+221 77 999 0001', 'test@example.sn',
              '12 Rue de Test, Dakar', '12345-NINEA', 'RC-DKR-2026-001', 'Client de test E2E']);
$idClient = (int)$pdo->lastInsertId();
ok("Client créé : id=$idClient");

/* ============================================================
   2. PARAMÈTRES ENTREPRISE
   ============================================================ */
section("2. Configuration entreprise");

$params = [
    'entreprise_nom' => 'GEEK APPLI TEST',
    'entreprise_adresse' => '1 Avenue de la Test, Dakar',
    'entreprise_telephone' => '+221 33 999 0000',
    'entreprise_email' => 'contact@geekappli.test',
    'entreprise_ninea' => 'NINEA-TEST-001',
    'entreprise_rc' => 'RC-TEST-001',
    'entreprise_devise' => 'FCFA',
    'vente_tva_taux' => '18',
    'vente_prefix_facture' => 'FAC',
    'facture_mention_legale' => 'TVA 18% incluse. Conditions générales sur demande.',
];
$s = $pdo->prepare("INSERT INTO parametres_app (cle, valeur) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
foreach ($params as $k => $v) $s->execute([$k, $v]);
ok("Paramètres entreprise sauvés (TVA 18%, devise FCFA)");

/* ============================================================
   3. ÉTAT INITIAL DU STOCK
   ============================================================ */
section("3. État initial du stock");

$prods = $pdo->query("SELECT idProduit, libelleProd, qteStok, prixDeVente, cump FROM produits ORDER BY idProduit")->fetchAll();
foreach ($prods as $p) {
    info(sprintf("  #%d %s : stock=%d, pv=%s, cump=%s",
        $p['idProduit'], $p['libelleProd'], $p['qteStok'], $p['prixDeVente'], $p['cump']));
}

// On prend 2 produits avec du stock
$prodA = null; $prodB = null;
foreach ($prods as $p) {
    if ($p['qteStok'] >= 2 && !$prodA) $prodA = $p;
    elseif ($p['qteStok'] >= 3 && !$prodB) $prodB = $p;
}
if (!$prodA) { fail("Pas assez de stock pour tester"); exit; }
ok("Produit A choisi : #{$prodA['idProduit']} ({$prodA['libelleProd']}) stock={$prodA['qteStok']}");
if ($prodB) ok("Produit B choisi : #{$prodB['idProduit']} ({$prodB['libelleProd']}) stock={$prodB['qteStok']}");

$stockA_avant = (int)$prodA['qteStok'];
$stockB_avant = $prodB ? (int)$prodB['qteStok'] : 0;

/* ============================================================
   4. CRÉATION DE LA VENTE (logique de pages/vente.php)
   ============================================================ */
section("4. Création d'une vente (panier 2 produits)");

// Simule le panier
$lignes = [
    ['idProduit' => $prodA['idProduit'], 'quantite' => 2, 'prixUnitaire' => $prodA['prixDeVente']],
];
if ($prodB) $lignes[] = ['idProduit' => $prodB['idProduit'], 'quantite' => 3, 'prixUnitaire' => $prodB['prixDeVente']];

// Calculs (réplique de la logique vente.php)
$sousTotal = array_sum(array_map(fn($l) => $l['quantite'] * $l['prixUnitaire'], $lignes));
$tauxRemise = 5; // remise 5%
$remise = $sousTotal * 0.05;
$totalHT = $sousTotal - $remise;
$tauxTva = 18.0;
$montantTva = $totalHT * 0.18;
$totalTTC = $totalHT + $montantTva;
$acompte = round($totalTTC / 2); // 50% d'acompte
$resteAPayer = $totalTTC - $acompte;
$statut = 'partiellement_payee';

info("Calculs :");
info("  Sous-total : " . number_format($sousTotal, 0, ',', ' ') . " FCFA");
info("  Remise 5%  : -" . number_format($remise, 0, ',', ' ') . " FCFA");
info("  Total HT   : " . number_format($totalHT, 0, ',', ' ') . " FCFA");
info("  TVA 18%    : " . number_format($montantTva, 0, ',', ' ') . " FCFA");
info("  Total TTC  : " . number_format($totalTTC, 0, ',', ' ') . " FCFA");
info("  Acompte    : " . number_format($acompte, 0, ',', ' ') . " FCFA");
info("  Reste      : " . number_format($resteAPayer, 0, ',', ' ') . " FCFA");

// Génère numéro facture
$year = date('Y');
$last = $pdo->query("SELECT numFacture FROM vente WHERE numFacture LIKE 'FAC-$year-%'
                    ORDER BY CAST(SUBSTRING_INDEX(numFacture, '-', -1) AS UNSIGNED) DESC LIMIT 1")->fetchColumn();
$n = $last ? (int)substr($last, strrpos($last, '-') + 1) + 1 : 1;
$numFacture = sprintf('FAC-%s-%04d', $year, $n);

$sm = stock();
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO vente
        (numFacture, idUtilisateur, idClient, idAgent, montantVente, sousTotal, remise, tauxRemise, totalHT,
         tauxTva, montantTva, totalTTC, acompte, resteAPayer, modePaiement, statut, observations, dateVente)
        VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'especes', ?, 'Test E2E', NOW())")
        ->execute([
            $numFacture, $_SESSION['user_id'], $idClient,
            $totalTTC, $sousTotal, $remise, $tauxRemise, $totalHT,
            $tauxTva, $montantTva, $totalTTC, $acompte, $resteAPayer, $statut
        ]);
    $idVente = (int)$pdo->lastInsertId();

    $coutTotal = 0;
    $stmtL = $pdo->prepare("INSERT INTO ligne_vente
        (idVente, idProduit, libelleProduit, quantite, prixUnitaire, coutUnitaire, montantLigne, coutLigne)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($lignes as $l) {
        $prodInfo = $pdo->query("SELECT libelleProd FROM produits WHERE idProduit = {$l['idProduit']}")->fetch();
        $cout = $sm->sortie($l['idProduit'], $l['quantite'], $idVente, $_SESSION['user_id'], "Vente $numFacture");
        $coutUnit = $cout / $l['quantite'];
        $coutTotal += $cout;
        $montant = $l['quantite'] * $l['prixUnitaire'];
        $stmtL->execute([$idVente, $l['idProduit'], $prodInfo['libelleProd'],
                        $l['quantite'], $l['prixUnitaire'], $coutUnit, $montant, $cout]);
    }
    $marge = $totalHT - $coutTotal;
    $pdo->prepare("UPDATE vente SET coutTotal = ?, margeReelle = ? WHERE idVente = ?")
        ->execute([$coutTotal, $marge, $idVente]);
    $pdo->commit();
    ok("Vente créée : ID=$idVente, Facture=$numFacture");
    info("  Coût total des produits vendus : " . number_format($coutTotal, 0, ',', ' '));
    info("  Marge réelle (HT - coût)        : " . number_format($marge, 0, ',', ' '));
} catch (Throwable $e) {
    $pdo->rollBack();
    fail("Erreur création vente : " . $e->getMessage());
    exit;
}

/* ============================================================
   5. VÉRIFICATION DU STOCK
   ============================================================ */
section("5. Vérification du décrément du stock");

$stockA_apres = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodA['idProduit']}")->fetchColumn();
$diffA = $stockA_avant - $stockA_apres;
if ($diffA === 2) ok("Produit A : $stockA_avant → $stockA_apres (-2 ✓)");
else fail("Produit A : attendu -2, observé -$diffA");

if ($prodB) {
    $stockB_apres = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodB['idProduit']}")->fetchColumn();
    $diffB = $stockB_avant - $stockB_apres;
    if ($diffB === 3) ok("Produit B : $stockB_avant → $stockB_apres (-3 ✓)");
    else fail("Produit B : attendu -3, observé -$diffB");
}

// Vérif lignes_vente
$nbLignes = (int)$pdo->query("SELECT COUNT(*) FROM ligne_vente WHERE idVente = $idVente")->fetchColumn();
$attendu = $prodB ? 2 : 1;
if ($nbLignes === $attendu) ok("$nbLignes ligne(s) de vente créée(s) ✓");
else fail("Attendu $attendu lignes, observé $nbLignes");

// Vérif mouvement_stock
$nbMvt = (int)$pdo->query("SELECT COUNT(*) FROM mouvement_stock WHERE idVente = $idVente")->fetchColumn();
if ($nbMvt > 0) ok("$nbMvt mouvement(s) de stock journalisé(s) ✓");
else fail("Aucun mouvement de stock journalisé");

/* ============================================================
   6. ENCAISSEMENT (mise à jour acompte)
   ============================================================ */
section("6. Encaissement du solde");

$pdo->prepare("UPDATE vente SET acompte = totalTTC, resteAPayer = 0, statut = 'payee', modePaiement = 'mobile_money' WHERE idVente = ?")
    ->execute([$idVente]);
$v = $pdo->query("SELECT acompte, resteAPayer, statut, modePaiement FROM vente WHERE idVente = $idVente")->fetch();
if ($v['statut'] === 'payee' && (float)$v['resteAPayer'] === 0.0) {
    ok("Vente soldée : statut={$v['statut']}, reste=0, mode={$v['modePaiement']} ✓");
} else {
    fail("Encaissement KO : " . json_encode($v));
}

/* ============================================================
   7. GÉNÉRATION FACTURE (vérifier le rendu)
   ============================================================ */
section("7. Rendu de la facture HTML");

ob_start();
$_GET['id'] = $idVente;
$_SERVER['REQUEST_METHOD'] = 'GET';
// On supprime les headers déjà envoyés - le test capture la sortie
include 'pages/facture.php';
$html = ob_get_clean();

$checks = [
    ['contient le numéro de facture', strpos($html, $numFacture) !== false],
    ['contient le nom du client',     strpos($html, 'Société TEST SARL') !== false],
    ['contient le nom de l\'entreprise', strpos($html, 'GEEK APPLI TEST') !== false],
    ['contient le NINEA entreprise',  strpos($html, 'NINEA-TEST-001') !== false],
    ['contient les produits',         strpos($html, htmlspecialchars($prodA['libelleProd'])) !== false],
    ['contient le statut PAYÉE',      strpos($html, 'PAYÉE') !== false],
    ['contient le total TTC',         strpos($html, number_format($totalTTC, 0, ',', ' ')) !== false],
    ['contient la TVA 18%',           strpos($html, '18%') !== false],
    ['contient la mention légale',    strpos($html, 'TVA 18% incluse') !== false],
];
foreach ($checks as [$lbl, $res]) $res ? ok($lbl) : fail($lbl);
info("Taille HTML : " . strlen($html) . " octets");

/* ============================================================
   8. ANNULATION : restituer le stock
   ============================================================ */
section("8. Annulation de la vente — restitution du stock");

$stockA_avantAnnul = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodA['idProduit']}")->fetchColumn();
$stockB_avantAnnul = $prodB ? (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodB['idProduit']}")->fetchColumn() : 0;

$lignesA = $pdo->prepare("SELECT idProduit, quantite, libelleProduit FROM ligne_vente WHERE idVente = ?");
$lignesA->execute([$idVente]);
$lignesA = $lignesA->fetchAll();

$pdo->beginTransaction();
try {
    foreach ($lignesA as $l) {
        $sm->ajustement((int)$l['idProduit'], (int)$l['quantite'],
                       "Annulation vente $numFacture", $_SESSION['user_id']);
    }
    $pdo->prepare("UPDATE vente SET statut = 'annulee', resteAPayer = 0 WHERE idVente = ?")->execute([$idVente]);
    $pdo->commit();
    ok("Vente annulée et stock restitué");
} catch (Throwable $e) {
    $pdo->rollBack();
    fail("Erreur annulation : " . $e->getMessage());
}

$stockA_final = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodA['idProduit']}")->fetchColumn();
$diffA2 = $stockA_final - $stockA_avantAnnul;
if ($diffA2 === 2) ok("Produit A restitué : $stockA_avantAnnul → $stockA_final (+2 ✓, retour au stock initial $stockA_avant)");
else fail("Produit A : attendu +2, observé +$diffA2");

if ($prodB) {
    $stockB_final = (int)$pdo->query("SELECT qteStok FROM produits WHERE idProduit = {$prodB['idProduit']}")->fetchColumn();
    $diffB2 = $stockB_final - $stockB_avantAnnul;
    if ($diffB2 === 3) ok("Produit B restitué : $stockB_avantAnnul → $stockB_final (+3 ✓, retour au stock initial $stockB_avant)");
    else fail("Produit B : attendu +3, observé +$diffB2");
}

/* ============================================================
   NETTOYAGE
   ============================================================ */
section("9. Nettoyage");
$pdo->prepare("DELETE FROM vente WHERE idVente = ?")->execute([$idVente]);
$pdo->prepare("DELETE FROM client WHERE idClient = ?")->execute([$idClient]);
$pdo->exec("DELETE FROM mouvement_stock WHERE motif LIKE 'Vente FAC-%TEST%' OR motif LIKE 'Annulation vente FAC-%'");
ok("Données de test supprimées");

echo "\n🎉 TEST E2E TERMINÉ\n";
