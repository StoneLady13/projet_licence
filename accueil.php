<?php
session_start();
require_once "config/database.php";

if(!isset($_SESSION['user_id'])) {
    if(isset($_GET['action'])) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Non authentifié']);
        exit();
    }
    header("Location: index.php");
    exit();
}

/* Pages "standalone" — affichées sans le wrapper sidebar/header/footer (ex: facture imprimable) */
$standalonePages = ['facture'];
$standaloneMap = [
    'facture' => 'pages/facture.php',
];

$currentPage = $_GET['page'] ?? '';
if (in_array($currentPage, $standalonePages) && file_exists($standaloneMap[$currentPage])) {
    include $standaloneMap[$currentPage];
    exit();
}

/* Routes AJAX (action=fetch/add/update/delete) — exécution backend sans wrapper */
if(isset($_GET['action']) && isset($_GET['page'])){
    $page = $_GET['page'];
    $allowedPages = [
        'users'                 => 'pages/users.php',
        'produits'              => 'pages/produits.php',
        'fournisseurs'          => 'pages/fournisseurs.php',
        'stock_entrees'         => 'pages/stock_entrees.php',
        'stock_mouvements'      => 'pages/stock_mouvements.php',
        'stock_parametres'      => 'pages/stock_parametres.php',
        'vente'                 => 'pages/vente.php',
        'depannage'             => 'pages/depannage.php',
        'depenses'              => 'pages/depenses.php',
        'revenus'               => 'pages/revenus.php',
        'etudiants'             => 'pages/etudiants.php',
        'formations'            => 'pages/formations.php',
        'clients'               => 'pages/clients.php',
        'parametres_entreprise' => 'pages/parametres_entreprise.php',
        'ai_assistant'          => 'pages/ai_assistant.php',
        'exports'               => 'pages/exports.php',
        'notifications_api'     => 'pages/notifications_api.php',
    ];
    if(isset($allowedPages[$page]) && file_exists($allowedPages[$page])){
        include $allowedPages[$page];
        exit();
    }
}

include 'header.php';
include 'body.php';
include 'footer.php';
?>
