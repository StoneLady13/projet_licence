<?php
require_once "config/database.php";

/* ================= AJAX BACKEND ================= */
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT f.*,
                   (SELECT COUNT(*) FROM lot_stock l WHERE l.idFournisseur = f.idFournisseur) AS nbLots,
                   (SELECT COALESCE(SUM(l.qteEntree * l.prixUnitaire),0) FROM lot_stock l WHERE l.idFournisseur = f.idFournisseur) AS volumeAchat
            FROM fournisseur f
            WHERE f.nomFournisseur LIKE :s OR f.email LIKE :s OR f.telephone LIKE :s
            ORDER BY f.idFournisseur DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-truck"></i>Aucun fournisseur. Cliquez sur « Nouveau fournisseur » pour commencer.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allFourn"></th>';
        echo '<th>ID</th><th>Nom</th><th>Téléphone</th><th>Email</th><th>Lots livrés</th><th>Volume d\'achat</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $f) {
            $id = (int)$f['idFournisseur'];
            $nom = htmlspecialchars($f['nomFournisseur'] ?? '');
            $tel = htmlspecialchars($f['telephone'] ?? '—');
            $email = htmlspecialchars($f['email'] ?? '—');
            $adresse = htmlspecialchars($f['adresse'] ?? '');
            $nbLots = (int)$f['nbLots'];
            $volume = (int)$f['volumeAchat'];
            $letter = strtoupper(mb_substr($nom, 0, 1));
            $data = "data-id='$id' data-nom=\"$nom\" data-tel=\"$tel\" data-email=\"$email\" data-adresse=\"$adresse\"";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td><div class='flex-row'><span class='avatar' style='width:32px;height:32px;font-size:12px;'>$letter</span><b>$nom</b></div></td>
                <td>$tel</td>
                <td>$email</td>
                <td><span class='badge bg-info'>$nbLots</span></td>
                <td><b>" . number_format($volume,0,',',' ') . " FCFA</b></td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-fourn' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-fourn' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-fourn' title='Supprimer' data-id='$id' data-nom=\"$nom\"><i class='fa fa-trash text-danger'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s, $e=null, $m=null) {
        echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m]); exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    $validate = function() use ($post) {
        $err = [];
        if ($post('nom') === '') $err['nom'] = 'Le nom est requis';
        elseif (mb_strlen($post('nom')) < 2) $err['nom'] = 'Au moins 2 caractères';
        if ($post('email') !== '' && !filter_var($post('email'), FILTER_VALIDATE_EMAIL))
            $err['email'] = 'Email invalide';
        return $err;
    };

    if ($action === 'add') {
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("INSERT INTO fournisseur (nomFournisseur, telephone, email, adresse) VALUES (?, ?, ?, ?)")
            ->execute([$post('nom'), $post('tel') ?: null, $post('email') ?: null, $post('adresse') ?: null]);
        $resp(true, null, 'Fournisseur ajouté');
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $pdo->prepare("UPDATE fournisseur SET nomFournisseur=?, telephone=?, email=?, adresse=? WHERE idFournisseur=?")
            ->execute([$post('nom'), $post('tel') ?: null, $post('email') ?: null, $post('adresse') ?: null, (int)$post('id')]);
        $resp(true, null, 'Fournisseur mis à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $pdo->prepare("DELETE FROM fournisseur WHERE idFournisseur = ?")->execute([$id]);
        $resp(true, null, 'Fournisseur supprimé');
    }

    if ($action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM fournisseur WHERE idFournisseur IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' fournisseur(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<div class="card">
    <div class="card-header-flex">
        <div class="search" style="margin:0;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchFourn" placeholder="Rechercher un fournisseur...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelFourn"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddFourn"><i class="fa fa-plus"></i> Nouveau fournisseur</button>
        </div>
    </div>
    <div id="tableFourn"></div>
</div>

<!-- VIEW -->
<div class="modal fade modal-dialog-detail" id="viewModalFourn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <div class="flex-row" style="gap:12px;">
                <span class="stat-icon icon-tile-brand" style="margin:0;width:36px;height:36px;font-size:14px;border-radius:10px;"><i class="fa fa-truck"></i></span>
                <h5 class="modal-title">Détails du fournisseur</h5>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">Identifiant</span><span class="value" id="vf_id">—</span></li>
                <li><span class="label">Nom</span><span class="value" id="vf_nom">—</span></li>
                <li><span class="label">Téléphone</span><span class="value" id="vf_tel">—</span></li>
                <li><span class="label">Email</span><span class="value" id="vf_email">—</span></li>
                <li><span class="label">Adresse</span><span class="value" id="vf_adresse">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <button type="button" class="btn btn-primary" id="vf_editBtn"><i class="fa fa-pencil"></i> Modifier</button>
        </div>
    </div></div>
</div>

<!-- ADD -->
<div class="modal fade" id="addModalFourn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="addFormFourn" novalidate>
            <div class="modal-header"><h5 class="modal-title"><i class="fa fa-plus-circle"></i> Nouveau fournisseur</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Nom <span class="field-required">*</span></label>
                    <input name="nom" class="form-control" placeholder="Ex : Tech Distribution SARL">
                </div>
                <div class="grid grid-2" style="gap:12px;">
                    <div class="field-group">
                        <label>Téléphone</label>
                        <input name="tel" class="form-control" placeholder="+221 ...">
                    </div>
                    <div class="field-group">
                        <label>Email</label>
                        <input name="email" type="email" class="form-control" placeholder="contact@...">
                    </div>
                </div>
                <div class="field-group">
                    <label>Adresse</label>
                    <input name="adresse" class="form-control" placeholder="Ville, pays...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" data-loading="Enregistrement…"><i class="fa fa-check"></i> Enregistrer</button>
            </div>
        </form>
    </div></div>
</div>

<!-- EDIT -->
<div class="modal fade" id="editModalFourn" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="editFormFourn" novalidate>
            <input type="hidden" name="id" id="ef_id">
            <div class="modal-header"><h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier le fournisseur</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="field-group">
                    <label>Nom <span class="field-required">*</span></label>
                    <input name="nom" id="ef_nom" class="form-control">
                </div>
                <div class="grid grid-2" style="gap:12px;">
                    <div class="field-group"><label>Téléphone</label><input name="tel" id="ef_tel" class="form-control"></div>
                    <div class="field-group"><label>Email</label><input name="email" id="ef_email" type="email" class="form-control"></div>
                </div>
                <div class="field-group"><label>Adresse</label><input name="adresse" id="ef_adresse" class="form-control"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-warning" data-loading="Mise à jour…"><i class="fa fa-save"></i> Mettre à jour</button>
            </div>
        </form>
    </div></div>
</div>

<script>
(function () {
    const BASE = 'accueil.php?page=fournisseurs';
    const tableEl = document.getElementById('tableFourn');
    const rules = {
        nom: { required: true, min: 2, max: 200 },
        email: { custom: v => v && !/^\S+@\S+\.\S+$/.test(v) ? 'Email invalide' : '' }
    };

    async function loadFourn(search) {
        tableLoading(tableEl, true);
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search || ''));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('searchFourn').addEventListener('input', e => {
        clearTimeout(window._sFT);
        window._sFT = setTimeout(() => loadFourn(e.target.value), 250);
    });

    document.getElementById('openAddFourn').onclick = () => {
        const form = document.getElementById('addFormFourn');
        form.reset(); clearFormErrors(form);
        openModal('addModalFourn');
    };

    tableEl.addEventListener('click', e => {
        const view = e.target.closest('.view-fourn');
        const edit = e.target.closest('.edit-fourn');
        const del  = e.target.closest('.delete-fourn');

        if (view) {
            const d = view.dataset;
            document.getElementById('vf_id').textContent = '#' + d.id;
            document.getElementById('vf_nom').textContent = d.nom;
            document.getElementById('vf_tel').textContent = d.tel;
            document.getElementById('vf_email').textContent = d.email;
            document.getElementById('vf_adresse').textContent = d.adresse || '—';
            document.getElementById('vf_editBtn').onclick = () => { hideModal('viewModalFourn'); setTimeout(() => openEdit(d), 250); };
            openModal('viewModalFourn');
        }
        if (edit) openEdit(edit.dataset);
        if (del) {
            confirmDelete({ title: 'Supprimer le fournisseur', message: `Supprimer « ${del.dataset.nom} » ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadFourn(document.getElementById('searchFourn').value); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    function openEdit(d) {
        const form = document.getElementById('editFormFourn');
        clearFormErrors(form);
        document.getElementById('ef_id').value = d.id;
        document.getElementById('ef_nom').value = d.nom;
        document.getElementById('ef_tel').value = d.tel === '—' ? '' : d.tel;
        document.getElementById('ef_email').value = d.email === '—' ? '' : d.email;
        document.getElementById('ef_adresse').value = d.adresse || '';
        openModal('editModalFourn');
    }

    document.getElementById('addFormFourn').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]'); btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalFourn'); loadFourn(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormFourn').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]'); btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalFourn'); loadFourn(document.getElementById('searchFourn').value); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allFourn') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelFourn').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un fournisseur');
        confirmDelete({ message: `Supprimer ${ids.length} fournisseur(s) ?` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=deleteSelected&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadFourn(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadFourn();
})();
</script>
