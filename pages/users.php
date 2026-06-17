<?php
require_once "config/database.php";

if (isset($_GET['action'])) {
    $action = $_GET['action'];

    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $stmt = $pdo->prepare("
            SELECT * FROM user
            WHERE nomUtilisateur LIKE :s OR emailUtilisateur LIKE :s OR telUtilisateur LIKE :s
            ORDER BY idUtilisateur DESC
        ");
        $stmt->execute([':s' => "%$search%"]);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-users"></i>Aucun utilisateur trouvé.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allUser"></th>';
        echo '<th>ID</th><th>Utilisateur</th><th>Email</th><th>Téléphone</th><th>Rôle</th><th>Statut</th>';
        echo '<th style="width:140px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $u) {
            $id = (int)$u['idUtilisateur'];
            $nom = htmlspecialchars($u['nomUtilisateur'] ?? '');
            $email = htmlspecialchars($u['emailUtilisateur'] ?? '');
            $tel = htmlspecialchars((string)($u['telUtilisateur'] ?? ''));
            $lieu = htmlspecialchars($u['lieuResidence'] ?? '');
            $role = htmlspecialchars($u['roles'] ?? '');
            $date = htmlspecialchars($u['dateConn'] ?? '');
            $tent = (int)($u['tentatives'] ?? 0);
            $echec = htmlspecialchars($u['dernier_echec'] ?? '');
            $actif = (int)($u['actif'] ?? 0);
            $actifBadge = $actif ? "<span class='badge bg-success'><span class='dot dot-success' style='margin-right:6px;'></span>Actif</span>" : "<span class='badge bg-danger'>Inactif</span>";
            $roleBadge = $role === 'admin' ? "<span class='badge bg-primary'>Admin</span>" : "<span class='badge bg-slate'>Utilisateur</span>";
            $letter = strtoupper(mb_substr($nom, 0, 1));

            $data = "data-id='$id' data-nom=\"$nom\" data-email=\"$email\" data-tel=\"$tel\" data-lieu=\"$lieu\" data-role='$role' data-date='$date' data-tent='$tent' data-echec='$echec' data-actif='$actif'";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td>
                    <div class='flex-row'>
                        <span class='avatar' style='width:32px;height:32px;font-size:12px;'>$letter</span>
                        <span><b>$nom</b></span>
                    </div>
                </td>
                <td>$email</td>
                <td>$tel</td>
                <td>$roleBadge</td>
                <td>$actifBadge</td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-user' title='Détails' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-user' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-user' title='Supprimer' data-id='$id' data-nom=\"$nom\"><i class='fa fa-trash text-danger'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    $resp = function ($success, $errors = null, $msg = null, $data = null) {
        echo json_encode(['success' => $success, 'errors' => $errors, 'message' => $msg, 'data' => $data]);
        exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    $validateUser = function ($isUpdate = false) use ($pdo, $post) {
        $err = [];
        if ($post('nom') === '') $err['nom'] = 'Le nom est requis';
        elseif (mb_strlen($post('nom')) < 2) $err['nom'] = 'Au moins 2 caractères';
        elseif (mb_strlen($post('nom')) > 180) $err['nom'] = 'Maximum 180 caractères';

        if ($post('email') === '') $err['email'] = "L'email est requis";
        elseif (!filter_var($post('email'), FILTER_VALIDATE_EMAIL)) $err['email'] = 'Email invalide';
        else {
            $sql = "SELECT COUNT(*) FROM user WHERE emailUtilisateur = ?";
            $params = [$post('email')];
            if ($isUpdate && ctype_digit($post('id'))) {
                $sql .= " AND idUtilisateur <> ?";
                $params[] = (int)$post('id');
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            if ((int)$stmt->fetchColumn() > 0) $err['email'] = 'Cet email est déjà utilisé';
        }

        if ($post('tel') !== '' && !preg_match('/^[0-9+\s().-]{6,}$/', $post('tel'))) {
            $err['tel'] = 'Téléphone invalide';
        }

        $role = $post('role');
        if ($role === '') $err['role'] = 'Le rôle est requis';
        elseif (!in_array($role, ['admin', 'utilisateur'], true)) $err['role'] = 'Rôle invalide';

        // Mot de passe obligatoire à la création, optionnel à la mise à jour
        if (!$isUpdate) {
            if ($post('mdp') === '') $err['mdp'] = 'Le mot de passe est requis';
            elseif (mb_strlen($post('mdp')) < 6) $err['mdp'] = 'Au moins 6 caractères';
        } else {
            if ($post('mdp') !== '' && mb_strlen($post('mdp')) < 6) $err['mdp'] = 'Au moins 6 caractères';
        }

        return $err;
    };

    if ($action === 'add') {
        $errors = $validateUser(false);
        if (!empty($errors)) $resp(false, $errors);
        $stmt = $pdo->prepare("INSERT INTO user (nomUtilisateur, emailUtilisateur, telUtilisateur, lieuResidence, mdp, roles, actif, dateConn, tentatives)
                               VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), 0)");
        $stmt->execute([
            $post('nom'),
            $post('email'),
            $post('tel') !== '' ? (int)$post('tel') : null,
            $post('lieu') ?: null,
            password_hash($post('mdp'), PASSWORD_BCRYPT),
            $post('role'),
        ]);
        $resp(true, null, 'Utilisateur ajouté', ['id' => $pdo->lastInsertId()]);
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validateUser(true);
        if (!empty($errors)) $resp(false, $errors);

        if ($post('mdp') !== '') {
            $stmt = $pdo->prepare("UPDATE user SET nomUtilisateur=?, emailUtilisateur=?, telUtilisateur=?, lieuResidence=?, mdp=?, roles=? WHERE idUtilisateur=?");
            $stmt->execute([
                $post('nom'),
                $post('email'),
                $post('tel') !== '' ? (int)$post('tel') : null,
                $post('lieu') ?: null,
                password_hash($post('mdp'), PASSWORD_BCRYPT),
                $post('role'),
                (int)$post('id'),
            ]);
        } else {
            $stmt = $pdo->prepare("UPDATE user SET nomUtilisateur=?, emailUtilisateur=?, telUtilisateur=?, lieuResidence=?, roles=? WHERE idUtilisateur=?");
            $stmt->execute([
                $post('nom'),
                $post('email'),
                $post('tel') !== '' ? (int)$post('tel') : null,
                $post('lieu') ?: null,
                $post('role'),
                (int)$post('id'),
            ]);
        }
        $resp(true, null, 'Utilisateur mis à jour');
    }

    if ($action === 'toggle_actif') {
        $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        // Empêche de désactiver son propre compte
        if (session_status() === PHP_SESSION_NONE) session_start();
        $self = (int)($_SESSION['user']['idUtilisateur'] ?? $_SESSION['idUtilisateur'] ?? 0);
        if ($self && $self === $id) $resp(false, null, 'Vous ne pouvez pas désactiver votre propre compte');
        $pdo->prepare("UPDATE user SET actif = 1 - actif WHERE idUtilisateur = ?")->execute([$id]);
        $newState = (int)$pdo->query("SELECT actif FROM user WHERE idUtilisateur = $id")->fetchColumn();
        $resp(true, null, $newState ? 'Compte activé' : 'Compte désactivé', ['actif' => $newState]);
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        if (session_status() === PHP_SESSION_NONE) session_start();
        $self = (int)($_SESSION['user']['idUtilisateur'] ?? $_SESSION['idUtilisateur'] ?? 0);
        if ($self && $self === $id) $resp(false, null, 'Vous ne pouvez pas supprimer votre propre compte');
        $pdo->prepare("DELETE FROM user WHERE idUtilisateur = ?")->execute([$id]);
        $resp(true, null, 'Utilisateur supprimé');
    }

    if ($action === 'bulk_delete' || $action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ($_POST['ids'] ?? ''))));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        if (session_status() === PHP_SESSION_NONE) session_start();
        $self = (int)($_SESSION['user']['idUtilisateur'] ?? $_SESSION['idUtilisateur'] ?? 0);
        if ($self) $ids = array_values(array_filter($ids, fn($i) => $i !== $self));
        if (empty($ids)) $resp(false, null, 'Aucun utilisateur supprimable (votre propre compte exclu)');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM user WHERE idUtilisateur IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' utilisateur(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="search" id="userSearch" placeholder="Rechercher (nom, email, téléphone)...">
        </div>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelUser"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddUser"><i class="fa fa-plus"></i> Nouvel utilisateur</button>
        </div>
    </div>
    <div id="userList"></div>
