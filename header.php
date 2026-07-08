<?php
if(session_status() === PHP_SESSION_NONE) {
    session_start();
}
include_once "config/database.php";
require_once "includes/notifications.php";

if(!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM user WHERE idUtilisateur = ?");
$stmt->execute([$id]);
$userData = $stmt->fetch();

if(!$userData) {
    session_destroy();
    header("Location: index.php");
    exit();
}

$currentPage = $_GET['page'] ?? 'dashboard';
$isAdmin = ($userData['roles'] ?? '') === 'admin';

/* Notifications — compteur en topbar */
$notifCount = 0;
try { $notifCount = (new NotificationCenter($pdo))->unreadCount(); } catch (Exception $e) {}

$pageMeta = [
    'dashboard'             => ['Tableau de bord',      'Vue d\'ensemble intelligente de votre activité'],
    'users'                 => ['Utilisateurs',         'Gérer les comptes et les rôles'],
    'produits'              => ['Produits',             'Catalogue et gestion du stock'],
    'stocks_dash'           => ['Tableau de bord Stocks','Indicateurs intelligents FIFO/CUMP'],
    'fournisseurs'          => ['Fournisseurs',         'Annuaire des fournisseurs'],
    'stock_entrees'         => ['Entrées de stock',     'Réceptions et lots'],
    'stock_mouvements'      => ['Mouvements de stock',  'Historique entrées, sorties, ajustements'],
    'stock_parametres'      => ['Paramètres stock',     'Méthode FIFO/CUMP et seuils d\'alerte'],
    'vente'                 => ['Ventes',               'Caisse, factures et encaissements'],
    'clients'               => ['Clients',              'Fichier clients et historique d\'achat'],
    'depannage'             => ['Dépannages',           'Interventions techniques'],
    'depenses'              => ['Dépenses',             'Sorties financières'],
    'revenus'               => ['Revenus',              'Entrées financières'],
    'finance_dash'          => ['Tableau de bord Finances','Analyse financière'],
    'etudiants'             => ['Étudiants',            'Liste et inscriptions'],
    'formations'            => ['Formations',           'Catalogue des formations'],
    'formation_dash'        => ['Tableau de bord Formation','Statistiques pédagogiques'],
    'parametres_entreprise' => ['Paramètres entreprise','Identité, logo, facturation et TVA'],
    'profile'               => ['Mon profil',           'Préférences et sécurité'],
    'ai_assistant'          => ['Assistant IA',         'Discutez avec l\'IA et explorez vos données'],
    'exports'               => ['Centre d\'exports',    'Exporter vos données en Excel ou PDF'],
];
$pageTitle = $pageMeta[$currentPage][0] ?? 'Page';
$pageSub   = $pageMeta[$currentPage][1] ?? '';

$avatarLetter = strtoupper(mb_substr($userData['nomUtilisateur'] ?? 'U', 0, 1));

function activeIf($cond) { return $cond ? 'active' : ''; }
function openIf($cond)   { return $cond ? 'open' : ''; }

$inStocks   = in_array($currentPage, ['produits','stocks_dash','fournisseurs','stock_entrees','stock_mouvements','stock_parametres']);
$inFinance  = in_array($currentPage, ['depenses','revenus','finance_dash']);
$inFormation= in_array($currentPage, ['etudiants','formations','formation_dash']);
$inVentes   = in_array($currentPage, ['vente','clients']);
$inAdmin    = in_array($currentPage, ['users','parametres_entreprise']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>GEEK APPLI · <?= htmlspecialchars($pageTitle) ?></title>

<link rel="stylesheet" href="css/font-awesome.css">
<link rel="stylesheet" href="css/modern.css">

<!-- Theme init AVANT le body pour éviter le flash light → dark -->
<script>
    (function(){
        const t = localStorage.getItem('geek-theme');
        if (t === 'dark') document.documentElement.setAttribute('data-theme','dark');
    })();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" defer></script>
<!-- crud.js doit être chargé AVANT le contenu pour que loadXxx() au démarrage trouve crudFetch/tableLoading/toast -->
<script src="js/crud.js"></script>
</head>
<body>

<div class="app">

    <!-- ========== SIDEBAR ========== -->
    <aside class="sidebar" id="sidebar">

        <div class="brand">
            <span class="brand-mark">G</span>
            <div>
                <div class="brand-name">GEEK APPLI</div>
                <div class="brand-sub">Gestion commerciale</div>
            </div>
        </div>

        <nav class="nav">

            <div class="nav-section">Aperçu</div>

            <a href="accueil.php" class="nav-item <?= activeIf($currentPage === 'dashboard') ?>">
                <span class="nav-icon"><i class="fa fa-th-large"></i></span>
                Tableau de bord
            </a>

            <div class="nav-section">Activité</div>

            <div class="nav-group <?= openIf($inStocks) ?>">
                <div class="nav-item">
                    <span class="nav-icon"><i class="fa fa-cube"></i></span>
                    Stocks
                    <span class="nav-arrow"><i class="fa fa-chevron-right"></i></span>
                </div>
                <div class="nav-sub">
                    <a href="accueil.php?page=stocks_dash" class="nav-item <?= activeIf($currentPage==='stocks_dash') ?>">
                        <span class="dot"></span> Tableau de bord
                    </a>
                    <a href="accueil.php?page=produits" class="nav-item <?= activeIf($currentPage==='produits') ?>">
                        <span class="dot"></span> Produits
                    </a>
                    <a href="accueil.php?page=stock_entrees" class="nav-item <?= activeIf($currentPage==='stock_entrees') ?>">
                        <span class="dot dot-success"></span> Entrées de stock
                    </a>
                    <a href="accueil.php?page=stock_mouvements" class="nav-item <?= activeIf($currentPage==='stock_mouvements') ?>">
                        <span class="dot"></span> Mouvements
                    </a>
                    <a href="accueil.php?page=fournisseurs" class="nav-item <?= activeIf($currentPage==='fournisseurs') ?>">
                        <span class="dot"></span> Fournisseurs
                    </a>
                    <a href="accueil.php?page=stock_parametres" class="nav-item <?= activeIf($currentPage==='stock_parametres') ?>">
                        <span class="dot"></span> Paramètres
                    </a>
                </div>
            </div>

            <div class="nav-group <?= openIf($inVentes) ?>">
                <div class="nav-item">
                    <span class="nav-icon"><i class="fa fa-shopping-bag"></i></span>
                    Ventes & Clients
                    <span class="nav-arrow"><i class="fa fa-chevron-right"></i></span>
                </div>
                <div class="nav-sub">
                    <a href="accueil.php?page=vente" class="nav-item <?= activeIf($currentPage==='vente') ?>">
                        <span class="dot dot-success"></span> Ventes & Factures
                    </a>
                    <a href="accueil.php?page=clients" class="nav-item <?= activeIf($currentPage==='clients') ?>">
                        <span class="dot"></span> Clients
                    </a>
                </div>
            </div>

            <a href="accueil.php?page=depannage" class="nav-item <?= activeIf($currentPage==='depannage') ?>">
                <span class="nav-icon"><i class="fa fa-wrench"></i></span>
                Dépannages
            </a>

            <a href="accueil.php?page=ai_assistant" class="nav-item <?= activeIf($currentPage==='ai_assistant') ?>">
                <span class="nav-icon"><i class="fa fa-magic"></i></span>
                Assistant IA
                <span style="margin-left:auto; font-size:9px; font-weight:700; background:linear-gradient(135deg,var(--brand-500),var(--brand-700)); color:#fff; padding:2px 6px; border-radius:6px;">AI</span>
            </a>

            <a href="accueil.php?page=exports" class="nav-item <?= activeIf($currentPage==='exports') ?>">
                <span class="nav-icon"><i class="fa fa-download"></i></span>
                Exports
            </a>

            <div class="nav-group <?= openIf($inFinance) ?>">
                <div class="nav-item">
                    <span class="nav-icon"><i class="fa fa-line-chart"></i></span>
                    Finances
                    <span class="nav-arrow"><i class="fa fa-chevron-right"></i></span>
                </div>
                <div class="nav-sub">
                    <a href="accueil.php?page=revenus" class="nav-item <?= activeIf($currentPage==='revenus') ?>">
                        <span class="dot dot-success"></span> Revenus
                    </a>
                    <a href="accueil.php?page=depenses" class="nav-item <?= activeIf($currentPage==='depenses') ?>">
                        <span class="dot dot-danger"></span> Dépenses
                    </a>
                    <a href="accueil.php?page=finance_dash" class="nav-item <?= activeIf($currentPage==='finance_dash') ?>">
                        <span class="dot"></span> Statistiques
                    </a>
                </div>
            </div>

            <div class="nav-group <?= openIf($inFormation) ?>">
                <div class="nav-item">
                    <span class="nav-icon"><i class="fa fa-graduation-cap"></i></span>
                    Formation
                    <span class="nav-arrow"><i class="fa fa-chevron-right"></i></span>
                </div>
                <div class="nav-sub">
                    <a href="accueil.php?page=formations" class="nav-item <?= activeIf($currentPage==='formations') ?>">
                        <span class="dot"></span> Formations
                    </a>
                    <a href="accueil.php?page=etudiants" class="nav-item <?= activeIf($currentPage==='etudiants') ?>">
                        <span class="dot"></span> Étudiants
                    </a>
                    <a href="accueil.php?page=formation_dash" class="nav-item <?= activeIf($currentPage==='formation_dash') ?>">
                        <span class="dot"></span> Statistiques
                    </a>
                </div>
            </div>

            <?php if($isAdmin): ?>
            <div class="nav-section">Administration</div>
            <a href="accueil.php?page=users" class="nav-item <?= activeIf($currentPage==='users') ?>">
                <span class="nav-icon"><i class="fa fa-users"></i></span>
                Utilisateurs
            </a>
            <a href="accueil.php?page=parametres_entreprise" class="nav-item <?= activeIf($currentPage==='parametres_entreprise') ?>">
                <span class="nav-icon"><i class="fa fa-building"></i></span>
                Paramètres entreprise
            </a>
            <?php endif; ?>

            <div class="nav-section">Compte</div>
            <a href="profile.php" class="nav-item <?= activeIf($currentPage==='profile') ?>">
                <span class="nav-icon"><i class="fa fa-user-circle-o"></i></span>
                Mon profil
            </a>
            <a href="logout.php" class="nav-item">
                <span class="nav-icon"><i class="fa fa-sign-out"></i></span>
                Déconnexion
            </a>

        </nav>

        <div class="sidebar-footer">
            <a href="profile.php" class="user-chip">
                <span class="avatar"><?= htmlspecialchars($avatarLetter) ?></span>
                <div style="flex:1; min-width:0;">
                    <div class="user-name" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                        <?= htmlspecialchars($userData['nomUtilisateur'] ?? 'Utilisateur') ?>
                    </div>
                    <div class="user-role"><?= htmlspecialchars(ucfirst($userData['roles'] ?? 'utilisateur')) ?></div>
                </div>
                <i class="fa fa-cog" style="color:#475569;"></i>
            </a>
        </div>

    </aside>

    <!-- ========== MAIN ========== -->
    <div class="main">

        <header class="topbar">

            <button class="icon-btn" id="sidebarToggle" style="display:none;" aria-label="Menu">
                <i class="fa fa-bars"></i>
            </button>

            <div class="crumbs">
                <a href="accueil.php">Accueil</a>
                <span class="sep"><i class="fa fa-angle-right"></i></span>
                <span class="here"><?= htmlspecialchars($pageTitle) ?></span>
            </div>

            <button class="search" id="cmdkTrigger" style="cursor:pointer; text-align:left;" title="Rechercher (Ctrl+K)">
                <i class="fa fa-search"></i>
                <input type="text" placeholder="Rechercher des pages, actions… (Ctrl+K)" readonly tabindex="-1" style="cursor:pointer;">
                <span class="cmdk-shortcut" style="position:absolute; right:10px; top:50%; transform:translateY(-50%);">Ctrl K</span>
            </button>

            <button class="icon-btn theme-toggle" id="themeToggle" title="Basculer thème sombre/clair" aria-label="Thème">
                <span class="sun"><i class="fa fa-sun-o"></i></span>
                <span class="moon"><i class="fa fa-moon-o"></i></span>
            </button>

            <button class="icon-btn" id="aiOpenBtn" title="Assistant IA" aria-label="Assistant IA" style="position:relative;">
                <i class="fa fa-magic" style="color:var(--brand-600);"></i>
            </button>

            <div style="position:relative;">
                <button class="icon-btn" id="notifBell" title="Notifications" aria-label="Notifications">
                    <i class="fa fa-bell-o"></i>
                    <?php if ($notifCount > 0): ?>
                        <span class="badge-dot"></span>
                    <?php endif; ?>
                </button>

                <div class="notif-panel" id="notifPanel">
                    <div class="notif-header">
                        <h4>Notifications</h4>
                        <?php if ($notifCount > 0): ?>
                            <span class="badge badge-brand"><?= $notifCount ?> nouvelles</span>
                        <?php endif; ?>
                    </div>
                    <div class="notif-list">
                        <div class="notif-empty"><div class="spinner spinner-lg"></div></div>
                    </div>
                </div>
            </div>

            <div class="dropdown">
                <button class="icon-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Profil">
                    <span class="avatar" style="width:30px;height:30px;font-size:12px;"><?= htmlspecialchars($avatarLetter) ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" style="border:1px solid var(--slate-200); border-radius:12px; box-shadow:var(--shadow-lg); padding:6px;">
                    <li><a class="dropdown-item" href="profile.php" style="border-radius:8px; padding:8px 12px; font-size:13px;"><i class="fa fa-user me-2"></i>Profil</a></li>
                    <li><hr class="dropdown-divider" style="margin:4px 0;"></li>
                    <li><a class="dropdown-item" href="logout.php" style="border-radius:8px; padding:8px 12px; font-size:13px; color:var(--danger);"><i class="fa fa-sign-out me-2"></i>Déconnexion</a></li>
                </ul>
            </div>

        </header>

        <main class="content">

            <div class="page-header">
                <div>
                    <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
                    <?php if($pageSub): ?>
                    <p class="page-subtitle"><?= htmlspecialchars($pageSub) ?></p>
                    <?php endif; ?>
                </div>
            </div>
