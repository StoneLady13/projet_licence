/* AI Chat — panneau slide-out + FAB pour discuter avec l'assistant IA */
(function() {
    'use strict';

    let panel, body, form, txt, sendBtn, fab;
    let history = [];

    function ensureDOM() {
        if (panel) return;
        panel = document.createElement('aside');
        panel.className = 'ai-chat';
        panel.innerHTML = `
            <div class="ai-chat-header">
                <span class="ai-mark"><i class="fa fa-magic"></i></span>
                <div class="ai-chat-title">
                    <h4>Assistant IA</h4>
                    <p>Connecté à vos données</p>
                </div>
                <button class="icon-btn" id="aiClose" aria-label="Fermer"><i class="fa fa-times"></i></button>
            </div>
            <div class="ai-chat-body" id="aiChatBody"></div>
            <div class="ai-chat-suggestions" id="aiChatSugg"></div>
            <div class="ai-chat-input-wrap">
                <form class="ai-chat-input" id="aiChatForm">
                    <textarea placeholder="Pose une question…" rows="1" required></textarea>
                    <button type="submit" class="ai-chat-send" aria-label="Envoyer"><i class="fa fa-paper-plane"></i></button>
                </form>
            </div>
        `;
        document.body.appendChild(panel);

        fab = document.createElement('button');
        fab.className = 'ai-fab';
        fab.setAttribute('aria-label', 'Assistant IA');
        fab.title = 'Assistant IA';
        fab.innerHTML = '<i class="fa fa-magic"></i>';
        fab.addEventListener('click', toggle);
        document.body.appendChild(fab);

        body = panel.querySelector('#aiChatBody');
        form = panel.querySelector('#aiChatForm');
        txt = form.querySelector('textarea');
        sendBtn = form.querySelector('button');

        panel.querySelector('#aiClose').addEventListener('click', close);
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
        // Auto-resize textarea
        txt.addEventListener('input', () => {
            txt.style.height = 'auto';
            txt.style.height = Math.min(txt.scrollHeight, 120) + 'px';
        });

        // ESC pour fermer
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && panel.classList.contains('open')) close();
        });

        // Premier message + suggestions
        addMsg('assistant', "Bonjour ! Je suis l'assistant IA de votre entreprise. Posez-moi une question sur votre activité — CA, stock, marges, anomalies…");
        loadSuggestions();
    }

    function open() {
        ensureDOM();
        panel.classList.add('open');
        setTimeout(() => txt && txt.focus(), 200);
    }
    function close() { if (panel) panel.classList.remove('open'); }
    function toggle() { panel && panel.classList.contains('open') ? close() : open(); }
    window.openAIChat = open;
    window.toggleAIChat = toggle;

    function addMsg(role, text) {
        const el = document.createElement('div');
        el.className = 'ai-msg ' + role;
        const avatar = role === 'assistant'
            ? '<div class="ai-msg-avatar"><i class="fa fa-magic"></i></div>'
            : '';
        el.innerHTML = avatar + '<div class="ai-msg-bubble"></div>';
        el.querySelector('.ai-msg-bubble').textContent = text;
        body.appendChild(el);
        body.scrollTop = body.scrollHeight;
        history.push({ role, text });
        return el;
    }
    function addTyping() {
        const el = document.createElement('div');
        el.className = 'ai-msg assistant';
        el.id = 'aiTyping';
        el.innerHTML = '<div class="ai-msg-avatar"><i class="fa fa-magic"></i></div>'
            + '<div class="ai-msg-bubble ai-typing"><span></span><span></span><span></span></div>';
        body.appendChild(el);
        body.scrollTop = body.scrollHeight;
    }
    function removeTyping() { const t = document.getElementById('aiTyping'); if (t) t.remove(); }

    async function ask(q) {
        addMsg('user', q);
        txt.value = '';
        txt.style.height = 'auto';
        sendBtn.disabled = true;
        addTyping();
        try {
            const fd = new FormData();
            fd.append('question', q);
            const res = await fetch('accueil.php?page=ai_assistant&action=ask', { method: 'POST', body: fd });
            const data = await res.json();
            removeTyping();
            if (data.success) addMsg('assistant', data.answer);
            else addMsg('assistant', '⚠️ ' + (data.error || 'Erreur'));
        } catch (e) {
            removeTyping();
            addMsg('assistant', '⚠️ Erreur réseau');
        }
        sendBtn.disabled = false;
        txt.focus();
    }

    async function loadSuggestions() {
        try {
            const res = await fetch('accueil.php?page=ai_assistant&action=suggestions');
            const data = await res.json();
            if (!data.success) return;
            const wrap = panel.querySelector('#aiChatSugg');
            wrap.innerHTML = data.data.map(s => `<span class="ai-suggestion">${escapeHtml(s)}</span>`).join('');
            wrap.querySelectorAll('.ai-suggestion').forEach(el => {
                el.addEventListener('click', () => ask(el.textContent));
            });
        } catch (e) {}
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
})();
