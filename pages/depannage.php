<?php
require_once "config/database.php";

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT * FROM depannage
            WHERE idDepannage LIKE :s OR prixDepannage LIKE :s OR dateDepannage LIKE :s
            ORDER BY idDepannage DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-wrench"></i>Aucun dépannage enregistré.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allDep"></th>';
        echo '<th>ID</th><th>Date</th><th>Prix</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $d) {
            $id = (int)$d['idDepannage'];
            $date = htmlspecialchars($d['dateDepannage'] ?? '');
            $prix = (int)($d['prixDepannage'] ?? 0);
            $data = "data-id='$id' data-date='$date' data-prix='$prix'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td>$date</td>
                <td><b class='text-success'>" . number_format($prix, 0, ',', ' ') . " FCFA</b></td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-dep' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-dep' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-dep' title='Supprimer' data-id='$id'><i class='fa fa-trash text-danger'></i></button>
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

    $validate = function () use ($post) {
        $err = [];
        if ($post('date') === '') $err['date'] = 'La date est requise';
        elseif (!strtotime($post('date'))) $err['date'] = 'Date invalide';
        if ($post('prix') === '' || !ctype_digit($post('prix'))) $err['prix'] = 'Prix invalide';
        elseif ((int)$post('prix') < 0) $err['prix'] = 'Doit être ≥ 0';
        return $err;
    };

    if ($action === 'add') {
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("INSERT INTO depannage (dateDepannage, prixDepannage, Rev_idRevenu) VALUES (?, ?, NULL)")
            ->execute([$post('date'), (int)$post('prix')]);
        $resp(true, null, 'Dépannage enregistré');
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("UPDATE depannage SET dateDepannage=?, prixDepannage=? WHERE idDepannage=?")
            ->execute([$post('date'), (int)$post('prix'), (int)$post('id')]);
        $resp(true, null, 'Dépannage mis à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $pdo->prepare("DELETE FROM depannage WHERE idDepannage = ?")->execute([$id]);
        $resp(true, null, 'Dépannage supprimé');
    }

    if ($action === 'bulk_delete' || $action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ($_POST['ids'] ?? ''))));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM depannage WHERE idDepannage IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' dépannage(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="search" id="depSearch" placeholder="Rechercher (id, prix, date)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelDep"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddDep"><i class="fa fa-plus"></i> Nouveau dépannage</button>
        </div>
    </div>
    <div id="depList"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade" id="viewModalDep" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-wrench"></i> Détails du dépannage</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vd_id">—</span></li>
                <li><span class="label">Date</span><span class="value" id="vd_date">—</span></li>
                <li><span class="label">Prix</span><span class="value" id="vd_prix">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalDep" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormDep" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus"></i> Nouveau dépannage</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Date <span class="field-required">*</span></label>
                    <input type="date" name="date" class="form-control">
                </div>
                <div class="field-group">
                    <label>Prix (FCFA) <span class="field-required">*</span></label>
                    <input type="number" name="prix" min="0" step="1" class="form-control" placeholder="0">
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
<div class="modal fade" id="editModalDep" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="editFormDep" novalidate>
            <input type="hidden" name="id" id="ed_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier le dépannage</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Date <span class="field-required">*</span></label>
                    <input type="date" name="date" id="ed_date" class="form-control">
                </div>
                <div class="field-group">
                    <label>Prix (FCFA) <span class="field-required">*</span></label>
                    <input type="number" name="prix" id="ed_prix" min="0" step="1" class="form-control">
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
    const BASE = 'accueil.php?page=depannage';
    const tableEl = document.getElementById('depList');
    const rules = {
        date: { required: true },
        prix: { required: true, min: 0 }
    };

    async function loadDep() {
        tableLoading(tableEl, true);
        const search = document.getElementById('depSearch').value;
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('depSearch').addEventListener('input', () => {
        clearTimeout(window._sDepT);
        window._sDepT = setTimeout(loadDep, 250);
    });

    document.getElementById('openAddDep').onclick = () => {
        const form = document.getElementById('addFormDep');
        form.reset();
        clearFormErrors(form);
        openModal('addModalDep');
    };

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-dep');
        const edit = e.target.closest('.edit-dep');
        const del  = e.target.closest('.delete-dep');

        if (view) {
            const d = view.dataset;
            document.getElementById('vd_id').textContent = '#' + d.id;
            document.getElementById('vd_date').textContent = d.date || '—';
            document.getElementById('vd_prix').innerHTML = "<b class='text-success'>" + Number(d.prix).toLocaleString('fr-FR') + " FCFA</b>";
            openModal('viewModalDep');
        }
        if (edit) {
            const d = edit.dataset;
            const form = document.getElementById('editFormDep');
            clearFormErrors(form);
            document.getElementById('ed_id').value = d.id;
            document.getElementById('ed_date').value = (d.date || '').substring(0, 10);
            document.getElementById('ed_prix').value = d.prix || 0;
            openModal('editModalDep');
        }
        if (del) {
            confirmDelete({ message: `Supprimer ce dépannage #${del.dataset.id} ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadDep(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    document.getElementById('addFormDep').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalDep'); loadDep(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormDep').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalDep'); loadDep(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allDep') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelDep').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un dépannage');
        confirmDelete({ message: `Supprimer ${ids.length} dépannage(s) ?` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=bulk_delete&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadDep(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadDep();
})();
</script>
