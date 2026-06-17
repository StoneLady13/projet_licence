/* Notifications dropdown — chargement asynchrone */
(function() {
    'use strict';

    const bell = document.getElementById('notifBell');
    const panel = document.getElementById('notifPanel');
    if (!bell || !panel) return;

    let loaded = false;

    bell.addEventListener('click', e => {
        e.stopPropagation();
        const open = panel.classList.toggle('open');
        if (open && !loaded) load();
    });
    document.addEventListener('click', e => {
        if (panel.classList.contains('open') && !panel.contains(e.target) && !bell.contains(e.target)) {
            panel.classList.remove('open');
        }
    });

    async function load() {
        const list = panel.querySelector('.notif-list');
        list.innerHTML = '<div class="notif-empty"><div class="spinner spinner-lg"></div></div>';
        try {
            const res = await fetch('accueil.php?page=notifications_api&action=list');
            const data = await res.json();
            if (!data.success || !data.data || data.data.length === 0) {
                list.innerHTML = '<div class="notif-empty"><i class="fa fa-bell-o"></i><div>Aucune notification</div></div>';
                return;
            }
            list.innerHTML = data.data.map(n => `
                <a href="${escapeAttr(n.url)}" class="notif-item ${n.unread ? 'unread' : ''}">
                    <span class="notif-icon ${escapeAttr(n.tile)}"><i class="fa ${escapeAttr(n.icon)}"></i></span>
                    <div class="notif-content">
                        <p class="notif-title">${escapeHtml(n.title)}</p>
                        <p class="notif-desc">${escapeHtml(n.desc)}</p>
                        <span class="notif-time">${escapeHtml(n.time || '')}</span>
                    </div>
                </a>
            `).join('');
            loaded = true;
        } catch (e) {
            list.innerHTML = '<div class="notif-empty">⚠️ Erreur de chargement</div>';
        }
    }

    function escapeHtml(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
    function escapeAttr(s) { return escapeHtml(s); }
})();
