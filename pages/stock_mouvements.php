<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";

if (isset($_GET['action']) && $_GET['action'] === 'fetch') {
    header('Content-Type: text/html; charset=utf-8');
    $search = $_GET['search'] ?? '';
    $type   = $_GET['type']   ?? '';
    $du     = $_GET['du']     ?? '';
    $au     = $_GET['au']     ?? '';
    $idProd = $_GET['idProd'] ?? '';

    $where = "1=1";
    $params = [];
    if ($search !== '') {
        $where .= " AND (p.libelleProd LIKE :s OR m.motif LIKE :s)";
        $params[':s'] = "%$search%";
    }
    if (in_array($type, ['entree','sortie','ajustement'], true)) {
        $where .= " AND m.type = :t";
        $params[':t'] = $type;
    }
    if ($du !== '') { $where .= " AND m.dateMouvement >= :du"; $params[':du'] = $du . ' 00:00:00'; }
    if ($au !== '') { $where .= " AND m.dateMouvement <= :au"; $params[':au'] = $au . ' 23:59:59'; }
    if (ctype_digit($idProd)) { $where .= " AND m.idProduit = :ip"; $params[':ip'] = (int)$idProd; }

    $stmt = $pdo->prepare("
        SELECT m.*, p.libelleProd, l.numLot, u.nomUtilisateur
        FROM mouvement_stock m
        JOIN produits p ON p.idProduit = m.idProduit
        LEFT JOIN lot_stock l ON l.idLot = m.idLot
        LEFT JOIN user u ON u.idUtilisateur = m.idUtilisateur
        WHERE $where
        ORDER BY m.dateMouvement DESC, m.idMouvement DESC
        LIMIT 500
    ");
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    if (empty($items)) {
        echo '<div class="empty"><i class="fa fa-exchange"></i>Aucun mouvement trouvé pour ces filtres.</div>';
        exit;
    }

    echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
    echo '<table class="table"><thead><tr>';
    echo '<th>Date</th><th>Type</th><th>Produit</th><th>Lot</th><th>Qté</th><th>P.U.</th><th>Valeur</th><th>Motif</th><th>Par</th>';
    echo '</tr></thead><tbody>';

    $iconType = [
        'entree'     => ['fa-sign-in',  'bg-success', '+'],
        'sortie'     => ['fa-sign-out', 'bg-danger',  '−'],
        'ajustement' => ['fa-sliders',  'bg-warning', '±'],
    ];

    foreach ($items as $m) {
        [$icon, $bg, $sign] = $iconType[$m['type']] ?? ['fa-exchange', 'bg-slate', ''];
        $qte = (int)$m['quantite'];
        $qteAffich = ($qte >= 0 ? '+' : '') . number_format($qte,0,',',' ');

        echo "<tr>
            <td class='text-muted'>" . substr($m['dateMouvement'], 0, 16) . "</td>
            <td><span class='badge $bg'><i class='fa $icon'></i> " . ucfirst($m['type']) . "</span></td>
            <td><b>" . htmlspecialchars($m['libelleProd']) . "</b></td>
            <td>" . ($m['numLot'] ? "<span class='badge bg-slate'>" . htmlspecialchars($m['numLot']) . "</span>" : "<span class='text-muted'>—</span>") . "</td>
            <td><b>$qteAffich</b></td>
            <td>" . number_format($m['prixUnitaire'],0,',',' ') . "</td>
            <td><b>" . number_format($m['valeurTotale'],0,',',' ') . " FCFA</b></td>
            <td class='text-muted'>" . htmlspecialchars($m['motif'] ?: '—') . "</td>
            <td>" . htmlspecialchars($m['nomUtilisateur'] ?? '<span class=\"text-muted\">système</span>') . "</td>
        </tr>";
    }
    echo '</tbody></table></div>';
    exit;
}

$produits = $pdo->query("SELECT idProduit, libelleProd FROM produits ORDER BY libelleProd")->fetchAll();
$totalEntrees = (int)$pdo->query("SELECT COUNT(*) FROM mouvement_stock WHERE type='entree'")->fetchColumn();
$totalSorties = (int)$pdo->query("SELECT COUNT(*) FROM mouvement_stock WHERE type='sortie'")->fetchColumn();
$totalAjust   = (int)$pdo->query("SELECT COUNT(*) FROM mouvement_stock WHERE type='ajustement'")->fetchColumn();
?>

<div class="stats-grid" style="margin-bottom:18px;">
    <div class="stat">
        <div class="stat-icon icon-tile-success"><i class="fa fa-sign-in"></i></div>
        <div class="stat-label">Entrées totales</div>
        <div class="stat-value"><?= $totalEntrees ?></div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-warning"><i class="fa fa-sign-out"></i></div>
        <div class="stat-label">Sorties totales</div>
        <div class="stat-value"><?= $totalSorties ?></div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-info"><i class="fa fa-sliders"></i></div>
        <div class="stat-label">Ajustements</div>
        <div class="stat-value"><?= $totalAjust ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header-flex" style="flex-wrap:wrap;gap:8px;">
        <div class="search" style="margin:0;flex:1;min-width:200px;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchMvt" placeholder="Rechercher (produit, motif)...">
        </div>
        <select id="filterType" class="form-control" style="width:140px;">
            <option value="">Tous types</option>
            <option value="entree">Entrées</option>
            <option value="sortie">Sorties</option>
            <option value="ajustement">Ajustements</option>
        </select>
        <select id="filterProd" class="form-control" style="width:200px;">
            <option value="">Tous produits</option>
            <?php foreach($produits as $p): ?>
            <option value="<?= $p['idProduit'] ?>"><?= htmlspecialchars($p['libelleProd']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" id="filterDu" class="form-control" style="width:160px;" title="Du">
        <input type="date" id="filterAu" class="form-control" style="width:160px;" title="Au">
        <button class="btn btn-secondary btn-sm" id="resetFilters"><i class="fa fa-times"></i> Réinitialiser</button>
    </div>
    <div id="tableMvt"></div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=stock_mouvements';
    const tableEl = document.getElementById('tableMvt');

    function getParams() {
        return new URLSearchParams({
            action: 'fetch',
            search: document.getElementById('searchMvt').value || '',
            type:   document.getElementById('filterType').value || '',
            idProd: document.getElementById('filterProd').value || '',
            du:     document.getElementById('filterDu').value || '',
            au:     document.getElementById('filterAu').value || ''
        }).toString();
    }

    async function loadMvt() {
        tableLoading(tableEl, true);
        const { text } = await crudFetch(BASE + '&' + getParams());
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    let t;
    const debounced = () => { clearTimeout(t); t = setTimeout(loadMvt, 250); };

    ['searchMvt'].forEach(id => document.getElementById(id).addEventListener('input', debounced));
    ['filterType','filterProd','filterDu','filterAu'].forEach(id => document.getElementById(id).addEventListener('change', loadMvt));
    document.getElementById('resetFilters').onclick = () => {
        document.getElementById('searchMvt').value = '';
        document.getElementById('filterType').value = '';
        document.getElementById('filterProd').value = '';
        document.getElementById('filterDu').value = '';
        document.getElementById('filterAu').value = '';
        loadMvt();
    };

    loadMvt();
})();
</script>
