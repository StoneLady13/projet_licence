<?php
require_once "config/database.php";
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo "Vente introuvable."; exit; }

/* Vente + client + vendeur */
$stmt = $pdo->prepare("
    SELECT v.*, c.nomClient, c.telephone AS clientTel, c.email AS clientEmail, c.adresse AS clientAdresse,
           c.typeClient, c.ninea AS clientNinea, c.rc AS clientRc,
           u.nomUtilisateur
    FROM vente v
    LEFT JOIN client c ON v.idClient = c.idClient
    LEFT JOIN user u   ON v.idUtilisateur = u.idUtilisateur
    WHERE v.idVente = ?
");
$stmt->execute([$id]);
$v = $stmt->fetch();
if (!$v) { echo "Vente #$id introuvable."; exit; }

$lignes = $pdo->prepare("SELECT * FROM ligne_vente WHERE idVente = ? ORDER BY idLigne ASC");
$lignes->execute([$id]);
$lignes = $lignes->fetchAll();

/* Paramètres entreprise */
$params = [];
foreach ($pdo->query("SELECT cle, valeur FROM parametres_app") as $r) $params[$r['cle']] = $r['valeur'];
$ent = [
    'nom'       => $params['entreprise_nom']      ?? 'GEEK APPLI',
    'slogan'    => $params['entreprise_slogan']   ?? '',
    'adresse'   => $params['entreprise_adresse']  ?? '',
    'tel'       => $params['entreprise_telephone'] ?? '',
    'email'     => $params['entreprise_email']    ?? '',
    'site'      => $params['entreprise_site']     ?? '',
    'ninea'     => $params['entreprise_ninea']    ?? '',
    'rc'        => $params['entreprise_rc']       ?? '',
    'devise'    => $params['entreprise_devise']   ?? 'FCFA',
    'logo'      => $params['entreprise_logo']     ?? '',
    'mention'   => $params['facture_mention_legale'] ?? '',
];
$devise = $ent['devise'];
$modeMap = [
    'especes'      => 'Espèces',
    'mobile_money' => 'Mobile Money',
    'virement'     => 'Virement',
    'cheque'       => 'Chèque',
    'credit'       => 'Crédit',
];
function fmt($n) { return number_format($n, 0, ',', ' '); }
$logoExists = $ent['logo'] && file_exists(__DIR__ . '/../' . $ent['logo']);
$isCancelled = $v['statut'] === 'annulee';
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Facture <?= htmlspecialchars($v['numFacture'] ?: '#'.$v['idVente']) ?></title>
<style>
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; }
    body {
        margin: 0; padding: 0;
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
        font-size: 12px; color: #1e293b; background: #f1f5f9;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    .toolbar {
        background: #0f172a; color: #fff; padding: 12px 24px;
        display: flex; gap: 12px; align-items: center; justify-content: flex-end;
    }
    .toolbar a, .toolbar button {
        background: #4f46e5; color: #fff; border: 0;
        padding: 8px 16px; border-radius: 8px; font-size: 13px; cursor: pointer;
        text-decoration: none; font-weight: 600;
        display: inline-flex; align-items: center; gap: 6px;
    }
    .toolbar .btn-back { background: rgba(255,255,255,.1); }
    .toolbar button:hover, .toolbar a:hover { opacity: .9; }

    .sheet {
        max-width: 210mm;
        min-height: 297mm;
        margin: 20px auto;
        background: #fff;
        padding: 30mm 18mm 18mm 18mm;
        box-shadow: 0 2px 30px rgba(15,23,42,.08);
        position: relative;
    }
    .header {
        display: flex; justify-content: space-between; align-items: flex-start;
        border-bottom: 3px solid #4f46e5; padding-bottom: 16px; margin-bottom: 24px;
    }
    .brand { display: flex; gap: 16px; align-items: center; }
    .brand img { max-height: 70px; max-width: 140px; }
    .brand-text h1 { margin: 0; font-size: 22px; color: #0f172a; }
    .brand-text .slogan { font-size: 11px; color: #64748b; margin-top: 2px; }
    .brand-text .meta { font-size: 10.5px; color: #475569; margin-top: 8px; line-height: 1.5; }

    .facture-info { text-align: right; }
    .facture-info .doc-type {
        display: inline-block; background: #4f46e5; color: #fff;
        padding: 4px 12px; border-radius: 6px; font-size: 11px; letter-spacing: 1px;
        font-weight: 700; text-transform: uppercase;
    }
    .facture-info .num { font-size: 18px; font-weight: 800; margin-top: 8px; color: #0f172a; }
    .facture-info .date { font-size: 11px; color: #64748b; margin-top: 4px; }
    .facture-info .statut {
        display: inline-block; margin-top: 6px;
        padding: 3px 10px; border-radius: 4px; font-size: 10px; font-weight: 700;
    }
    .statut-payee { background: #d1fae5; color: #065f46; }
    .statut-partielle { background: #fef3c7; color: #92400e; }
    .statut-impayee { background: #fee2e2; color: #991b1b; }
    .statut-annulee { background: #e2e8f0; color: #475569; }

    /* Watermark "ANNULÉE" */
    .watermark {
        position: absolute; inset: 0;
        display: flex; align-items: center; justify-content: center;
        pointer-events: none; z-index: 10;
    }
    .watermark span {
        font-size: 130px; font-weight: 900;
        color: rgba(239, 68, 68, .12); border: 8px solid rgba(239, 68, 68, .12);
        padding: 10px 30px; transform: rotate(-25deg);
        letter-spacing: 8px;
    }

    /* Client */
    .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
    .party { background: #f8fafc; border-radius: 10px; padding: 14px 16px; }
    .party h6 {
        margin: 0 0 8px 0; font-size: 10px; color: #64748b;
        letter-spacing: 1px; text-transform: uppercase; font-weight: 700;
    }
    .party .name { font-weight: 700; font-size: 14px; color: #0f172a; }
    .party .lines { font-size: 11px; color: #475569; margin-top: 4px; line-height: 1.6; }

    /* Table */
    table.lignes { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    table.lignes thead th {
        background: #0f172a; color: #fff; padding: 10px 12px;
        text-align: left; font-size: 11px; font-weight: 600;
        text-transform: uppercase; letter-spacing: .5px;
    }
    table.lignes thead th:nth-child(2),
    table.lignes thead th:nth-child(3),
    table.lignes thead th:nth-child(4) { text-align: right; }
    table.lignes tbody td {
        padding: 10px 12px; border-bottom: 1px solid #e2e8f0; font-size: 12px;
    }
    table.lignes tbody td:nth-child(2),
    table.lignes tbody td:nth-child(3),
    table.lignes tbody td:nth-child(4) { text-align: right; }
    table.lignes tbody tr:last-child td { border-bottom: 0; }

    /* Totaux */
    .totals-wrap { display: flex; justify-content: flex-end; }
    .totals { width: 50%; max-width: 320px; }
    .totals .row {
        display: flex; justify-content: space-between;
        padding: 8px 12px; font-size: 12px;
    }
    .totals .row.muted { color: #64748b; }
    .totals .row.grand {
        background: #4f46e5; color: #fff;
        font-size: 14px; font-weight: 700; padding: 12px;
        border-radius: 8px; margin-top: 6px;
    }
    .totals .row.danger { color: #991b1b; }
    .totals .row.success { color: #065f46; font-weight: 700; }
    .totals .row.warning { color: #92400e; font-weight: 700; }

    /* Footer */
    .footer-info {
        margin-top: 30px;
        display: grid; grid-template-columns: 1fr 1fr; gap: 20px;
    }
    .footer-info .signature { text-align: center; }
    .footer-info .signature .label { font-size: 10px; color: #64748b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 60px; }
    .footer-info .signature .line { border-top: 1px solid #94a3b8; padding-top: 4px; font-size: 11px; }

    .legal {
        margin-top: 24px; padding-top: 14px;
        border-top: 1px solid #e2e8f0;
        font-size: 10.5px; color: #64748b; line-height: 1.6; text-align: center;
    }

    .observations {
        background: #fef3c7; padding: 10px 14px; border-radius: 8px;
        font-size: 11.5px; margin-top: 14px;
    }
    .observations b { color: #92400e; }

    /* Print */
    @media print {
        body { background: #fff; }
        .toolbar { display: none !important; }
        .sheet { box-shadow: none; margin: 0; padding: 14mm; }
    }
</style>
</head>
<body>

<div class="toolbar">
    <a href="javascript:history.back()" class="btn-back">
        <i style="display:inline-block;width:6px;height:6px;border-left:2px solid #fff;border-bottom:2px solid #fff;transform:rotate(45deg);margin-right:4px;"></i>
        Retour
    </a>
    <button onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>
</div>

<div class="sheet">

    <?php if ($isCancelled): ?>
    <div class="watermark"><span>ANNULÉE</span></div>
    <?php endif; ?>

    <!-- HEADER : entreprise + n° facture -->
    <div class="header">
        <div class="brand">
            <?php if ($logoExists): ?>
            <img src="<?= htmlspecialchars('../' . $ent['logo']) ?>" alt="Logo">
            <?php endif; ?>
            <div class="brand-text">
                <h1><?= htmlspecialchars($ent['nom']) ?></h1>
                <?php if ($ent['slogan']): ?>
                <div class="slogan"><?= htmlspecialchars($ent['slogan']) ?></div>
                <?php endif; ?>
                <div class="meta">
                    <?php if ($ent['adresse']): ?><?= htmlspecialchars($ent['adresse']) ?><br><?php endif; ?>
                    <?php
                    $contact = array_filter([$ent['tel'], $ent['email'], $ent['site']]);
                    if ($contact) echo htmlspecialchars(implode(' · ', $contact)) . '<br>';
                    ?>
                    <?php
                    $legal = array_filter([
                        $ent['ninea'] ? 'NINEA: ' . $ent['ninea'] : null,
                        $ent['rc']    ? 'RC: '    . $ent['rc']    : null,
                    ]);
                    if ($legal) echo htmlspecialchars(implode(' · ', $legal));
                    ?>
                </div>
            </div>
        </div>

        <div class="facture-info">
            <div class="doc-type">Facture</div>
            <div class="num"><?= htmlspecialchars($v['numFacture'] ?: '#'.$v['idVente']) ?></div>
            <div class="date">Émise le <?= htmlspecialchars(date('d/m/Y H:i', strtotime($v['dateVente']))) ?></div>
            <?php
            $statutClassMap = [
                'payee'               => 'statut-payee',
                'partiellement_payee' => 'statut-partielle',
                'impayee'             => 'statut-impayee',
                'annulee'             => 'statut-annulee',
            ];
            $statutLabelMap = [
                'payee'               => 'PAYÉE',
                'partiellement_payee' => 'PARTIELLE',
                'impayee'             => 'IMPAYÉE',
                'annulee'             => 'ANNULÉE',
            ];
            $statutClass = $statutClassMap[$v['statut']] ?? '';
            $statutLabel = $statutLabelMap[$v['statut']] ?? '';
            ?>
            <div class="statut <?= $statutClass ?>"><?= $statutLabel ?></div>
        </div>
    </div>

    <!-- PARTIES : vendeur (info) + client -->
    <div class="parties">
        <div class="party">
            <h6>Vendeur</h6>
            <div class="name"><?= htmlspecialchars($v['nomUtilisateur'] ?? '—') ?></div>
            <div class="lines"><?= htmlspecialchars($ent['nom']) ?></div>
        </div>
        <div class="party">
            <h6>Client</h6>
            <div class="name"><?= htmlspecialchars($v['nomClient'] ?: 'Client de passage') ?></div>
            <div class="lines">
                <?php if (!empty($v['clientAdresse'])): ?><?= htmlspecialchars($v['clientAdresse']) ?><br><?php endif; ?>
                <?php
                $cContact = array_filter([$v['clientTel'] ?? null, $v['clientEmail'] ?? null]);
                if ($cContact) echo htmlspecialchars(implode(' · ', $cContact)) . '<br>';
                ?>
                <?php if (!empty($v['clientNinea'])): ?>NINEA: <?= htmlspecialchars($v['clientNinea']) ?><?php if (!empty($v['clientRc'])): ?> · <?php endif; endif; ?>
                <?php if (!empty($v['clientRc'])): ?>RC: <?= htmlspecialchars($v['clientRc']) ?><?php endif; ?>
            </div>
        </div>
    </div>

    <!-- LIGNES -->
    <table class="lignes">
        <thead>
            <tr>
                <th>Désignation</th>
                <th>Qté</th>
                <th>P.U. (<?= htmlspecialchars($devise) ?>)</th>
                <th>Total (<?= htmlspecialchars($devise) ?>)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($lignes as $l): ?>
            <tr>
                <td><?= htmlspecialchars($l['libelleProduit']) ?></td>
                <td><?= (int)$l['quantite'] ?></td>
                <td><?= fmt($l['prixUnitaire']) ?></td>
                <td><b><?= fmt($l['montantLigne']) ?></b></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- TOTAUX -->
    <div class="totals-wrap">
        <div class="totals">
            <div class="row muted">
                <span>Sous-total</span>
                <span><?= fmt($v['sousTotal']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <?php if ($v['remise'] > 0): ?>
            <div class="row danger">
                <span>Remise<?= $v['tauxRemise'] > 0 ? ' (' . rtrim(rtrim(number_format($v['tauxRemise'],2,'.',''),'0'),'.') . '%)' : '' ?></span>
                <span>- <?= fmt($v['remise']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <?php endif; ?>
            <?php if ($v['tauxTva'] > 0): ?>
            <div class="row muted">
                <span>Total HT</span>
                <span><?= fmt($v['totalHT']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <div class="row muted">
                <span>TVA (<?= rtrim(rtrim(number_format($v['tauxTva'],2,'.',''),'0'),'.') ?>%)</span>
                <span><?= fmt($v['montantTva']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <?php endif; ?>
            <div class="row grand">
                <span>Total TTC</span>
                <span><?= fmt($v['totalTTC']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <?php if ($v['acompte'] > 0): ?>
            <div class="row success">
                <span>Acompte versé (<?= htmlspecialchars($modeMap[$v['modePaiement']] ?? '—') ?>)</span>
                <span><?= fmt($v['acompte']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <div class="row warning">
                <span>Reste à payer</span>
                <span><?= fmt($v['resteAPayer']) ?> <?= htmlspecialchars($devise) ?></span>
            </div>
            <?php elseif ($v['statut'] === 'payee'): ?>
            <div class="row success" style="text-align:center;justify-content:center;">
                ✓ Payée intégralement en <?= htmlspecialchars($modeMap[$v['modePaiement']] ?? '—') ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($v['observations']): ?>
    <div class="observations"><b>Observations :</b> <?= nl2br(htmlspecialchars($v['observations'])) ?></div>
    <?php endif; ?>

    <!-- SIGNATURE -->
    <div class="footer-info">
        <div class="signature">
            <div class="label">Signature & Cachet (Vendeur)</div>
            <div class="line"><?= htmlspecialchars($ent['nom']) ?></div>
        </div>
        <div class="signature">
            <div class="label">Signature (Client)</div>
            <div class="line"><?= htmlspecialchars($v['nomClient'] ?: 'Client') ?></div>
        </div>
    </div>

    <?php if ($ent['mention']): ?>
    <div class="legal"><?= nl2br(htmlspecialchars($ent['mention'])) ?></div>
    <?php else: ?>
    <div class="legal">Merci pour votre confiance. — <?= htmlspecialchars($ent['nom']) ?></div>
    <?php endif; ?>

</div>

<script>
    // Auto-impression si paramètre print=1 dans l'URL
    if (new URLSearchParams(location.search).get('print') === '1') {
        setTimeout(() => window.print(), 300);
    }
</script>

</body>
</html>
