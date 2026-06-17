<?php
require_once "config/database.php";

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT * FROM depenses
            WHERE motifDep LIKE :s OR montantDep LIKE :s
            ORDER BY idDepenses DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-minus-circle"></i>Aucune dépense enregistrée.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allDpe"></th>';
        echo '<th>ID</th><th>Motif</th><th>Montant</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $d) {
            $id = (int)$d['idDepenses'];
            $motif = htmlspecialchars($d['motifDep'] ?? '');
            $montant = (int)($d['montantDep'] ?? 0);
            $data = "data-id='$id' data-motif=\"$motif\" data-montant='$montant'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td><b>$motif</b></td>
                <td><b class='text-danger'>- " . number_format($montant, 0, ',', ' ') . " FCFA</b></td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-dpe' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-dpe' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-dpe' title='Supprimer' data-id='$id' data-motif=\"$motif\"><i class='fa fa-trash text-danger'></i></button>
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
        $pdo->prepare("INSERT INTO depenses (motifDep, montantDep) VALUES (?, ?)")
            ->execute([$post('motif'), (int)$post('montant')]);
        $resp(true, null, 'Dépense enregistrée');
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("UPDATE depenses SET motifDep=?, montantDep=? WHERE idDepenses=?")
            ->execute([$post('motif'), (int)$post('montant'), (int)$post('id')]);
        $resp(true, null, 'Dépense mise à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $pdo->prepare("DELETE FROM depenses WHERE idDepenses = ?")->execute([$id]);
        $resp(true, null, 'Dépense supprimée');
    }

    if ($action === 'bulk_delete' || $action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ($_POST['ids'] ?? ''))));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM depenses WHERE idDepenses IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' dépense(s) supprimée(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="search" id="dpeSearch" placeholder="Rechercher (motif, montant)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelDpe"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddDpe"><i class="fa fa-plus"></i> Nouvelle dépense</button>
        </div>
    </div>
    <div id="dpeList"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade" id="viewModalDpe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-minus-circle"></i> Détails de la dépense</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vdp_id">—</span></li>
                <li><span class="label">Motif</span><span class="value" id="vdp_motif">—</span></li>
                <li><span class="label">Montant</span><span class="value" id="vdp_montant">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalDpe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormDpe" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus"></i> Nouvelle dépense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Motif <span class="field-required">*</span></label>
                    <input name="motif" class="form-control" maxlength="200" placeholder="Motif de la dépense">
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
<div class="modal fade" id="editModalDpe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="editFormDpe" novalidate>
            <input type="hidden" name="id" id="edp_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier la dépense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Motif <span class="field-required">*</span></label>
                    <input name="motif" id="edp_motif" class="form-control" maxlength="200">
                </div>
                <div class="field-group">
                    <label>Montant (FCFA) <span class="field-required">*</span></label>
                    <input type="number" name="montant" id="edp_montant" min="1" step="1" class="form-control">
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
    const BASE = 'accueil.php?page=depenses';
    const tableEl = document.getElementById('dpeList');
    const rules = {
        motif:   { required: true, min: 2, max: 200 },
        montant: { required: true, min: 1 }
    };

    async function loadDpe() {
        tableLoading(tableEl, true);
        const search = document.getElementById('dpeSearch').value;
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('dpeSearch').addEventListener('input', () => {
        clearTimeout(window._sDpeT);
        window._sDpeT = setTimeout(loadDpe, 250);
    });

    document.getElementById('openAddDpe').onclick = () => {
        const form = document.getElementById('addFormDpe');
        form.reset();
        clearFormErrors(form);
        openModal('addModalDpe');
    };

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-dpe');
        const edit = e.target.closest('.edit-dpe');
        const del  = e.target.closest('.delete-dpe');

        if (view) {
            const d = view.dataset;
            document.getElementById('vdp_id').textContent = '#' + d.id;
            document.getElementById('vdp_motif').textContent = d.motif || '—';
            document.getElementById('vdp_montant').innerHTML = "<b class='text-danger'>- " + Number(d.montant).toLocaleString('fr-FR') + " FCFA</b>";
            openModal('viewModalDpe');
        }
        if (edit) {
            const d = edit.dataset;
            const form = document.getElementById('editFormDpe');
            clearFormErrors(form);
            document.getElementById('edp_id').value = d.id;
            document.getElementById('edp_motif').value = d.motif || '';
            document.getElementById('edp_montant').value = d.montant || 0;
            openModal('editModalDpe');
        }
        if (del) {
            confirmDelete({ message: `Supprimer la dépense "${del.dataset.motif}" ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadDpe(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    document.getElementById('addFormDpe').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalDpe'); loadDpe(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormDpe').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalDpe'); loadDpe(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allDpe') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelDpe').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins une dépense');
        confirmDelete({ message: `Supprimer ${ids.length} dépense(s) ?` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=bulk_delete&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadDpe(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadDpe();
})();
</script>
