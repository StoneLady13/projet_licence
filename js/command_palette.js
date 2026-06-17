/* Command Palette (Cmd+K / Ctrl+K) — navigation rapide */
(function() {
    'use strict';

    const COMMANDS = [
        // Navigation principale
        { group: 'Navigation', label: 'Tableau de bord',           url: 'accueil.php',                              icon: 'fa-th-large' },
        { group: 'Navigation', label: 'Assistant IA',              url: 'accueil.php?page=ai_assistant',            icon: 'fa-magic' },
        { group: 'Navigation', label: 'Centre d\'exports',         url: 'accueil.php?page=exports',                 icon: 'fa-download' },

        // Stocks
        { group: 'Stocks', label: 'Produits',                       url: 'accueil.php?page=produits',                icon: 'fa-cube' },
        { group: 'Stocks', label: 'Tableau de bord stocks',         url: 'accueil.php?page=stocks_dash',             icon: 'fa-line-chart' },
        { group: 'Stocks', label: 'Entrées de stock',               url: 'accueil.php?page=stock_entrees',           icon: 'fa-arrow-down' },
        { group: 'Stocks', label: 'Mouvements de stock',            url: 'accueil.php?page=stock_mouvements',        icon: 'fa-exchange' },
        { group: 'Stocks', label: 'Fournisseurs',                   url: 'accueil.php?page=fournisseurs',            icon: 'fa-truck' },
        { group: 'Stocks', label: 'Paramètres stock',               url: 'accueil.php?page=stock_parametres',        icon: 'fa-sliders' },

        // Ventes
        { group: 'Ventes', label: 'Nouvelle vente',                 url: 'accueil.php?page=vente',                   icon: 'fa-shopping-bag' },
        { group: 'Ventes', label: 'Clients',                        url: 'accueil.php?page=clients',                 icon: 'fa-users' },

        // Finances
        { group: 'Finances', label: 'Tableau de bord finances',     url: 'accueil.php?page=finance_dash',            icon: 'fa-balance-scale' },
        { group: 'Finances', label: 'Revenus',                      url: 'accueil.php?page=revenus',                 icon: 'fa-arrow-up' },
        { group: 'Finances', label: 'Dépenses',                     url: 'accueil.php?page=depenses',                icon: 'fa-arrow-down' },

        // Autres
        { group: 'Autres', label: 'Dépannages',                     url: 'accueil.php?page=depannage',               icon: 'fa-wrench' },
        { group: 'Autres', label: 'Formations',                     url: 'accueil.php?page=formations',              icon: 'fa-graduation-cap' },

        // Admin
        { group: 'Administration', label: 'Utilisateurs',           url: 'accueil.php?page=users',                   icon: 'fa-user' },
        { group: 'Administration', label: 'Paramètres entreprise',  url: 'accueil.php?page=parametres_entreprise',   icon: 'fa-building' },

        // Actions
        { group: 'Actions', label: 'Basculer mode sombre / clair',  action: 'toggle-theme',                          icon: 'fa-moon-o' },
        { group: 'Actions', label: 'Ouvrir l\'assistant IA',        action: 'open-ai',                               icon: 'fa-magic' },
        { group: 'Actions', label: 'Mon profil',                    url: 'profile.php',                              icon: 'fa-user-circle' },
        { group: 'Actions', label: 'Déconnexion',                   url: 'logout.php',                               icon: 'fa-sign-out' },
    ];

    let backdrop, input, results, items = [], activeIdx = 0;

    function ensureDOM() {
        if (backdrop) return;
        backdrop = document.createElement('div');
        backdrop.className = 'cmdk-backdrop';
        backdrop.innerHTML = `
            <div class="cmdk" role="dialog" aria-label="Palette de commandes">
                <div class="cmdk-search">
                    <i class="fa fa-search"></i>
                    <input type="text" placeholder="Tapez une commande ou recherchez une page…" autocomplete="off">
                    <span class="cmdk-shortcut">ESC</span>
                </div>
                <div class="cmdk-results"></div>
                <div class="cmdk-footer">
                    <span><kbd>↑</kbd><kbd>↓</kbd> Naviguer</span>
                    <span><kbd>↵</kbd> Valider</span>
                    <span><kbd>ESC</kbd> Fermer</span>
                </div>
            </div>
        `;
        document.body.appendChild(backdrop);
        input = backdrop.querySelector('input');
        results = backdrop.querySelector('.cmdk-results');

        backdrop.addEventListener('click', e => { if (e.target === backdrop) close(); });
        input.addEventListener('input', render);
        input.addEventListener('keydown', onKey);
    }

    function open() {
        ensureDOM();
        backdrop.classList.add('open');
        input.value = '';
        render();
        setTimeout(() => input.focus(), 30);
    }
    function close() {
        if (backdrop) backdrop.classList.remove('open');
    }
    window.openCmdK = open;

    function render() {
        const q = (input.value || '').toLowerCase().trim();
        items = q
            ? COMMANDS.filter(c => c.label.toLowerCase().includes(q) || c.group.toLowerCase().includes(q))
            : COMMANDS;

        if (items.length === 0) {
            results.innerHTML = '<div class="cmdk-empty"><i class="fa fa-frown-o" style="font-size:28px; display:block; margin-bottom:6px;"></i>Aucun résultat pour « ' + escapeHtml(q) + ' »</div>';
            return;
        }
        activeIdx = 0;
        let html = '';
        let lastGroup = '';
        items.forEach((c, i) => {
            if (c.group !== lastGroup) {
                html += '<div class="cmdk-group">' + escapeHtml(c.group) + '</div>';
                lastGroup = c.group;
            }
            html += `<div class="cmdk-item ${i === 0 ? 'is-active' : ''}" data-idx="${i}">
                <span class="cmdk-item-icon"><i class="fa ${c.icon || 'fa-arrow-right'}"></i></span>
                <span class="cmdk-item-label">${escapeHtml(c.label)}</span>
                <span class="cmdk-item-hint">${c.url ? 'Page' : 'Action'}</span>
            </div>`;
        });
        results.innerHTML = html;
        results.querySelectorAll('.cmdk-item').forEach(el => {
            el.addEventListener('click', () => exec(parseInt(el.dataset.idx, 10)));
            el.addEventListener('mousemove', () => highlight(parseInt(el.dataset.idx, 10)));
        });
    }
    function highlight(i) {
        activeIdx = i;
        results.querySelectorAll('.cmdk-item').forEach((el, idx) => {
            el.classList.toggle('is-active', idx === i);
        });
        const active = results.querySelector('.cmdk-item.is-active');
        if (active) active.scrollIntoView({ block: 'nearest' });
    }
    function exec(i) {
        const c = items[i];
        if (!c) return;
        close();
        if (c.action === 'toggle-theme' && window.toggleTheme) window.toggleTheme();
        else if (c.action === 'open-ai' && window.openAIChat) window.openAIChat();
        else if (c.url) window.location.href = c.url;
    }
    function onKey(e) {
        if (e.key === 'Escape') { close(); return; }
        if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(activeIdx + 1, items.length - 1)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(activeIdx - 1, 0)); }
        else if (e.key === 'Enter') { e.preventDefault(); exec(activeIdx); }
    }
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    // Global shortcut
    document.addEventListener('keydown', e => {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            open();
        }
    });
})();
