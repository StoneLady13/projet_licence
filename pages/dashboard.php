<?php
/* Dashboard intelligent — KPIs avec tendances, sparklines, graphiques, IA insights, activité */
require_once "config/database.php";
require_once "includes/dashboard_data.php";
require_once "includes/ai_service.php";

$dash = new DashboardData($pdo);
$ai   = new AIService($pdo);

$kpis      = $dash->kpis();
$caWeekly  = $dash->caWeekly();
$caMonthly = $dash->caMonthly();
$topProds  = $dash->topProduits(5);
$cashFlow  = $dash->cashFlow();
$activity  = $dash->recentActivity(8);
$insights  = $ai->dailyInsights();
$devise    = $dash->devise();

/* Setup check */
$entNom = $pdo->query("SELECT valeur FROM parametres_app WHERE cle='entreprise_nom'")->fetchColumn() ?: '';
$showSetup = (!$entNom || $entNom === 'GEEK APPLI');
?>

<?php if ($showSetup): ?>
<div class="insight" style="background:linear-gradient(135deg, var(--brand-50), #fff);">
    <div class="insight-head">
        <span class="insight-badge"><i class="fa fa-rocket"></i> Démarrage</span>
        <h3 class="insight-title">Bienvenue ! Configurez votre entreprise</h3>
    </div>
    <p class="insight-body">Renseignez le nom, le logo, l'adresse et la TVA pour des factures professionnelles et un tableau de bord adapté à votre activité.</p>
    <div class="insight-actions">
        <a href="accueil.php?page=parametres_entreprise" class="btn btn-primary"><i class="fa fa-cog"></i> Configurer maintenant</a>
    </div>
</div>
<?php endif; ?>

<!-- ========== INSIGHTS IA ========== -->
<?php if (!empty($insights)): ?>
<div class="card-header-flex" style="margin-bottom: 12px;">
    <div>
        <h3 class="card-title"><i class="fa fa-magic"></i> Insights IA</h3>
        <p class="card-sub">Analyses générées automatiquement à partir de vos données</p>
    </div>
    <a href="accueil.php?page=ai_assistant" class="btn btn-outline btn-sm">
        <i class="fa fa-comments"></i> Discuter avec l'IA
    </a>
</div>
<div class="grid grid-2" style="margin-bottom: 24px;">
    <?php foreach (array_slice($insights, 0, 4) as $ins): ?>
    <div class="insight <?= htmlspecialchars($ins['severity']) ?>">
        <div class="insight-head">
            <span class="insight-badge"><i class="fa <?= $ins['icon'] ?>"></i> <?= htmlspecialchars($ins['badge']) ?></span>
        </div>
        <h4 class="insight-title"><?= htmlspecialchars($ins['title']) ?></h4>
        <p class="insight-body"><?= htmlspecialchars($ins['body']) ?></p>
        <?php if (!empty($ins['action_label'])): ?>
        <div class="insight-actions">
            <a href="<?= htmlspecialchars($ins['action_url']) ?>" class="btn btn-sm btn-secondary">
                <?= htmlspecialchars($ins['action_label']) ?> →
            </a>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ========== KPIs avec sparklines + tendances ========== -->
<div class="grid grid-4" style="margin-bottom: 24px;">
    <?php foreach ($kpis as $k): ?>
    <div class="kpi">
        <div class="kpi-head">
            <span class="kpi-label"><?= htmlspecialchars($k['label']) ?></span>
            <span class="kpi-icon icon-tile-<?= htmlspecialchars($k['tile']) ?>"><i class="fa <?= $k['icon'] ?>"></i></span>
        </div>
        <div class="kpi-value"><?= $k['value'] ?><small><?= htmlspecialchars($k['unit']) ?></small></div>
        <div class="kpi-foot">
            <?php if ($k['delta'] !== null): ?>
                <span class="kpi-delta <?= $k['delta_class'] ?? 'flat' ?>">
                    <i class="fa fa-<?= ($k['delta_class'] ?? '') === 'up' ? 'arrow-up' : (($k['delta_class'] ?? '') === 'down' ? 'arrow-down' : 'minus') ?>"></i>
                    <?= ($k['delta'] >= 0 ? '+' : '') . $k['delta'] ?>%
                </span>
            <?php else: ?>
                <span class="kpi-delta flat"><?= htmlspecialchars($k['delta_label']) ?></span>
            <?php endif; ?>
            <?php if (!empty($k['spark'])): ?>
                <?= DashboardData::svgSparkline($k['spark'], 80, 28) ?>
            <?php endif; ?>
        </div>
        <?php if ($k['delta'] !== null): ?>
        <div style="font-size:11px; color:var(--slate-400); margin-top:6px;">
            <?= htmlspecialchars($k['delta_label']) ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- ========== Graphiques ========== -->
