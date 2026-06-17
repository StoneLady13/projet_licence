<?php
require_once "config/database.php";
if (session_status() === PHP_SESSION_NONE) session_start();

/* ================= AJAX BACKEND ================= */
if (isset($_GET['action'])) {
    $action = $_GET['action'];

    /* ---- FETCH liste (HTML) ---- */
    if ($action === 'fetch') {
        header('Content-Type: text/html; charset=utf-8');
        $search = $_GET['search'] ?? '';
        $type   = $_GET['type']   ?? '';
        $where = "1=1";
        $params = [':s' => "%$search%"];
        $where .= " AND (c.nomClient LIKE :s OR c.telephone LIKE :s OR c.email LIKE :s OR c.ninea LIKE :s)";
        if ($type === 'particulier' || $type === 'entreprise') {
            $where .= " AND c.typeClient = :t";
            $params[':t'] = $type;
        }
        $stmt = $pdo->prepare("
            SELECT c.*,
                   (SELECT COUNT(*) FROM vente v WHERE v.idClient = c.idClient) AS nbVentes,
                   (SELECT COALESCE(SUM(v.totalTTC),0) FROM vente v WHERE v.idClient = c.idClient) AS volumeTtc,
                   (SELECT COALESCE(SUM(v.resteAPayer),0) FROM vente v WHERE v.idClient = c.idClient) AS reste
            FROM client c
            WHERE $where
            ORDER BY c.idClient DESC
        ");
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        if (empty($items)) {
            echo '<div class="empty"><i class="fa fa-user-plus"></i>Aucun client. Cliquez sur « Nouveau client » pour commencer.</div>';
            exit;
        }

        echo '<div class="table-wrap" style="border:0;border-radius:0;border-top:1px solid var(--slate-200);">';
        echo '<table class="table"><thead><tr>';
        echo '<th style="width:36px;"><input type="checkbox" id="allClient"></th>';
        echo '<th>ID</th><th>Client</th><th>Type</th><th>Téléphone</th><th>Email</th>';
        echo '<th>Ventes</th><th>Volume</th><th>Solde dû</th>';
        echo '<th style="width:170px;text-align:right;">Actions</th></tr></thead><tbody>';

        foreach ($items as $c) {
            $id      = (int)$c['idClient'];
            $nom     = htmlspecialchars($c['nomClient'] ?? '');
            $tel     = htmlspecialchars($c['telephone'] ?? '');
            $email   = htmlspecialchars($c['email'] ?? '');
            $adresse = htmlspecialchars($c['adresse'] ?? '');
            $tcli    = $c['typeClient'] ?? 'particulier';
            $ninea   = htmlspecialchars($c['ninea'] ?? '');
            $rc      = htmlspecialchars($c['rc'] ?? '');
            $notes   = htmlspecialchars($c['notes'] ?? '');
            $nbV     = (int)$c['nbVentes'];
            $vol     = (float)$c['volumeTtc'];
            $reste   = (float)$c['reste'];
            $letter  = strtoupper(mb_substr($nom, 0, 1));
            $typeBadge = $tcli === 'entreprise'
                ? "<span class='badge bg-primary'>Entreprise</span>"
                : "<span class='badge bg-slate'>Particulier</span>";
            $resteBadge = $reste > 0
                ? "<span class='badge bg-warning'>" . number_format($reste,0,',',' ') . " FCFA</span>"
                : "<span class='text-muted'>—</span>";

            $data = "data-id='$id' data-nom=\"$nom\" data-tel=\"$tel\" data-email=\"$email\" data-adresse=\"$adresse\" data-type='$tcli' data-ninea=\"$ninea\" data-rc=\"$rc\" data-notes=\"$notes\"";

            echo "<tr>
                <td><input type='checkbox' class='cb' value='$id'></td>
                <td><span class='badge bg-slate'>#$id</span></td>
                <td><div class='flex-row'><span class='avatar' style='width:32px;height:32px;font-size:12px;'>$letter</span><b>$nom</b></div></td>
                <td>$typeBadge</td>
                <td>" . ($tel ?: '<span class="text-muted">—</span>') . "</td>
                <td>" . ($email ?: '<span class="text-muted">—</span>') . "</td>
                <td><span class='badge bg-info'>$nbV</span></td>
                <td><b>" . number_format($vol,0,',',' ') . " FCFA</b></td>
                <td>$resteBadge</td>
                <td style='text-align:right;white-space:nowrap;'>
                    <button class='btn btn-ghost btn-icon btn-sm view-cli' title='Détails & historique' $data><i class='fa fa-eye'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm edit-cli' title='Modifier' $data><i class='fa fa-pencil'></i></button>
                    <button class='btn btn-ghost btn-icon btn-sm delete-cli' title='Supprimer' data-id='$id' data-nom=\"$nom\" data-nb='$nbV'><i class='fa fa-trash text-danger'></i></button>
                </td>
            </tr>";
        }
        echo '</tbody></table></div>';
        exit;
    }

    /* ---- HISTORIQUE D'ACHAT (HTML) ---- */
    if ($action === 'historique') {
        header('Content-Type: text/html; charset=utf-8');
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { echo '<div class="empty">Client introuvable.</div>'; exit; }

        $stmt = $pdo->prepare("
            SELECT v.idVente, v.numFacture, v.dateVente, v.totalTTC, v.acompte, v.resteAPayer,
                   v.statut, v.modePaiement,
                   (SELECT COUNT(*) FROM ligne_vente lv WHERE lv.idVente = v.idVente) AS nbArticles
            FROM vente v
            WHERE v.idClient = ?
            ORDER BY v.dateVente DESC
        ");
        $stmt->execute([$id]);
        $ventes = $stmt->fetchAll();

        if (empty($ventes)) {
            echo '<div class="empty"><i class="fa fa-history"></i>Aucun achat pour ce client.</div>';
            exit;
        }

        echo '<table class="table"><thead><tr>';
        echo '<th>Facture</th><th>Date</th><th>Articles</th><th>Total</th><th>Reste</th><th>Statut</th><th></th>';
        echo '</tr></thead><tbody>';
        foreach ($ventes as $v) {
            $num = htmlspecialchars($v['numFacture'] ?: ('#' . $v['idVente']));
            $date = htmlspecialchars($v['dateVente']);
            $statutMap = [
                'payee'                => "<span class='badge bg-success'>Payée</span>",
                'partiellement_payee'  => "<span class='badge bg-warning'>Partielle</span>",
                'impayee'              => "<span class='badge bg-danger'>Impayée</span>",
                'annulee'              => "<span class='badge bg-slate'>Annulée</span>",
            ];
            $statutBadge = $statutMap[$v['statut']] ?? "<span class='badge bg-slate'>—</span>";
            $reste = (float)$v['resteAPayer'];
            $resteCell = $reste > 0
                ? "<b class='text-warning'>" . number_format($reste,0,',',' ') . "</b>"
                : "<span class='text-muted'>—</span>";
            echo "<tr>
                <td><b>$num</b></td>
                <td class='text-muted'>$date</td>
                <td><span class='badge bg-info'>{$v['nbArticles']} art.</span></td>
                <td><b class='text-success'>" . number_format($v['totalTTC'],0,',',' ') . " FCFA</b></td>
                <td>$resteCell</td>
                <td>$statutBadge</td>
                <td style='text-align:right;'>
                    <a href='accueil.php?page=facture&id={$v['idVente']}' target='_blank' class='btn btn-ghost btn-sm'><i class='fa fa-print'></i></a>
                </td>
            </tr>";
        }
        echo '</tbody></table>';
        exit;
    }

    /* ---- JSON helpers ---- */
    header('Content-Type: application/json; charset=utf-8');
    $resp = function($s, $e = null, $m = null, $d = null) {
        echo json_encode(['success'=>$s,'errors'=>$e,'message'=>$m,'data'=>$d]); exit;
    };
    $post = fn($k) => trim($_POST[$k] ?? '');

    $validate = function() use ($post) {
        $err = [];
        if ($post('nom') === '') $err['nom'] = 'Le nom est requis';
        elseif (mb_strlen($post('nom')) < 2) $err['nom'] = 'Au moins 2 caractères';
        elseif (mb_strlen($post('nom')) > 180) $err['nom'] = 'Maximum 180 caractères';
        if ($post('email') !== '' && !filter_var($post('email'), FILTER_VALIDATE_EMAIL))
            $err['email'] = 'Email invalide';
        if ($post('tel') !== '' && !preg_match('/^[0-9+\s().-]{6,}$/', $post('tel')))
            $err['tel'] = 'Téléphone invalide';
        $type = $post('type');
        if ($type !== '' && !in_array($type, ['particulier','entreprise']))
            $err['type'] = 'Type invalide';
        return $err;
    };

    if ($action === 'add') {
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $stmt = $pdo->prepare("INSERT INTO client (nomClient, telephone, email, adresse, typeClient, ninea, rc, notes)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $post('nom'),
            $post('tel') ?: null,
            $post('email') ?: null,
            $post('adresse') ?: null,
            $post('type') ?: 'particulier',
            $post('ninea') ?: null,
            $post('rc') ?: null,
            $post('notes') ?: null,
        ]);
        $resp(true, null, 'Client ajouté', ['id' => $pdo->lastInsertId()]);
    }

    if ($action === 'update') {
        if (!ctype_digit($post('id'))) $resp(false, null, 'ID invalide');
        $errors = $validate();
        if (!empty($errors)) $resp(false, $errors);
        $stmt = $pdo->prepare("UPDATE client SET nomClient=?, telephone=?, email=?, adresse=?,
                              typeClient=?, ninea=?, rc=?, notes=? WHERE idClient=?");
        $stmt->execute([
            $post('nom'),
            $post('tel') ?: null,
            $post('email') ?: null,
            $post('adresse') ?: null,
            $post('type') ?: 'particulier',
            $post('ninea') ?: null,
            $post('rc') ?: null,
            $post('notes') ?: null,
            (int)$post('id'),
        ]);
        $resp(true, null, 'Client mis à jour');
    }

    if ($action === 'delete') {
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) $resp(false, null, 'ID invalide');
        $nbV = (int)$pdo->query("SELECT COUNT(*) FROM vente WHERE idClient = $id")->fetchColumn();
        if ($nbV > 0) {
            // On détache plutôt que de supprimer les ventes
            $pdo->prepare("UPDATE vente SET idClient = NULL WHERE idClient = ?")->execute([$id]);
        }
        $pdo->prepare("DELETE FROM client WHERE idClient = ?")->execute([$id]);
        $resp(true, null, $nbV > 0 ? "Client supprimé ($nbV vente(s) détachée(s))" : 'Client supprimé');
    }

    if ($action === 'deleteSelected') {
        $ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
        if (empty($ids)) $resp(false, null, 'Aucun ID');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE vente SET idClient = NULL WHERE idClient IN ($in)")->execute($ids);
        $pdo->prepare("DELETE FROM client WHERE idClient IN ($in)")->execute($ids);
        $resp(true, null, count($ids) . ' client(s) supprimé(s)');
    }

    $resp(false, null, 'Action inconnue');
}
?>

<!-- ============ TOOLBAR ============ -->
<div class="card">
    <div class="card-header-flex" style="gap:12px;flex-wrap:wrap;">
        <div class="search" style="margin:0;flex:1;min-width:240px;">
            <i class="fa fa-search"></i>
            <input type="text" id="searchClient" placeholder="Rechercher (nom, téléphone, email, NINEA)...">
        </div>
        <select id="filterType" class="form-control" style="max-width:200px;">
            <option value="">Tous les types</option>
            <option value="particulier">Particuliers</option>
            <option value="entreprise">Entreprises</option>
        </select>
        <div class="page-actions">
            <button class="btn btn-secondary btn-sm" id="bulkDelClient"><i class="fa fa-trash"></i> Supprimer la sélection</button>
            <button class="btn btn-primary btn-sm" id="openAddClient"><i class="fa fa-plus"></i> Nouveau client</button>
        </div>
    </div>
    <div id="tableClient"></div>
</div>

<!-- ============ VIEW MODAL (détails + historique) ============ -->
<div class="modal fade modal-dialog-detail" id="viewModalClient" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <div class="modal-header">
            <div class="flex-row" style="gap:12px;">
                <span class="stat-icon icon-tile-brand" style="margin:0;width:36px;height:36px;font-size:14px;border-radius:10px;"><i class="fa fa-user"></i></span>
                <h5 class="modal-title">Détails du client</h5>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <ul class="detail-list">
                <li><span class="label">ID</span><span class="value" id="vc_id">—</span></li>
                <li><span class="label">Nom</span><span class="value" id="vc_nom">—</span></li>
                <li><span class="label">Type</span><span class="value" id="vc_type">—</span></li>
                <li><span class="label">Téléphone</span><span class="value" id="vc_tel">—</span></li>
                <li><span class="label">Email</span><span class="value" id="vc_email">—</span></li>
                <li><span class="label">Adresse</span><span class="value" id="vc_adresse">—</span></li>
                <li id="vc_ninea_row" style="display:none;"><span class="label">NINEA</span><span class="value" id="vc_ninea">—</span></li>
                <li id="vc_rc_row" style="display:none;"><span class="label">RC</span><span class="value" id="vc_rc">—</span></li>
                <li><span class="label">Notes</span><span class="value" id="vc_notes">—</span></li>
            </ul>

            <h6 style="margin:20px 0 10px 0;font-size:13px;color:var(--slate-600);text-transform:uppercase;letter-spacing:.5px;">
                <i class="fa fa-history"></i> Historique d'achat
            </h6>
            <div id="vc_historique" style="border:1px solid var(--slate-200);border-radius:10px;overflow:hidden;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            <button type="button" class="btn btn-primary" id="vc_editBtn"><i class="fa fa-pencil"></i> Modifier</button>
        </div>
    </div></div>
</div>

<!-- ============ ADD MODAL ============ -->
<div class="modal fade" id="addModalClient" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <form id="addFormClient" novalidate>
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-user-plus"></i> Nouveau client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Nom complet / Raison sociale <span class="field-required">*</span></label>
                        <input name="nom" class="form-control" placeholder="Nom du client" maxlength="180">
                    </div>
                    <div class="field-group">
                        <label>Type</label>
                        <select name="type" class="form-control type-switcher">
                            <option value="particulier">Particulier</option>
                            <option value="entreprise">Entreprise</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Téléphone</label>
                        <input name="tel" class="form-control" placeholder="+221 ...">
                    </div>
                    <div class="field-group">
                        <label>Email</label>
                        <input name="email" type="email" class="form-control" placeholder="email@exemple.com">
                    </div>
                </div>
                <div class="field-group">
                    <label>Adresse</label>
                    <input name="adresse" class="form-control" placeholder="Adresse">
                </div>
                <div class="grid grid-2 entreprise-only" style="display:none;">
                    <div class="field-group">
                        <label>NINEA</label>
                        <input name="ninea" class="form-control" placeholder="NINEA">
                    </div>
                    <div class="field-group">
                        <label>Registre du commerce</label>
                        <input name="rc" class="form-control" placeholder="RC">
                    </div>
                </div>
                <div class="field-group">
                    <label>Notes</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Notes internes (optionnel)"></textarea>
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
<div class="modal fade" id="editModalClient" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
        <form id="editFormClient" novalidate>
            <input type="hidden" name="id" id="ec_id">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-pencil"></i> Modifier le client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Nom <span class="field-required">*</span></label>
                        <input name="nom" id="ec_nom" class="form-control" maxlength="180">
                    </div>
                    <div class="field-group">
                        <label>Type</label>
                        <select name="type" id="ec_type" class="form-control type-switcher">
                            <option value="particulier">Particulier</option>
                            <option value="entreprise">Entreprise</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-2">
                    <div class="field-group">
                        <label>Téléphone</label>
                        <input name="tel" id="ec_tel" class="form-control">
                    </div>
                    <div class="field-group">
                        <label>Email</label>
                        <input name="email" id="ec_email" type="email" class="form-control">
                    </div>
                </div>
                <div class="field-group">
                    <label>Adresse</label>
                    <input name="adresse" id="ec_adresse" class="form-control">
                </div>
                <div class="grid grid-2 entreprise-only" style="display:none;">
                    <div class="field-group">
                        <label>NINEA</label>
                        <input name="ninea" id="ec_ninea" class="form-control">
                    </div>
                    <div class="field-group">
                        <label>Registre du commerce</label>
                        <input name="rc" id="ec_rc" class="form-control">
                    </div>
                </div>
                <div class="field-group">
                    <label>Notes</label>
                    <textarea name="notes" id="ec_notes" class="form-control" rows="2"></textarea>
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
    const BASE = 'accueil.php?page=clients';
    const tableEl = document.getElementById('tableClient');
    const rules = {
        nom:   { required: true, min: 2, max: 180 },
        email: { email: true },
        tel:   { tel: true }
    };

    function toggleEntrepriseFields(modalId, type) {
        const modal = document.getElementById(modalId);
        modal.querySelectorAll('.entreprise-only').forEach(el => {
            el.style.display = (type === 'entreprise') ? '' : 'none';
        });
    }

    async function loadClient() {
        tableLoading(tableEl, true);
        const search = document.getElementById('searchClient').value;
        const type = document.getElementById('filterType').value;
        const url = BASE + '&action=fetch&search=' + encodeURIComponent(search) + '&type=' + encodeURIComponent(type);
        const { text } = await crudFetch(url);
        tableEl.innerHTML = text;
        tableLoading(tableEl, false);
    }

    document.getElementById('searchClient').addEventListener('input', e => {
        clearTimeout(window._sCT);
        window._sCT = setTimeout(loadClient, 250);
    });
    document.getElementById('filterType').addEventListener('change', loadClient);

    document.getElementById('openAddClient').onclick = () => {
        const form = document.getElementById('addFormClient');
        form.reset();
        clearFormErrors(form);
        toggleEntrepriseFields('addModalClient', 'particulier');
        openModal('addModalClient');
    };

    /* Toggle entreprise fields */
    document.addEventListener('change', e => {
        if (e.target.classList.contains('type-switcher')) {
            const modal = e.target.closest('.modal');
            if (modal) toggleEntrepriseFields(modal.id, e.target.value);
        }
    });

    tableEl.addEventListener('click', async e => {
        const view = e.target.closest('.view-cli');
        const edit = e.target.closest('.edit-cli');
        const del  = e.target.closest('.delete-cli');

        if (view) {
            const d = view.dataset;
            document.getElementById('vc_id').textContent = '#' + d.id;
            document.getElementById('vc_nom').textContent = d.nom;
            document.getElementById('vc_type').innerHTML = d.type === 'entreprise'
                ? "<span class='badge bg-primary'>Entreprise</span>"
                : "<span class='badge bg-slate'>Particulier</span>";
            document.getElementById('vc_tel').textContent = d.tel || '—';
            document.getElementById('vc_email').textContent = d.email || '—';
            document.getElementById('vc_adresse').textContent = d.adresse || '—';
            document.getElementById('vc_notes').textContent = d.notes || '—';
            document.getElementById('vc_ninea_row').style.display = (d.type === 'entreprise') ? '' : 'none';
            document.getElementById('vc_rc_row').style.display = (d.type === 'entreprise') ? '' : 'none';
            document.getElementById('vc_ninea').textContent = d.ninea || '—';
            document.getElementById('vc_rc').textContent = d.rc || '—';

            const histEl = document.getElementById('vc_historique');
            histEl.innerHTML = '<div class="empty"><i class="fa fa-circle-o-notch fa-spin"></i> Chargement…</div>';
            const { text } = await crudFetch(BASE + '&action=historique&id=' + d.id);
            histEl.innerHTML = text;

            document.getElementById('vc_editBtn').onclick = () => {
                hideModal('viewModalClient');
                setTimeout(() => openEdit(d), 250);
            };
            openModal('viewModalClient');
        }
        if (edit) openEdit(edit.dataset);
        if (del) {
            const nbVentes = parseInt(del.dataset.nb || '0', 10);
            const extra = nbVentes > 0
                ? `\n⚠️ Ce client a ${nbVentes} vente(s) — elles seront conservées mais détachées.`
                : '';
            confirmDelete({
                message: `Supprimer définitivement "${del.dataset.nom}" ?${extra}`
            }, async (done) => {
                const { json } = await crudFetch(BASE + '&action=delete&id=' + del.dataset.id);
                if (json && json.success) { toast('success', json.message); loadClient(); done(); }
                else done(json?.message || 'Erreur');
            });
        }
    });

    function openEdit(d) {
        const form = document.getElementById('editFormClient');
        clearFormErrors(form);
        document.getElementById('ec_id').value = d.id;
        document.getElementById('ec_nom').value = d.nom;
        document.getElementById('ec_type').value = d.type || 'particulier';
        document.getElementById('ec_tel').value = d.tel || '';
        document.getElementById('ec_email').value = d.email || '';
        document.getElementById('ec_adresse').value = d.adresse || '';
        document.getElementById('ec_ninea').value = d.ninea || '';
        document.getElementById('ec_rc').value = d.rc || '';
        document.getElementById('ec_notes').value = d.notes || '';
        toggleEntrepriseFields('editModalClient', d.type || 'particulier');
        openModal('editModalClient');
    }

    document.getElementById('addFormClient').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=add', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('addModalClient'); loadClient(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    document.getElementById('editFormClient').addEventListener('submit', async e => {
        e.preventDefault();
        const form = e.target;
        if (!validateForm(form, rules)) return;
        const btn = form.querySelector('button[type="submit"]');
        btnLoader.on(btn);
        const { json } = await crudFetch(BASE + '&action=update', { method: 'POST', body: new FormData(form) });
        btnLoader.off(btn);
        if (json && json.success) { toast('success', json.message); hideModal('editModalClient'); loadClient(); }
        else if (json && json.errors) { setServerErrors(form, json.errors); toast('error', 'Corriger les erreurs'); }
        else toast('error', json?.message || 'Erreur');
    });

    tableEl.addEventListener('change', e => {
        if (e.target.id === 'allClient') tableEl.querySelectorAll('.cb').forEach(cb => cb.checked = e.target.checked);
    });
    document.getElementById('bulkDelClient').onclick = () => {
        const ids = [...tableEl.querySelectorAll('.cb:checked')].map(c => c.value);
        if (ids.length === 0) return toast('warning', 'Sélectionnez au moins un client');
        confirmDelete({ message: `Supprimer ${ids.length} client(s) ?\nLes ventes seront conservées mais détachées.` }, async (done) => {
            const { json } = await crudFetch(BASE + '&action=deleteSelected&ids=' + ids.join(','));
            if (json && json.success) { toast('success', json.message); loadClient(); done(); }
            else done(json?.message || 'Erreur');
        });
    };

    loadClient();
})();
</script>
