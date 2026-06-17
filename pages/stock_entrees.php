<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";
if (session_status() === PHP_SESSION_NONE) session_start();

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT l.*, p.libelleProd, f.nomFournisseur
            FROM lot_stock l
            JOIN produits p ON p.idProduit = l.idProduit
            LEFT JOIN fournisseur f ON f.idFournisseur = l.idFournisseur
            WHERE p.libelleProd LIKE :s OR l.numLot LIKE :s OR COALESCE(f.nomFournisseur,'') LIKE :s
            ORDER BY l.dateEntree DESC, l.idLot DESC
            LIMIT 200
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-inbox"></i>Aucune entrée enregistrée. Cliquez sur « Nouvelle entrée ».</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th>#Lot</th><th>Produit</th><th>Fournisseur</th><th>Qté entrée</th><th>Reste</th><th>P.U.</th><th>Valeur</th><th>Péremption</th><th>Date</th>';
        echo '</tr></thead><tbody>';

        foreach ($items as $l) {
            $epuise = (int)$l['qteRestante'] === 0;
            $badgeReste = $epuise
                ? "<span class='badge bg-slate'>Épuisé</span>"
                : "<span class='badge bg-success'>{$l['qteRestante']}</span>";
            $valeur = (float)$l['qteEntree'] * (float)$l['prixUnitaire'];

            echo "<tr style='" . ($epuise ? "opacity:.55;" : "") . "'>
                <td><span class='badge bg-slate'>" . htmlspecialchars($l['numLot']) . "</span></td>
                <td><b>" . htmlspecialchars($l['libelleProd']) . "</b></td>
                <td>" . htmlspecialchars($l['nomFournisseur'] ?? '<span class=\"text-muted\">—</span>') . "</td>
                <td>{$l['qteEntree']}</td>
                <td>$badgeReste</td>
                <td>" . number_format($l['prixUnitaire'],0,',',' ') . "</td>
                <td><b>" . number_format($valeur,0,',',' ') . "</b></td>
                <td>" . ($l['datePeremption'] ? "<span class='badge bg-warning'>{$l['datePeremption']}</span>" : "<span class='text-muted'>—</span>") . "</td>
                <td class='text-muted'>" . substr($l['dateEntree'], 0, 16) . "</td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s,$e=null,$m=null){ echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m]); exit; };
    $post = fn($k) => trim($_POST[$k] ?? '');

    if ($action === 'add') {
        $err = [];
        if (!ctype_digit($post('idProduit'))) $err['idProduit'] = 'Produit requis';
        if ($post('qte') === '' || !ctype_digit($post('qte'))) $err['qte'] = 'Quantité invalide';
        elseif ((int)$post('qte') <= 0) $err['qte'] = 'Doit être > 0';
        if ($post('prixUnit') === '' || !is_numeric($post('prixUnit'))) $err['prixUnit'] = 'Prix invalide';
        elseif ((float)$post('prixUnit') < 0) $err['prixUnit'] = 'Doit être ≥ 0';
        if (!empty($err)) $resp(false, $err);

        try {
            $idLot = stock()->entree(
                (int)$post('idProduit'),
                (int)$post('qte'),
                (float)$post('prixUnit'),
                $post('idFournisseur') !== '' ? (int)$post('idFournisseur') : null,
                $post('numLot') ?: null,
                $post('datePeremption') ?: null,
                $_SESSION['user_id'] ?? null,
                $post('motif') ?: 'Entrée de stock'
            );
            $resp(true, null, "Entrée enregistrée (lot #$idLot)");
        } catch (Throwable $e) {
            $resp(false, null, $e->getMessage());
        }
    }

    $resp(false, null, 'Action inconnue');
}

$produits = $pdo->query("SELECT idProduit, libelleProd, qteStok, cump FROM produits ORDER BY libelleProd")->fetchAll();
$fournisseurs = $pdo->query("SELECT idFournisseur, nomFournisseur FROM fournisseur ORDER BY nomFournisseur")->fetchAll();