<div class="grid grid-3" style="margin-bottom: 20px;">

    <!-- Évolution CA -->
    <div class="chart-card col-12" style="grid-column: span 2;">
        <div class="chart-card-head">
            <div>
                <h3><i class="fa fa-line-chart" style="color:var(--brand-600); margin-right:6px;"></i>Évolution du chiffre d'affaires</h3>
                <p>Période : sélection ci-dessous</p>
            </div>
            <div class="chart-tabs" id="caTabs">
                <span class="chart-tab active" data-range="week">Semaine</span>
                <span class="chart-tab" data-range="month">12 mois</span>
            </div>
        </div>
        <div class="chart-canvas-wrap"><canvas id="chartCA"></canvas></div>
    </div>

    <!-- Top produits -->
    <div class="chart-card">
        <div class="chart-card-head">
            <div>
                <h3><i class="fa fa-trophy" style="color:var(--brand-600); margin-right:6px;"></i>Top 5 produits</h3>
                <p>30 derniers jours</p>
            </div>
        </div>
        <?php if (empty($topProds)): ?>
            <div class="empty-state" style="padding:24px;">
                <i class="fa fa-cube"></i>
                <h4>Pas encore de ventes</h4>
                <p>Les meilleures ventes apparaîtront ici.</p>
            </div>
        <?php else: ?>
            <div class="chart-canvas-wrap compact"><canvas id="chartTop"></canvas></div>
        <?php endif; ?>
    </div>
</div>

<!-- Cash flow + Activité -->
<div class="grid grid-3" style="margin-bottom: 20px;">

    <!-- Cash flow -->
    <div class="chart-card col-12" style="grid-column: span 2;">
        <div class="chart-card-head">
            <div>
                <h3><i class="fa fa-exchange" style="color:var(--brand-600); margin-right:6px;"></i>Revenus vs Dépenses</h3>
                <p>6 derniers mois — <?= htmlspecialchars($devise) ?></p>
            </div>
        </div>
        <div class="chart-canvas-wrap"><canvas id="chartFlow"></canvas></div>
    </div>

    <!-- Feed d'activité -->
    <div class="chart-card">
        <div class="chart-card-head">
            <div>
                <h3><i class="fa fa-clock-o" style="color:var(--brand-600); margin-right:6px;"></i>Activité récente</h3>
                <p>Dernières opérations</p>
            </div>
        </div>
        <?php if (empty($activity)): ?>
            <div class="empty-state"><i class="fa fa-inbox"></i><h4>Pas encore d'activité</h4></div>
        <?php else: ?>
            <div class="feed">
                <?php foreach ($activity as $a): ?>
                <div class="feed-item">
                    <span class="feed-dot icon-tile-<?= $a['tile'] ?>"><i class="fa <?= $a['icon'] ?>"></i></span>
                    <div class="feed-content">
                        <div class="feed-title"><?= $a['title'] /* déjà sécurisé */ ?></div>
                        <div class="feed-meta"><?= htmlspecialchars($a['meta']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Données pour les graphiques (passage PHP → JS) -->
<script>
window.__dashData = {
    caWeekly:  <?= json_encode($caWeekly) ?>,
    caMonthly: <?= json_encode($caMonthly) ?>,
    topProds:  <?= json_encode($topProds) ?>,
    cashFlow:  <?= json_encode($cashFlow) ?>,
    devise:    <?= json_encode($devise) ?>
};
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="js/dashboard_charts.js"></script>
