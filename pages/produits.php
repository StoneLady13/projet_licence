<?php
require_once "config/database.php";
require_once "includes/stock_manager.php";
if (session_status() === PHP_SESSION_NONE) session_start();

/* ================= AJAX BACKEND ================= */
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'];

    /* ---- FETCH (returns HTML rows) ---- */
    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT * FROM produits
            WHERE libelleProd LIKE :s
            ORDER BY idProduit DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-cube"></i>Aucun produit trouvé. Cliquez sur « Nouveau produit » pour commencer.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allProd"></th>';
        echo '<th>ID</th><th>Libellé</th><th>Stock</th><th>CUMP</th><th>Prix vente</th><th>Marge</th><th>Seuil</th><th>Exp.</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th>';
        echo '</tr></thead><tbody>';

        foreach ($items as $p) {
            $lib = htmlspecialchars($p['libelleProd'] ?? '');
            $dateExp = htmlspecialchars($p['dateExp'] ?? '');
            $qte = (int)($p['qteStok'] ?? 0);
            $pe = (int)($p['prixDentre'] ?? 0);
            $cump = (float)($p['cump'] ?? 0);
            $pv = (int)($p['prixDeVente'] ?? 0);
            $marge = (int)($p['margeBenificiaire'] ?? 0);
            $seuil = (int)($p['seuilAlerte'] ?? 5);
            $stockBadge = $qte <= 0
                ? "<span class='badge bg-danger'>Rupture</span>"
                : ($qte <= $seuil ? "<span class='badge bg-warning'>$qte</span>" : "<span class='badge bg-success'>$qte</span>");

            $data = "data-id='{$p['idProduit']}' data-lib=\"$lib\" data-qte='$qte' data-pe='$pe' data-cump='$cump' data-pv='$pv' data-marge='$marge' data-seuil='$seuil' data-dateexp='$dateExp'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='{$p['idProduit']}'></td>
                <td><span class='badge bg-slate'>#{$p['idProduit']}</span></td>
                <td><b>$lib</b></td>
                <td>$stockBadge</td>
                <td>" . number_format($cump, 0, ',', ' ') . "</td>
                <td>" . number_format($pv, 0, ',', ' ') . "</td>
                <td class='text-success'><b>+" . number_format($marge, 0, ',', ' ') . "</b></td>
                <td class='text-muted'>$seuil</td>
                <td class='text-muted'>" . ($dateExp ? substr($dateExp, 0, 10) : '<span class="text-muted">—</span>') . "</td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-prod' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-prod' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-prod' title='Supprimer' data-id='{$p['idProduit']}' data-lib=\"$lib\"><i class='fa fa-trash text-danger'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    /* ---- helpers ---- */
    $resp = function ($success, $errors = null, $msg = null) {
        echo json_encode(['success' => $success, 'errors' => $errors, 'message' => $msg]);
        exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');
    /* Validation : qte et pe sont OPTIONNELS — utilisés seulement pour le lot initial à la création */
    $validateProduit = function ($withStock = false) use ($post) {
        $err = [];
        if ($post('lib') === '') $err['lib'] = 'Le libellé est requis';
        elseif (mb_strlen($post('lib')) < 2) $err['lib'] = 'Au moins 2 caractères';
        elseif (mb_strlen($post('lib')) > 200) $err['lib'] = 'Maximum 200 caractères';
        if ($post('pv') === '' || !ctype_digit($post('pv'))) $err['pv'] = 'Prix de vente invalide';
        if ($post('seuil') !== '' && !ctype_digit($post('seuil'))) $err['seuil'] = 'Seuil invalide';

        if ($withStock && $post('qte') !== '') {
            if (!ctype_digit($post('qte')) || (int)$post('qte') < 0) $err['qte'] = 'Quantité invalide';
            elseif ((int)$post('qte') > 0 && ($post('pe') === '' || !is_numeric($post('pe'))))
                $err['pe'] = 'Prix d\'entrée requis si quantité > 0';
        }
        return $err;
    };

    /* ---- ADD ----
       Crée le produit avec stock=0, puis si qte initiale fournie,
       passe par le StockManager pour créer un lot + mouvement.
    */
    if ($action === 'add') {
        $errors = $validateProduit(true);
        if (!empty($errors)) $resp(false, $errors);

        $pv = (int)$post('pv');
        $seuil = $post('seuil') !== '' ? (int)$post('seuil') : (int)stock()->getParam('stock_seuil_default', 5);
        $dateExp = $post('dateExp') !== '' ? $post('dateExp') : null;
        $qteInit = $post('qte') !== '' ? (int)$post('qte') : 0;
        $peInit  = $post('pe') !== '' ? (float)$post('pe') : 0;

        try {
            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO produits (libelleProd, dateExp, qteStok, prixDentre, cump, prixDeVente, margeBenificiaire, seuilAlerte)
                VALUES (?, ?, 0, ?, ?, ?, ?, ?)
            ")->execute([$post('lib'), $dateExp, $peInit, $peInit, $pv, $pv - $peInit, $seuil]);
            $idProduit = (int)$pdo->lastInsertId();
            $pdo->commit();

            if ($qteInit > 0 && $peInit >= 0) {
                stock()->entree(
                    $idProduit, $qteInit, $peInit,
                    null, null, $dateExp,
                    $_SESSION['user_id'] ?? null, 'Stock initial'
                );
            }
            $resp(true, null, 'Produit ajouté avec succès');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $resp(false, null, 'Erreur : ' . $e->getMessage());
        }
    }

    /* ---- UPDATE ----
       NE modifie plus qteStok ni prixDentre directement : ces valeurs
       sont gérées par les entrées/sorties via le StockManager.
    */
    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validateProduit(false);
        if (!empty($errors)) $resp(false, $errors);

        $pv = (int)$post('pv');
        $seuil = $post('seuil') !== '' ? (int)$post('seuil') : 5;
        $dateExp = $post('dateExp') !== '' ? $post('dateExp') : null;

        $cump = (float)$pdo->query("SELECT cump FROM produits WHERE idProduit = " . (int)$post('id'))->fetchColumn();
        $marge = $pv - $cump;

        $pdo->prepare("
            UPDATE produits SET
                libelleProd = ?, dateExp = ?, prixDeVente = ?, margeBenificiaire = ?, seuilAlerte = ?
            WHERE idProduit = ?
        ")->execute([$post('lib'), $dateExp, $pv, $marge, $seuil, (int)$post('id')]);

        $resp(true, null, 'Produit modifié');
    }

    /* ---- GET (single, for detail modal) ---- */
    if ($action === 'get') {
        $stmt = $pdo->prepare("SELECT * FROM produits WHERE idProduit = ?");
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        $row = $stmt->fetch();
        if (!$row) $resp(false, null, 'Produit introuvable');
        echo json_encode(['success' => true, 'data' => $row]);
        exit;
    }

    /* ---- DELETE ---- */
    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $pdo->prepare("DELETE FROM produits WHERE idProduit = ?")->execute([$id]);
        $resp(true, null, 'Produit supprimé');
    }

    if ($action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
        if (empty($ids)) $resp(false, null, 'Aucun ID sélectionné');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM produits WHERE idProduit IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' produit(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TABLE CARD ============ -->
<div class="card">
    <div class="card-header-flex">
        <div class="search" style="margin:0;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchProd" placeholder="Rechercher un produit...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelProd">
                <i class="fa fa-trash"></i> Supprimer la sélection
            </button>
            <button class="btn btn-primary btn-sm" id="openAddProd">
                <i class="fa fa-plus"></i> Nouveau produit
            </button>
        </div>
    </div>
    <div id="tableProd"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade modal-dialog-detail" id="viewModalProd" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="flex-row" style="gap:12px;">
                    <span class="stat-icon icon-tile-brand" style="margin:0;width:36px;height:36px;font-size:14px;border-radius:10px;">
                        <i class="fa fa-cube"></i>
                    </span>
                    <h5 class="modal-title">Détails du produit</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <ul class="detail-list">
                    <li><span class="label">Identifiant</span><span class="value" id="vp_id">—</span></li>
                    <li><span class="label">Libellé</span><span class="value" id="vp_lib">—</span></li>
                    <li><span class="label">Quantité en stock</span><span class="value" id="vp_qte">—</span></li>
                    <li><span class="label">CUMP (coût moyen)</span><span class="value" id="vp_cump">—</span></li>
                    <li><span class="label">Prix de vente</span><span class="value" id="vp_pv">—</span></li>
                    <li><span class="label">Marge bénéficiaire</span><span class="value text-success" id="vp_marge">—</span></li>
                    <li><span class="label">Seuil d'alerte</span><span class="value" id="vp_seuil">—</span></li>
                    <li><span class="label">Date d'expiration</span><span class="value" id="vp_dateexp">—</span></li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
                <button type="button" class="btn btn-primary" id="vp_editBtn"><i class="fa fa-pencil"></i> Modifier</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalProd" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="addFormProd" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa fa-plus-circle"></i> Nouveau produit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="field-group">
                        <label>Libellé <span class="field-required">*</span></label>
                        <input name="lib" class="form-control" placeholder="Ex : Ordinateur portable">
                    </div>
                    <div class="grid grid-2" style="gap:12px;">
                        <div class="field-group">
                            <label>Prix de vente (FCFA) <span class="field-required">*</span></label>
                            <input name="pv" type="number" min="0" class="form-control" placeholder="0">
                        </div>
                        <div class="field-group">
                            <label>Seuil d'alerte stock faible</label>
                            <input name="seuil" type="number" min="0" class="form-control" placeholder="5">
                        </div>
                    </div>
                    <div class="field-group">
                        <label>Date d'expiration</label>
                        <input name="dateExp" type="date" class="form-control">
                    </div>

                    <div style="background:#f1f5f9;border-radius:10px;padding:12px;margin-top:12px;font-size:12px;color:var(--slate-600);">
                        <i class="fa fa-info-circle text-info"></i>
                        <b>Stock initial (optionnel)</b> — si tu remplis ci-dessous, un lot initial sera créé automatiquement.
                        Tu pourras aussi enregistrer les entrées plus tard via <i>Stocks → Entrées de stock</i>.
                    </div>
                    <div class="grid grid-2" style="gap:12px;margin-top:10px;">
                        <div class="field-group">
                            <label>Quantité initiale</label>
                            <input name="qte" type="number" min="0" class="form-control" placeholder="0">
                        </div>
                        <div class="field-group">
                            <label>Prix d'achat unitaire (FCFA)</label>
                            <input name="pe" type="number" min="0" step="0.01" class="form-control" placeholder="0">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary" data-loading="Enregistrement…">
                        <i class="fa fa-check"></i> Enregistrer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============ EDIT MODAL ============ -->
<div class="modal fade" id="editModalProd" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="editFormProd" novalidate>
                <input type="hidden" name="id" id="ep_id">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier le produit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="field-group">
                        <label>Libellé <span class="field-required">*</span></label>
                        <input name="lib" id="ep_lib" class="form-control">
                    </div>
                    <div class="grid grid-2" style="gap:12px;">
                        <div class="field-group">
                            <label>Prix de vente (FCFA) <span class="field-required">*</span></label>
                            <input name="pv" id="ep_pv" type="number" min="0" class="form-control">
                        </div>
                        <div class="field-group">
                            <label>Seuil d'alerte</label>
                            <input name="seuil" id="ep_seuil" type="number" min="0" class="form-control">
                        </div>
                    </div>
                    <div class="field-group">
                        <label>Date d'expiration</label>
                        <input name="dateExp" id="ep_dateexp" type="date" class="form-control">
                    </div>

                    <div style="background:#f1f5f9;border-radius:10px;padding:12px;margin-top:12px;font-size:12px;color:var(--slate-600);">
                        <i class="fa fa-lock text-muted"></i>
                        Le <b>stock</b> et le <b>CUMP</b> sont calculés automatiquement à partir des entrées/sorties.
                        Pour ajouter du stock, utilise <i>Stocks → Entrées de stock</i>.
                    </div>
                    <div class="grid grid-2" style="gap:12px;margin-top:10px;">
                        <div class="field-group">
                            <label class="text-muted">Stock actuel (lecture seule)</label>
                            <input id="ep_qte_display" type="text" class="form-control" disabled style="background:#f8fafc;">
                        </div>
                        <div class="field-group">
                            <label class="text-muted">CUMP actuel (lecture seule)</label>
                            <input id="ep_cump_display" type="text" class="form-control" disabled style="background:#f8fafc;">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-warning" data-loading="Mise à jour…">
                        <i class="fa fa-save"></i> Mettre à jour
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=produits';
    const tableEl = document.getElementById('tableProd');
    const rules = {
        lib: { required: true, min: 2, max: 200 },
        pv:  { required: true, minNumber: 0 }
    };

    async function loadProd(search) {
        tableLoading(tableEl, true);
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search || ''));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('searchProd').addEventListener('input', e => {
        clearTimeout(window._searchProdT);
        window._searchProdT = setTimeout(() => loadProd(e.target.value), 250);
    });

    document.getElementById('openAddProd').onclick = () => {
        const form = document.getElementById('addFormProd');
        form.reset();
        clearFormErrors(form);
        openModal('addModalProd');
    };

    /* Row actions */
    tableEl.addEventListener('click', e => {
        const view = e.target.closest('.view-prod');
        const edit = e.target.closest('.edit-prod');
        const del  = e.target.closest('.delete-prod');

        if (view) {
            const d = view.dataset;
            document.getElementById('vp_id').textContent = '#' + d.id;
            document.getElementById('vp_lib').textContent = d.lib;
            document.getElementById('vp_qte').textContent = d.qte;
            document.getElementById('vp_cump').textContent = Number(d.cump).toLocaleString('fr-FR') + ' FCFA';
            document.getElementById('vp_pv').textContent = Number(d.pv).toLocaleString('fr-FR') + ' FCFA';
            document.getElementById('vp_marge').textContent = '+ ' + Number(d.marge).toLocaleString('fr-FR') + ' FCFA';
            document.getElementById('vp_seuil').textContent = d.seuil;
            document.getElementById('vp_dateexp').textContent = d.dateexp ? d.dateexp.substring(0, 10) : '—';
            document.getElementById('vp_editBtn').onclick = () => {
                hideModal('viewModalProd');
                setTimeout(() => openEdit(d), 250);
            };
            openModal('viewModalProd');
        }

        if (edit) openEdit(edit.dataset);

        if (del) {
            const id = del.dataset.id, lib = del.dataset.lib;
            confirmDelete({
                title: 'Supprimer le produit',
                message: `Supprimer définitivement « ${lib} » ? Cette action est irréversible.`
            }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + id);
                if (json && json.success) {
                    toast('success', json.message || 'Produit supprimé');
                    loadProd(document.getElementById('searchProd').value);
                    done();
                } else {
                    done(json?.message || 'Erreur de suppression');
                }
            });
        }
    });

    function openEdit(d) {
        const form = document.getElementById('editFormProd');
        clearFormErrors(form);
        document.getElementById('ep_id').value = d.id;
        document.getElementById('ep_lib').value = d.lib;
        document.getElementById('ep_pv').value  = d.pv;
        document.getElementById('ep_seuil').value = d.seuil || 5;
        document.getElementById('ep_dateexp').value = d.dateexp ? d.dateexp.substring(0, 10) : '';
        document.getElementById('ep_qte_display').value = d.qte + ' unités';
        document.getElementById('ep_cump_display').value = Number(d.cump).toLocaleString('fr-FR') + ' FCFA';
        openModal('editModalProd');
    }

    /* Add submit */
    document.getElementById('addFormProd').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) {
            toast('success', json.message || 'Produit ajouté');
            hideModal('addModalProd');
            loadProd();
        } else if (json && json.errors) {
            setServerErrors(form, json.errors);
            toast('error', 'Veuillez corriger les erreurs');
        } else {
            toast('error', json?.message || 'Erreur d\'enregistrement');
        }
    });

    /* Edit submit */
    document.getElementById('editFormProd').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) {
            toast('success', json.message || 'Modifié');
            hideModal('editModalProd');
            loadProd(document.getElementById('searchProd').value);
        } else if (json && json.errors) {
            setServerErrors(form, json.errors);
            toast('error', 'Veuillez corriger les erreurs');
        } else {
            toast('error', json?.message || 'Erreur');
        }
    });

    /* Select all + bulk delete */
    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allProd') {
            tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
        }
    });
    document.getElementById('bulkDelProd').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un produit');
        confirmDelete({
            title: 'Supprimer la sélection',
            message: `Supprimer ${ids.length} produit(s) ? Cette action est irréversible.`
        }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=deleteSelected&ids=' + ids.join(','));
            if (json && json.success) {
                toast('success', json.message);
                loadProd();
                done();
            } else done(json?.message || 'Erreur');
        });
    };

    loadProd();
})();
</script>
