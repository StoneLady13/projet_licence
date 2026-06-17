        </main>
    </div>
</div>

<!-- Global delete confirmation modal (used on every CRUD page) -->
<div class="modal fade" id="globalDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-detail modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="flex-row" style="gap:12px;">
                    <span class="stat-icon icon-tile-danger" style="margin:0;width:36px;height:36px;font-size:14px;border-radius:10px;">
                        <i class="fa fa-exclamation-triangle"></i>
                    </span>
                    <h5 class="modal-title" id="gdm-title">Confirmer la suppression</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p id="gdm-message" style="margin:0;color:var(--slate-600);font-size:13.5px;">
                    Cette action est irréversible. Voulez-vous continuer ?
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-danger" id="gdm-confirm">
                    <i class="fa fa-trash"></i> Supprimer
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Toast stack mount point (auto-created by crud.js if missing) -->
<div id="toast-stack" class="toast-stack"></div>

<script src="js/crud.js"></script>
<script src="js/theme.js" defer></script>
<script src="js/command_palette.js" defer></script>
<script src="js/notifications.js" defer></script>
<script src="js/ai_chat.js" defer></script>

<script>
/* Sidebar group toggle + responsive sidebar */
document.addEventListener('click', function(e) {
    const groupHeader = e.target.closest('.nav-group > .nav-item');
    if (groupHeader && !e.target.closest('.nav-sub')) {
        groupHeader.parentElement.classList.toggle('open');
    }
});

const sidebarBtn = document.getElementById('sidebarToggle');
if (sidebarBtn) {
    sidebarBtn.addEventListener('click', () => {
        document.getElementById('sidebar').classList.toggle('open');
    });
}
function showSidebarBtnIfNeeded() {
    const btn = document.getElementById('sidebarToggle');
    if (btn) btn.style.display = window.innerWidth <= 768 ? 'inline-flex' : 'none';
}
window.addEventListener('resize', showSidebarBtnIfNeeded);
showSidebarBtnIfNeeded();

/* Command palette trigger (search bar in topbar) */
document.addEventListener('DOMContentLoaded', () => {
    const trig = document.getElementById('cmdkTrigger');
    if (trig) trig.addEventListener('click', () => window.openCmdK && window.openCmdK());

    const aiBtn = document.getElementById('aiOpenBtn');
    if (aiBtn) aiBtn.addEventListener('click', () => window.openAIChat && window.openAIChat());
});
</script>

</body>
</html>
