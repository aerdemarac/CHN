(() => {
    'use strict';

    const DEFAULT_URL = 'https://quaking-until-bluish.ngrok-free.dev';

    function initPortal(storagePrefix, onReady) {
        const dialog = document.getElementById('settings-dialog');
        const openBtn = document.getElementById('open-settings-btn');
        const closeBtn = document.getElementById('close-settings-btn');
        const saveBtn = document.getElementById('save-settings-btn');
        const urlInput = document.getElementById('gw-url');
        const tokenInput = document.getElementById('gw-token');
        const statusEl = document.getElementById('gw-status');

        const getUrl = () => (localStorage.getItem('chn_demo_gw_url') || DEFAULT_URL).trim().replace(/\/+$/, '');
        const getToken = () => (
            localStorage.getItem('chn_demo_token')
            || localStorage.getItem(`chn_demo_token_${storagePrefix}`)
            || ''
        ).trim();

        const setStatus = (ok, text) => {
            if (!statusEl) return;
            statusEl.className = 'gov-badge ' + (ok ? 'gov-badge--ok' : 'gov-badge--warn');
            statusEl.textContent = text;
        };

        const callApi = async (method, endpoint, body = null) => {
            const res = await fetch('proxy.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    base_url: getUrl(),
                    endpoint,
                    method,
                    token: getToken(),
                    body,
                }),
            });
            const data = await res.json().catch(() => ({ ok: false, error: 'INVALID_JSON', message: 'Invalid response' }));
            return { status: res.status, data };
        };

        if (openBtn && dialog) {
            openBtn.addEventListener('click', () => {
                if (urlInput) urlInput.value = getUrl();
                if (tokenInput) tokenInput.value = getToken();
                dialog.showModal();
            });
        }
        if (closeBtn && dialog) {
            closeBtn.addEventListener('click', () => dialog.close());
        }
        if (saveBtn && dialog) {
            saveBtn.addEventListener('click', async () => {
                if (urlInput) localStorage.setItem('chn_demo_gw_url', urlInput.value.trim());
                if (tokenInput) {
                    const tok = tokenInput.value.trim();
                    localStorage.setItem('chn_demo_token', tok);
                    localStorage.setItem(`chn_demo_token_${storagePrefix}`, tok);
                }
                dialog.close();
                if (typeof onReady === 'function') await onReady();
            });
        }

        window.addEventListener('storage', (event) => {
            if (event.key === 'chn_demo_token' || event.key === 'chn_demo_gw_url') {
                if (typeof onReady === 'function') onReady();
            }
        });

        // Sidebar section switcher
        const navButtons = document.querySelectorAll('[data-section-target]');
        const sections = document.querySelectorAll('.gov-section');
        navButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.dataset.sectionTarget;
                navButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
                sections.forEach((sec) => {
                    sec.hidden = sec.id !== target;
                });
            });
        });

        // Auto-open settings only if token is missing; otherwise auto-load portal data
        if (!getToken()) {
            setStatus(false, 'Token Required');
            if (dialog) {
                if (urlInput) urlInput.value = getUrl();
                dialog.showModal();
            }
        } else {
            setStatus(true, 'Connected');
            if (typeof onReady === 'function') onReady();
        }

        return { callApi, setStatus, getToken };
    }

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;',
        }[ch]));
    }

    window.ChnDemo = { initPortal, esc };
})();