$todayEntries = (int)$pdo->query("SELECT COUNT(*) FROM lot_stock WHERE DATE(dateEntree) = CURDATE()")->fetchColumn();
$valeurMois = (float)$pdo->query("
    SELECT COALESCE(SUM(qteEntree * prixUnitaire), 0)
    FROM lot_stock WHERE dateEntree >= DATE_SUB(NOW(), INTERVAL 30 DAY)
")->fetchColumn();
?>

<div class="stats-grid" style="margin-bottom:18px;">
    <div class="stat">
        <div class="stat-icon icon-tile-brand"><i class="fa fa-sign-in"></i></div>
        <div class="stat-label">Entrées aujourd'hui</div>
        <div class="stat-value"><?= $todayEntries ?></div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-success"><i class="fa fa-money"></i></div>
        <div class="stat-label">Valeur d'achat 30j</div>
        <div class="stat-value"><?= number_format($valeurMois,0,',',' ') ?> <span style="font-size:13px;color:var(--slate-400);">FCFA</span></div>
    </div>
    <div class="stat">
        <div class="stat-icon icon-tile-info"><i class="fa fa-cogs"></i></div>
        <div class="stat-label">Méthode active</div>
        <div class="stat-value"><?= htmlspecialchars(stock()->getMethode()) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header-flex">
        <div class="search" style="margin:0;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchEntree" placeholder="Rechercher (produit, lot, fournisseur)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-primary btn-sm" id="openAddEntree"><i class="fa fa-plus"></i> Nouvelle entrée</button>
        </div>
    </div>
    <div id="tableEntree"></div>
</div>

<div class="modal fade" id="addModalEntree" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormEntree" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-sign-in"></i> Nouvelle entrée de stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Produit <span class="field-required">*</span></label>
                    <select name="idProduit" class="form-control">
                        <option value="">— Choisir un produit —</option>
                        <?php foreach($produits as $p): ?>
                        <option value="<?= $p['idProduit'] ?>" data-stock="<?= $p['qteStok'] ?>" data-cump="<?= $p['cump'] ?>">
                            <?= htmlspecialchars($p['libelleProd']) ?> (Stock : <?= $p['qteStok'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <small id="cump_hint" class="text-muted" style="display:none;margin-top:4px;display:block;"></small>
                </div>
                <div class="field-group">
                    <label>Fournisseur</label>
                    <select name="idFournisseur" class="form-control">
                        <option value="">— Aucun —</option>
                        <?php foreach($fournisseurs as $f): ?>
                        <option value="<?= $f['idFournisseur'] ?>"><?= htmlspecialchars($f['nomFournisseur']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-2" style="gap:12px;">
                    <div class="field-group">
                        <label>Quantité <span class="field-required">*</span></label>
                        <input name="qte" type="number" min="1" class="form-control" placeholder="0">
                    </div>
                    <div class="field-group">
                        <label>Prix unitaire (FCFA) <span class="field-required">*</span></label>
                        <input name="prixUnit" type="number" min="0" step="0.01" class="form-control" placeholder="0">
                    </div>
                </div>
                <div class="grid grid-2" style="gap:12px;">
                    <div class="field-group">
                        <label>N° de lot (auto si vide)</label>
                        <input name="numLot" class="form-control" placeholder="LOT-...">
                    </div>
                    <div class="field-group">
                        <label>Date de péremption</label>
                        <input name="datePeremption" type="date" class="form-control">
                    </div>
                </div>
                <div class="field-group">
                    <label>Motif</label>
                    <input name="motif" class="form-control" placeholder="Ex : Réapprovisionnement mensuel" value="Entrée de stock">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" data-loading="Enregistrement…">
                    <i class="fa fa-check"></i> Enregistrer l'entrée
                </button>
            </div>
        </form>
    </div></div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=stock_entrees';
    const tableEl = document.getElementById('tableEntree');
    const rules = {
        idProduit: { required: true },
        qte:       { required: true, minNumber: 1 },
        prixUnit:  { required: true, minNumber: 0 }
    };

    async function loadEntree(search) {
        tableLoading(tableEl, true);
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search || ''));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('searchEntree').addEventListener('input', e => {
        clearTimeout(window._sET);
        window._sET = setTimeout(() => loadEntree(e.target.value), 250);
    });

    document.getElementById('openAddEntree').onclick = () => {
        const form = document.getElementById('addFormEntree');
        form.reset(); clearFormErrors(form);
        document.getElementById('cump_hint').style.display = 'none';
        openModal('addModalEntree');
    };

    /* Affiche le CUMP en aide à la saisie */
    document.querySelector('#addFormEntree select[name="idProduit"]').addEventListener('change', e => {
        const opt = e.target.selectedOptions[0];
        const hint = document.getElementById('cump_hint');
        if (opt && opt.value) {
            const cump = Number(opt.dataset.cump || 0);
            hint.innerHTML = '<i class="fa fa-info-circle"></i> CUMP actuel : <b>' + cump.toLocaleString('fr-FR') + ' FCFA</b>';
            hint.style.display = 'block';
        } else {
            hint.style.display = 'none';
        }
    });

    document.getElementById('addFormEntree').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]'); btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalEntree'); loadEntree(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    loadEntree();
})();
</script>
