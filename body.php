<?php
$page = $_GET['page'] ?? 'dashboard';

$allowedPages = [
    'dashboard'             => 'pages/dashboard.php',
    'users'                 => 'pages/users.php',
    'produits'              => 'pages/produits.php',
    'stocks_dash'           => 'pages/stocks_dash.php',
    'fournisseurs'          => 'pages/fournisseurs.php',
    'stock_entrees'         => 'pages/stock_entrees.php',
    'stock_mouvements'      => 'pages/stock_mouvements.php',
    'stock_parametres'      => 'pages/stock_parametres.php',
    'vente'                 => 'pages/vente.php',
    'depannage'             => 'pages/depannage.php',
    'depenses'              => 'pages/depenses.php',
    'revenus'               => 'pages/revenus.php',
    'finance_dash'          => 'pages/finance_dash.php',
    'etudiants'             => 'pages/etudiants.php',
    'formations'            => 'pages/formations.php',
    'formation_dash'        => 'pages/formation_dash.php',
    'clients'               => 'pages/clients.php',
    'parametres_entreprise' => 'pages/parametres_entreprise.php',
    'ai_assistant'          => 'pages/ai_assistant.php',
    'exports'               => 'pages/exports.php',
];

if(isset($allowedPages[$page]) && file_exists($allowedPages[$page])) {
    include $allowedPages[$page];
} else {
    include 'pages/dashboard.php';
}
?>
