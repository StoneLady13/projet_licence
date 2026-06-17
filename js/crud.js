/* ============================================================
   GEEK APPLI - CRUD shared utilities
   Toast, button loader, delete confirmation, form validation, fetch
   ============================================================ */
(function() {
    'use strict';

    /* ---------- TOAST ---------- */
    function ensureStack() {
        let s = document.getElementById('toast-stack');
        if (!s) {
            s = document.createElement('div');
            s.id = 'toast-stack';
            s.className = 'toast-stack';
            document.body.appendChild(s);
        }
        return s;
    }
    window.toast = function(type, message, duration) {
        duration = duration || 3500;
        const icons = { success:'check', error:'times', warning:'exclamation', info:'info' };
        const el = document.createElement('div');
        el.className = 'toast-app ' + type;
        el.innerHTML =
            '<div class="toast-icon"><i class="fa fa-' + (icons[type] || 'info') + '"></i></div>' +
            '<div class="toast-msg"></div>' +
            '<button class="toast-close" type="button"><i class="fa fa-times"></i></button>';
        el.querySelector('.toast-msg').textContent = message;
        ensureStack().appendChild(el);
        const close = () => {
            el.classList.add('removing');
            setTimeout(() => el.remove(), 220);
        };
        el.querySelector('.toast-close').onclick = close;
        setTimeout(close, duration);
    };

    /* ---------- BUTTON LOADER ---------- */
    window.btnLoader = {
        on(btn, text) {
            if (!btn) return;
            btn._origHTML = btn.innerHTML;
            btn.innerHTML = '<span class="spinner"></span>' + (text || btn.dataset.loading || 'En cours…');
            btn.disabled = true;
            btn.classList.add('loading');
        },
        off(btn) {
            if (!btn || !btn._origHTML) return;
            btn.innerHTML = btn._origHTML;
            btn.disabled = false;
            btn.classList.remove('loading');
        }
    };

    /* ---------- TABLE OVERLAY ---------- */
    window.tableLoading = function(containerId, on) {
        const el = typeof containerId === 'string' ? document.getElementById(containerId) : containerId;
        if (!el) return;
        el.classList.add('table-overlay');
        el.classList.toggle('loading', !!on);
    };

    /* ---------- GLOBAL DELETE CONFIRMATION ---------- */
    window.confirmDelete = function(opts, onConfirm) {
        if (typeof opts === 'function') { onConfirm = opts; opts = {}; }
        opts = opts || {};
        const modalEl = document.getElementById('globalDeleteModal');
        if (!modalEl) {
            console.error('globalDeleteModal not in DOM');
            return;
        }
        document.getElementById('gdm-title').textContent = opts.title || 'Confirmer la suppression';
        document.getElementById('gdm-message').textContent = opts.message || 'Cette action est irréversible. Voulez-vous continuer ?';
        const btn = document.getElementById('gdm-confirm');
        const fresh = btn.cloneNode(true);
        btn.parentNode.replaceChild(fresh, btn);

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        fresh.addEventListener('click', () => {
            btnLoader.on(fresh, 'Suppression…');
            const done = (err) => {
                btnLoader.off(fresh);
                modal.hide();
                if (err) toast('error', err);
            };
            try { onConfirm(done); }
            catch (e) { done(e.message || 'Erreur'); }
        });
        modal.show();
    };

    /* ---------- FORM VALIDATION ---------- */
    function clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.field-error').forEach(el => {
            el.classList.remove('show');
            el.textContent = '';
        });
    }

    function setFieldError(form, name, msg) {
        const input = form.elements[name];
        if (!input) return;
        input.classList.add('is-invalid');
        let errEl = form.querySelector('[data-error="' + name + '"]');
        if (!errEl) {
            errEl = document.createElement('div');
            errEl.className = 'field-error';
            errEl.setAttribute('data-error', name);
            (input.parentNode || form).insertBefore(errEl, input.nextSibling);
        }
        errEl.textContent = msg;
        errEl.classList.add('show');
    }

    window.validateForm = function(form, rules) {
        clearErrors(form);
        let valid = true;
        Object.keys(rules).forEach(name => {
            const rule = rules[name];
            const input = form.elements[name];
            if (!input) return;
            const v = (input.value || '').trim();
            let err = '';

            if (rule.required && !v) err = rule.requiredMsg || 'Ce champ est requis';
            else if (rule.email && v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) err = 'Adresse email invalide';
            else if (rule.min && v && v.length < rule.min) err = 'Minimum ' + rule.min + ' caractères';
            else if (rule.max && v && v.length > rule.max) err = 'Maximum ' + rule.max + ' caractères';
            else if (rule.minNumber !== undefined && v !== '' && Number(v) < rule.minNumber) err = 'Doit être ≥ ' + rule.minNumber;
            else if (rule.maxNumber !== undefined && v !== '' && Number(v) > rule.maxNumber) err = 'Doit être ≤ ' + rule.maxNumber;
            else if (rule.tel && v && !/^[0-9+\s().-]{6,}$/.test(v)) err = 'Numéro de téléphone invalide';
            else if (rule.match) {
                const other = form.elements[rule.match];
                if (other && v !== (other.value || '').trim()) err = rule.matchMsg || 'Les valeurs ne correspondent pas';
            }
            else if (rule.custom) err = rule.custom(v, form) || '';

            if (err) {
                valid = false;
                setFieldError(form, name, err);
            }
        });
        if (!valid) {
            const firstInvalid = form.querySelector('.is-invalid');
            if (firstInvalid) firstInvalid.focus();
        }
        return valid;
    };

    window.setServerErrors = function(form, errors) {
        clearErrors(form);
        Object.keys(errors || {}).forEach(name => setFieldError(form, name, errors[name]));
    };

    window.clearFormErrors = clearErrors;

    /* ---------- AJAX HELPER ---------- */
    window.crudFetch = async function(url, opts) {
        opts = opts || {};
        try {
            const res = await fetch(url, opts);
            const text = await res.text();
            let json = null;
            try { json = JSON.parse(text); } catch (_) {}
            return { ok: res.ok, status: res.status, json: json, text: text };
        } catch (e) {
            return { ok: false, status: 0, json: null, text: '', error: e };
        }
    };

    /* ---------- BOOTSTRAP MODAL HELPERS ---------- */
    window.openModal = function(id) {
        const el = document.getElementById(id);
        if (!el) return null;
        const m = bootstrap.Modal.getOrCreateInstance(el);
        m.show();
        return m;
    };
    window.hideModal = function(id) {
        const el = document.getElementById(id);
        if (!el) return;
        bootstrap.Modal.getInstance(el)?.hide();
    };

    /* ---------- LIVE VALIDATION (clear error on input) ---------- */
    document.addEventListener('input', e => {
        if (e.target.classList && e.target.classList.contains('is-invalid')) {
            e.target.classList.remove('is-invalid');
            const name = e.target.name;
            if (name) {
                const errEl = e.target.form?.querySelector('[data-error="' + name + '"]');
                if (errEl) errEl.classList.remove('show');
            }
        }
    });

    /* ---------- ENTER key submission inside modals ---------- */
    document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT') {
            const modal = e.target.closest('.modal');
            if (modal && !e.target.matches('[type="checkbox"],[type="radio"]')) {
                const submit = modal.querySelector('form button[type="submit"]');
                if (submit && !submit.disabled) {
                    e.preventDefault();
                    submit.click();
                }
            }
        }
    });

})();