</div>

<!-- ============ VIEW MODAL ============ -->
<div class="modal fade" id="viewModalUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa fa-user"></i> Détails de l'utilisateur</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vu_id">—</span></li>
                <li><span class="label">Nom</span><span class="value" id="vu_nom">—</span></li>
                <li><span class="label">Email</span><span class="value" id="vu_email">—</span></li>
                <li><span class="label">Téléphone</span><span class="value" id="vu_tel">—</span></li>
                <li><span class="label">Lieu</span><span class="value" id="vu_lieu">—</span></li>
                <li><span class="label">Rôle</span><span class="value" id="vu_role">—</span></li>
                <li><span class="label">Statut</span><span class="value" id="vu_actif">—</span></li>
                <li><span class="label">Dernière connexion</span><span class="value" id="vu_date">—</span></li>
                <li><span class="label">Tentatives</span><span class="value" id="vu_tent">—</span></li>
            </ul>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <button type="button" class="btn btn-secondary" id="vu_toggleBtn"><i class="fa fa-power-off"></i> Activer/Désactiver</button>
            <button type="button" class="btn btn-primary" id="vu_editBtn"><i class="fa fa-pencil"></i> Modifier</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <form id="addFormUser" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-user-plus"></i> Nouvel utilisateur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Nom <span class="field-required">*</span></label>
                        <input name="nom" class="form-control" maxlength="180" placeholder="Nom complet">
                    </div>
                    <div class="field-group">
                        <label>Email <span class="field-required">*</span></label>
                        <input name="email" type="email" class="form-control" placeholder="email@exemple.com">
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Téléphone</label>
                        <input name="tel" class="form-control" placeholder="+221 ...">
                    </div>
                    <div class="field-group">
                        <label>Lieu de résidence</label>
                        <input name="lieu" class="form-control" placeholder="Ville / quartier">
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Rôle <span class="field-required">*</span></label>
                        <select name="role" class="form-control">
                            <option value="utilisateur">Utilisateur</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Mot de passe <span class="field-required">*</span></label>
                        <input type="password" name="mdp" class="form-control" placeholder="Min. 6 caractères" autocomplete="new-password">
                    </div>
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
<div class="modal fade" id="editModalUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <form id="editFormUser" novalidate>
            <input type="hidden" name="id" id="eu_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier l'utilisateur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Nom <span class="field-required">*</span></label>
                        <input name="nom" id="eu_nom" class="form-control" maxlength="180">
                    </div>
                    <div class="field-group">
                        <label>Email <span class="field-required">*</span></label>
                        <input name="email" id="eu_email" type="email" class="form-control">
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Téléphone</label>
                        <input name="tel" id="eu_tel" class="form-control">
                    </div>
                    <div class="field-group">
                        <label>Lieu de résidence</label>
                        <input name="lieu" id="eu_lieu" class="form-control">
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Rôle <span class="field-required">*</span></label>
                        <select name="role" id="eu_role" class="form-control">
                            <option value="utilisateur">Utilisateur</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Nouveau mot de passe</label>
                        <input type="password" name="mdp" class="form-control" placeholder="Laisser vide pour ne pas changer" autocomplete="new-password">
                    </div>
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
    const BASE = 'accueil.php?page=users';
    const tableEl = document.getElementById('userList');
    const addRules = {
        nom:   { required: true, min: 2, max: 180 },
        email: { required: true, email: true },
        tel:   { tel: true },
        role:  { required: true },
        mdp:   { required: true, min: 6 }
    };
    const editRules = {
        nom:   { required: true, min: 2, max: 180 },
        email: { required: true, email: true },
        tel:   { tel: true },
        role:  { required: true }
    };

    async function loadUser() {
        tableLoading(tableEl, true);
        const search = document.getElementById('userSearch').value;
        const { text } = await crudFetch(BASE + '&action=fetch&search=' + encodeURIComponent(search));
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('userSearch').addEventListener('input', () => {
        clearTimeout(window._sUserT);
        window._sUserT = setTimeout(loadUser, 250);
    });

    document.getElementById('openAddUser').onclick = () => {
        const form = document.getElementById('addFormUser');
        form.reset();
        clearFormErrors(form);
        openModal('addModalUser');
    };

    function openEditUser(d) {
        const form = document.getElementById('editFormUser');
        form.reset();
        clearFormErrors(form);
        document.getElementById('eu_id').value = d.id;
        document.getElementById('eu_nom').value = d.nom || '';
        document.getElementById('eu_email').value = d.email || '';
        document.getElementById('eu_tel').value = d.tel || '';
        document.getElementById('eu_lieu').value = d.lieu || '';
        document.getElementById('eu_role').value = d.role || 'utilisateur';
        openModal('editModalUser');
    }

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-user');
        const edit = e.target.closest('.edit-user');
        const del  = e.target.closest('.delete-user');

        if (view) {
            const d = view.dataset;
            document.getElementById('vu_id').textContent = '#' + d.id;
            document.getElementById('vu_nom').textContent = d.nom || '—';
            document.getElementById('vu_email').textContent = d.email || '—';
            document.getElementById('vu_tel').textContent = d.tel || '—';
            document.getElementById('vu_lieu').textContent = d.lieu || '—';
            document.getElementById('vu_role').innerHTML = d.role === 'admin'
                ? "<span class='badge bg-primary'>Admin</span>"
                : "<span class='badge bg-slate'>Utilisateur</span>";
            document.getElementById('vu_actif').innerHTML = (d.actif === '1' || d.actif === 1)
                ? "<span class='badge bg-success'>Actif</span>"
                : "<span class='badge bg-danger'>Inactif</span>";
            document.getElementById('vu_date').textContent = d.date || '—';
            document.getElementById('vu_tent').textContent = d.tent || '0';
            document.getElementById('vu_editBtn').onclick = () => {
                hideModal('viewModalUser');
                setTimeout(() => openEditUser(d), 250);
            };
            document.getElementById('vu_toggleBtn').onclick = async () => {
                const { json } = await crudFetch(BASE + '&action=toggle_actif&id=' + d.id);
                if (json && json.success) { toast('success', json.message); hideModal('viewModalUser'); loadUser(); }
                else toast('error', json?.message || 'Erreur');
            };
            openModal('viewModalUser');
        }
        if (edit) openEditUser(edit.dataset);
        if (del) {
            confirmDelete({ message: `Supprimer l'utilisateur "${del.dataset.nom}" ?` }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadUser(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    document.getElementById('addFormUser').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, addRules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalUser'); loadUser(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormUser').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, editRules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalUser'); loadUser(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allUser') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelUser').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un utilisateur');
        confirmDelete({ message: `Supprimer ${ids.length} utilisateur(s) ?` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=bulk_delete&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadUser(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadUser();
})();
</script>
