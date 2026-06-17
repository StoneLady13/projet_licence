<?php
require_once "config/database.php";

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT f.*, (SELECT COUNT(*) FROM etudiant e WHERE e.idFormation = f.idFormation) AS nbEtudiants
            FROM formation f
            WHERE libelleFormation LIKE :s OR codeFormation LIKE :s
            ORDER BY idFormation DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-book"></i>Aucune formation enregistrée.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allForm"></th>';
        echo '<th>ID</th><th>Code</th><th>Libellé</th><th>Étudiants</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $f) {
            $id = (int)$f['idFormation'];
            $lib = htmlspecialchars($f['libelleFormation'] ?? '');
            $code = htmlspecialchars($f['codeFormation'] ?? '');
            $nb = (int)$f['nbEtudiants'];
            $data = "data-id='$id' data-lib=\"$lib\" data-code=\"$code\" data-nb='$nb'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td><span class='badge bg-primary'>$code</span></td>
                <td><b>$lib</b></td>
                <td><span class='badge bg-info'>$nb étudiant(s)</span></td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-form' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-form' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-form' title='Supprimer' data-id='$id' data-lib=\"$lib\" data-nb='$nb'><i class='fa fa-trash text-danger'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    $resp = function ($s, $e = null, $m = null) {
        echo json_encode(['success' => $s, 'errors' => $e, 'message' => $m]);
        exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    $validate = function ($isUpdate = false) use ($pdo, $post) {
        $err = [];
        if ($post('code') === '') $err['code'] = 'Le code est requis';
        elseif (mb_strlen($post('code')) > 50) $err['code'] = 'Maximum 50 caractères';
        else {
            $sql = "SELECT COUNT(*) FROM formation WHERE codeFormation = ?";
            $params = [$post('code')];
            if ($isUpdate && ctype_digit($post('id'))) {
                $sql .= " AND idFormation <> ?";
                $params[] = (int)$post('id');
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            if ((int)$stmt->fetchColumn() > 0) $err['code'] = 'Ce code est déjà utilisé';
        }

        if ($post('libelle') === '') $err['libelle'] = 'Le libellé est requis';
        elseif (mb_strlen($post('libelle')) < 2) $err['libelle'] = 'Au moins 2 caractères';
        elseif (mb_strlen($post('libelle')) > 200) $err['libelle'] = 'Maximum 200 caractères';

        return $err;
    };

    if ($action === 'add') {
        $errors = $validate(false);
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("INSERT INTO formation (codeFormation, libelleFormation) VALUES (?, ?)")
            ->execute([$post('code'), $post('libelle')]);
        $resp(true, null, 'Formation ajoutée');
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate(true);
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("UPDATE formation SET codeFormation=?, libelleFormation=? WHERE idFormation=?")
            ->execute([$post('code'), $post('libelle'), (int)$post('id')]);
        $resp(true, null, 'Formation mise à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $nb = (int)$pdo->query("SELECT COUNT(*) FROM etudiant WHERE idFormation = $id")->fetchColumn();
        if ($nb > 0) {
            $resp(false, null, "Suppression impossible : $nb étudiant(s) sont rattaché(s) à cette formation");
        }
        $pdo->prepare("DELETE FROM formation WHERE idFormation = ?")->execute([$id]);
        $resp(true, null, 'Formation supprimée');
    }

    if ($action === 'bulk_delete' || $action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ($_POST['ids'] ?? ''))));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        // Filtrer celles sans étudiants
        $stmt = $pdo->prepare("SELECT idFormation FROM formation WHERE idFormation IN ($in)
                               AND idFormation NOT IN (SELECT DISTINCT idFormation FROM etudiant WHERE idFormation IS NOT NULL)");
        $stmt->execute($ids);
        $deletable = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $skipped = count($ids) - count($deletable);
        if (empty($deletable)) {
            $resp(false, null, 'Aucune formation supprimable (toutes ont des étudiants rattachés)');
        }
        $in2 = implode(',', array_fill(0, count($deletable), '?'));
        $pdo->prepare("DELETE FROM formation WHERE idFormation IN ($in2)")->execute($deletable);
        $msg = count($deletable) . ' formation(s) supprimée(s)';
        if ($skipped > 0) $msg .= " ($skipped ignorée(s) car ayant des étudiants)";
        $resp(true, null, $msg);
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="search" id="formSearch" placeholder="Rechercher (code, libellé)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelForm"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddForm"><i class="fa fa-plus"></i> Nouvelle formation</button>
        </div>
    </div>
    <div id="formList"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade" id="viewModalForm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-book"></i> Détails de la formation</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vf_id">—</span></li>
                <li><span class="label">Code</span><span class="value" id="vf_code">—</span></li>
                <li><span class="label">Libellé</span><span class="value" id="vf_lib">—</span></li>
                <li><span class="label">Étudiants</span><span class="value" id="vf_nb">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <button type="button" class="btn btn-primary" id="vf_editBtn"><i class="fa fa-pencil"></i> Modifier</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalForm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus"></i> Nouvelle formation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Code <span class="field-required">*</span></label>
                    <input name="code" class="form-control" maxlength="50" placeholder="Ex. INFO-L1">
                </div>
                <div class="field-group">
                    <label>Libellé <span class="field-required">*</span></label>
                    <input name="libelle" class="form-control" maxlength="200" placeholder="Intitulé de la formation">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" data-loading="Enregistrement…"><i class="fa fa-check"></i> Enregistrer</button>
            </div>
        </form>
    </div></div>
</div>

<!-- ============ EDIT MODAL ============ -->
<div class="modal fade" id="editModalForm" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="editFormForm" novalidate>
            <input type="hidden" name="id" id="ef_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier la formation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Code <span class="field-required">*</span></label>
                    <input name="code" id="ef_code" class="form-control" maxlength="50">
                </div>
                <div class="field-group">
                    <label>Libellé <span class="field-required">*</span></label>
                    <input name="libelle" id="ef_lib" class="form-control" maxlength="200">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-warning" data-loading="Mise à jour…"><i class="fa fa-save"></i> Enregistrer</button>
            </div>
        </form>
    </div></div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=formations';
    const tableEl = document.getElementById('formList');
    const rules = {
        code:    { required: true, max: 50 },
        libelle: { required: true, min: 2, max: 200 }
    };

    async function loadForm() {
        tableLoading(tableEl, true);
        const search = document.getElementById('formSearch').value;
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('formSearch').addEventListener('input', () => {
        clearTimeout(window._sFormT);
        window._sFormT = setTimeout(loadForm, 250);
    });

    document.getElementById('openAddForm').onclick = () => {
        const form = document.getElementById('addFormForm');
        form.reset();
        clearFormErrors(form);
        openModal('addModalForm');
    };

    function openEditForm(d) {
        const form = document.getElementById('editFormForm');
        clearFormErrors(form);
        document.getElementById('ef_id').value = d.id;
        document.getElementById('ef_code').value = d.code || '';
        document.getElementById('ef_lib').value = d.lib || '';
        openModal('editModalForm');
    }

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-form');
        const edit = e.target.closest('.edit-form');
        const del  = e.target.closest('.delete-form');

        if (view) {
            const d = view.dataset;
            document.getElementById('vf_id').textContent = '#' + d.id;
            document.getElementById('vf_code').innerHTML = "<span class='badge bg-primary'>" + (d.code || '—') + "</span>";
            document.getElementById('vf_lib').textContent = d.lib || '—';
            document.getElementById('vf_nb').innerHTML = "<span class='badge bg-info'>" + (d.nb || '0') + " étudiant(s)</span>";
            document.getElementById('vf_editBtn').onclick = () => {
                hideModal('viewModalForm');
                setTimeout(() => openEditForm(d), 250);
            };
            openModal('viewModalForm');
        }
        if (edit) openEditForm(edit.dataset);
        if (del) {
            const nb = parseInt(del.dataset.nb || '0', 10);
            if (nb > 0) {
                return toast('error', `Impossible : ${nb} étudiant(s) rattaché(s) à cette formation`);
            }
            confirmDelete({ message: `Supprimer la formation "${del.dataset.lib}" ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadForm(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    document.getElementById('addFormForm').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalForm'); loadForm(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormForm').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalForm'); loadForm(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allForm') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelForm').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins une formation');
        confirmDelete({ message: `Supprimer ${ids.length} formation(s) ?\nCelles ayant des étudiants seront ignorées.` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=bulk_delete&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadForm(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadForm();
})();
</script>
