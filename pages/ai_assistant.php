<?php
require_once "config/database.php";
require_once "includes/ai_service.php";

$ai = new AIService($pdo);

/* Endpoints AJAX */
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['action'] === 'ask') {
        $q = trim($_POST['question'] ?? '');
        if ($q === '') {
            echo json_encode(['success' => false, 'error' => 'Question vide']);
            exit;
        }
        // Latence simulée pour l'effet "thinking"
        usleep(400000); // 400ms
        $answer = $ai->respond($q);
        echo json_encode(['success' => true, 'answer' => $answer]);
        exit;
    }

    if ($_GET['action'] === 'suggestions') {
        echo json_encode(['success' => true, 'data' => $ai->suggestions()]);
        exit;
    }

    if ($_GET['action'] === 'insights') {
        echo json_encode(['success' => true, 'data' => $ai->dailyInsights()]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Action inconnue']);
    exit;
}

/* Vue page : conversation plein écran (en plus du panneau slide-out) */
$suggestions = $ai->suggestions();
$insights = $ai->dailyInsights();
?>

<div class="grid grid-3">
    <!-- Chat -->
    <div class="chart-card col-12" style="grid-column: span 2; padding: 0; overflow:hidden;">
        <div style="padding:18px 20px; border-bottom:1px solid var(--slate-100); display:flex; align-items:center; gap:12px;">
            <span style="width:40px;height:40px;border-radius:12px;background:linear-gradient(135deg,var(--brand-500),var(--brand-700));color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:16px;box-shadow:var(--shadow-red);">
                <i class="fa fa-magic"></i>
            </span>
            <div>
                <h3 style="margin:0;font-size:15px;font-weight:700;">Assistant IA — GEEK APPLI</h3>
                <p style="margin:2px 0 0;font-size:12px;color:var(--success);display:flex;align-items:center;gap:4px;">
                    <span style="width:6px;height:6px;border-radius:50%;background:var(--success);"></span>
                    Connecté à vos données en temps réel
                </p>
            </div>
        </div>

        <div id="aiPageBody" style="padding:20px; min-height:400px; max-height:60vh; overflow-y:auto; background:var(--slate-50); display:flex; flex-direction:column; gap:16px;">
            <div class="ai-msg assistant">
                <div class="ai-msg-avatar"><i class="fa fa-magic"></i></div>
                <div class="ai-msg-bubble">Bonjour ! Je suis l'assistant IA de votre entreprise. Je peux analyser vos ventes, marges, stocks, créances et anomalies en temps réel. Posez-moi une question ou choisissez une suggestion ci-dessous.</div>
            </div>
        </div>

        <div class="ai-chat-suggestions" style="border-top:1px solid var(--slate-100); padding: 12px 20px;">
            <?php foreach ($suggestions as $s): ?>
                <span class="ai-suggestion" data-q="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></span>
            <?php endforeach; ?>
        </div>

        <div style="padding:14px 20px 18px; border-top:1px solid var(--slate-100); background:#fff;">
            <form id="aiPageForm" class="ai-chat-input">
                <textarea name="question" placeholder="Pose ta question à l'IA…" rows="1" required></textarea>
                <button type="submit" class="ai-chat-send" aria-label="Envoyer"><i class="fa fa-paper-plane"></i></button>
            </form>
        </div>
    </div>

    <!-- Sidebar insights -->
    <div>
        <div class="card-header-flex" style="margin-bottom: 12px;">
            <div>
                <h3 class="card-title"><i class="fa fa-bolt"></i> Insights du jour</h3>
                <p class="card-sub">Détectés automatiquement</p>
            </div>
        </div>
        <?php foreach ($insights as $ins): ?>
        <div class="insight <?= htmlspecialchars($ins['severity']) ?>" style="margin-bottom:10px;">
            <div class="insight-head">
                <span class="insight-badge"><i class="fa <?= $ins['icon'] ?>"></i> <?= htmlspecialchars($ins['badge']) ?></span>
            </div>
            <h4 class="insight-title" style="font-size:13.5px;"><?= htmlspecialchars($ins['title']) ?></h4>
            <p class="insight-body" style="font-size:12.5px;"><?= htmlspecialchars($ins['body']) ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
(function(){
    const form = document.getElementById('aiPageForm');
    const body = document.getElementById('aiPageBody');
    const txt = form.querySelector('textarea');
    const sendBtn = form.querySelector('button');

    function addMsg(role, html) {
        const el = document.createElement('div');
        el.className = 'ai-msg ' + role;
        const avatar = role === 'assistant' ? '<div class="ai-msg-avatar"><i class="fa fa-magic"></i></div>' : '';
        el.innerHTML = avatar + '<div class="ai-msg-bubble"></div>';
        el.querySelector('.ai-msg-bubble').textContent = html; // textContent garde les sauts de ligne
        body.appendChild(el);
        body.scrollTop = body.scrollHeight;
        return el;
    }

    function addTyping() {
        const el = document.createElement('div');
        el.className = 'ai-msg assistant';
        el.id = 'aiTypingPage';
        el.innerHTML = '<div class="ai-msg-avatar"><i class="fa fa-magic"></i></div>'
            + '<div class="ai-msg-bubble ai-typing"><span></span><span></span><span></span></div>';
        body.appendChild(el);
        body.scrollTop = body.scrollHeight;
    }
    function removeTyping() {
        const t = document.getElementById('aiTypingPage');
        if (t) t.remove();
    }

    async function ask(q) {
        addMsg('user', q);
        txt.value = '';
        sendBtn.disabled = true;
        addTyping();
        try {
            const fd = new FormData();
            fd.append('question', q);
            const res = await fetch('accueil.php?page=ai_assistant&action=ask', { method: 'POST', body: fd });
            const data = await res.json();
            removeTyping();
            if (data.success) {
                addMsg('assistant', data.answer);
            } else {
                addMsg('assistant', '⚠️ ' + (data.error || 'Erreur'));
            }
        } catch (e) {
            removeTyping();
            addMsg('assistant', '⚠️ Erreur réseau');
        }
        sendBtn.disabled = false;
        txt.focus();
    }

    form.addEventListener('submit', e => {
        e.preventDefault();
        const q = txt.value.trim();
        if (q) ask(q);
    });

    txt.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            form.requestSubmit();
        }
    });

    document.querySelectorAll('.ai-suggestion').forEach(el => {
        el.addEventListener('click', () => ask(el.dataset.q));
    });
})();
</script>
