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
        const toggleTokenBtn = document.getElementById('toggle-token-btn');
        const copyTokenBtn = document.getElementById('copy-token-btn');
        const statusEl = document.getElementById('gw-status');

        const resetTokenVisibility = () => {
            if (tokenInput) tokenInput.type = 'password';
            if (toggleTokenBtn) {
                toggleTokenBtn.textContent = 'Show';
                toggleTokenBtn.setAttribute('aria-pressed', 'false');
            }
        };

        if (toggleTokenBtn && tokenInput) {
            toggleTokenBtn.addEventListener('click', () => {
                const isHidden = tokenInput.type === 'password';
                tokenInput.type = isHidden ? 'text' : 'password';
                toggleTokenBtn.textContent = isHidden ? 'Hide' : 'Show';
                toggleTokenBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            });
        }

        if (copyTokenBtn && tokenInput) {
            copyTokenBtn.addEventListener('click', async () => {
                const val = tokenInput.value.trim();
                if (!val) return;
                try {
                    await navigator.clipboard.writeText(val);
                    copyTokenBtn.textContent = 'Copied';
                    setTimeout(() => { copyTokenBtn.textContent = 'Copy'; }, 1500);
                } catch {
                    tokenInput.type = 'text';
                    tokenInput.select();
                    document.execCommand('copy');
                    resetTokenVisibility();
                    copyTokenBtn.textContent = 'Copied';
                    setTimeout(() => { copyTokenBtn.textContent = 'Copy'; }, 1500);
                }
            });
        }

        const getUrl = () => (localStorage.getItem('chn_demo_gw_url') || DEFAULT_URL).trim().replace(/\/+$/, '');
        const getToken = () => (localStorage.getItem(`chn_demo_token_${storagePrefix}`) || '').trim();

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
                resetTokenVisibility();
                dialog.showModal();
            });
        }
        if (closeBtn && dialog) {
            closeBtn.addEventListener('click', () => {
                resetTokenVisibility();
                dialog.close();
            });
        }
        if (saveBtn && dialog) {
            saveBtn.addEventListener('click', async () => {
                if (urlInput) localStorage.setItem('chn_demo_gw_url', urlInput.value.trim());
                if (tokenInput) localStorage.setItem(`chn_demo_token_${storagePrefix}`, tokenInput.value.trim());
                resetTokenVisibility();
                dialog.close();
                if (typeof onReady === 'function') await onReady();
            });
        }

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
