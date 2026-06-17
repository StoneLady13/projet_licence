<?php
require_once "config/database.php";

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT * FROM revenu
            WHERE motifRevenu LIKE :s OR montantRevenu LIKE :s
            ORDER BY idRevenu DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-plus-circle"></i>Aucun revenu enregistré.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allRev"></th>';
        echo '<th>ID</th><th>Motif</th><th>Montant</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $r) {
            $id = (int)$r['idRevenu'];
            $motif = htmlspecialchars($r['motifRevenu'] ?? '');
            $montant = (int)($r['montantRevenu'] ?? 0);
            $data = "data-id='$id' data-motif=\"$motif\" data-montant='$montant'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td><b>$motif</b></td>
                <td><b class='text-success'>+ " . number_format($montant, 0, ',', ' ') . " FCFA</b></td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-rev' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-rev' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-rev' title='Supprimer' data-id='$id' data-motif=\"$motif\"><i class='fa fa-trash text-danger'></i></button>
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
        if ($post('motif') === '') $err['motif'] = 'Le motif est requis';
        elseif (mb_strlen($post('motif')) < 2) $err['motif'] = 'Min. 2 caractères';
        elseif (mb_strlen($post('motif')) > 200) $err['motif'] = 'Max. 200 caractères';
        if ($post('montant') === '' || !ctype_digit($post('montant'))) $err['montant'] = 'Montant invalide';
        elseif ((int)$post('montant') <= 0) $err['montant'] = 'Doit être > 0';
        return $err;
    };

    if ($action === 'add') {
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("INSERT INTO revenu (motifRevenu, montantRevenu) VALUES (?, ?)")
            ->execute([$post('motif'), (int)$post('montant')]);
        $resp(true, null, 'Revenu enregistré');
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("UPDATE revenu SET motifRevenu=?, montantRevenu=? WHERE idRevenu=?")
            ->execute([$post('motif'), (int)$post('montant'), (int)$post('id')]);
        $resp(true, null, 'Revenu mis à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $pdo->prepare("DELETE FROM revenu WHERE idRevenu = ?")->execute([$id]);
        $resp(true, null, 'Revenu supprimé');
    }

    if ($action === 'bulk_delete' || $action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ($_POST['ids'] ?? ''))));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM revenu WHERE idRevenu IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' revenu(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="search" id="revSearch" placeholder="Rechercher (motif, montant)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelRev"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddRev"><i class="fa fa-plus"></i> Nouveau revenu</button>
        </div>
    </div>
    <div id="revList"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade" id="viewModalRev" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-plus-circle"></i> Détails du revenu</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vr_id">—</span></li>
                <li><span class="label">Motif</span><span class="value" id="vr_motif">—</span></li>
                <li><span class="label">Montant</span><span class="value" id="vr_montant">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalRev" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormRev" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus"></i> Nouveau revenu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Motif <span class="field-required">*</span></label>
                    <input name="motif" class="form-control" maxlength="200" placeholder="Motif du revenu">
                </div>
                <div class="field-group">
                    <label>Montant (FCFA) <span class="field-required">*</span></label>
                    <input type="number" name="montant" min="1" step="1" class="form-control" placeholder="0">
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
<div class="modal fade" id="editModalRev" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="editFormRev" novalidate>
            <input type="hidden" name="id" id="er_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier le revenu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Motif <span class="field-required">*</span></label>
                    <input name="motif" id="er_motif" class="form-control" maxlength="200">
                </div>
                <div class="field-group">
                    <label>Montant (FCFA) <span class="field-required">*</span></label>
                    <input type="number" name="montant" id="er_montant" min="1" step="1" class="form-control">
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
    const BASE = 'accueil.php?page=revenus';
    const tableEl = document.getElementById('revList');
    const rules = {
        motif:   { required: true, min: 2, max: 200 },
        montant: { required: true, min: 1 }
    };

    async function loadRev() {
        tableLoading(tableEl, true);
        const search = document.getElementById('revSearch').value;
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('revSearch').addEventListener('input', () => {
        clearTimeout(window._sRevT);
        window._sRevT = setTimeout(loadRev, 250);
    });

    document.getElementById('openAddRev').onclick = () => {
        const form = document.getElementById('addFormRev');
        form.reset();
        clearFormErrors(form);
        openModal('addModalRev');
    };

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-rev');
        const edit = e.target.closest('.edit-rev');
        const del  = e.target.closest('.delete-rev');

        if (view) {
            const d = view.dataset;
            document.getElementById('vr_id').textContent = '#' + d.id;
            document.getElementById('vr_motif').textContent = d.motif || '—';
            document.getElementById('vr_montant').innerHTML = "<b class='text-success'>+ " + Number(d.montant).toLocaleString('fr-FR') + " FCFA</b>";
            openModal('viewModalRev');
        }
        if (edit) {
            const d = edit.dataset;
            const form = document.getElementById('editFormRev');
            clearFormErrors(form);
            document.getElementById('er_id').value = d.id;
            document.getElementById('er_motif').value = d.motif || '';
            document.getElementById('er_montant').value = d.montant || 0;
            openModal('editModalRev');
        }
        if (del) {
            confirmDelete({ message: `Supprimer le revenu "${del.dataset.motif}" ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadRev(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    document.getElementById('addFormRev').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalRev'); loadRev(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormRev').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalRev'); loadRev(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allRev') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelRev').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un revenu');
        confirmDelete({ message: `Supprimer ${ids.length} revenu(s) ?` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=bulk_delete&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadRev(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadRev();
})();
</script>
