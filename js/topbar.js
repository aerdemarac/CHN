/* CHN shared, dependency-free top bar interactions. */
(() => {
    'use strict';

    function initTopbarDropdowns() {
        const dropdowns = [...document.querySelectorAll('.topbar [data-dropdown]')];
        if (dropdowns.length === 0) return;

        const closeAll = (except = null) => {
            dropdowns.forEach((dropdown) => {
                if (dropdown === except) return;
                const toggle = dropdown.querySelector('[data-dropdown-toggle]');
                const menu = dropdown.querySelector('[data-dropdown-menu]');
                if (menu) menu.hidden = true;
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
            });
        };

        dropdowns.forEach((dropdown) => {
            const toggle = dropdown.querySelector('[data-dropdown-toggle]');
            const menu = dropdown.querySelector('[data-dropdown-menu]');
            if (!toggle || !menu) return;

            toggle.addEventListener('click', (event) => {
                event.stopPropagation();
                const willOpen = menu.hidden;
                closeAll(willOpen ? dropdown : null);
                menu.hidden = !willOpen;
                toggle.setAttribute('aria-expanded', String(willOpen));

                if (willOpen) {
                    const target = menu.querySelector('.is-active, a[href], button:not(:disabled)');
                    target?.focus();
                }
            });
        });

        document.addEventListener('click', (event) => {
            const clickedInside = dropdowns.some((dropdown) => dropdown.contains(event.target));
            if (!clickedInside) closeAll();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const openDropdown = dropdowns.find((dropdown) => {
                const menu = dropdown.querySelector('[data-dropdown-menu]');
                return menu && !menu.hidden;
            });
            if (!openDropdown) return;

            event.preventDefault();
            closeAll();
            openDropdown.querySelector('[data-dropdown-toggle]')?.focus();
        });
    }

    function initTopbarNotifications() {
        const dropdown = document.getElementById('chn-notification-dropdown');
        if (!dropdown) return;

        const clearUrl = dropdown.dataset.notificationsClearUrl || '';
        const getUrl = dropdown.dataset.notificationsGetUrl || '';
        if (!clearUrl) return;

        const toggle = document.getElementById('chn-notification-toggle');
        const badge = document.getElementById('chn-notification-count');
        const clearAllBtn = document.getElementById('chn-notifications-clear');
        const emptyEl = document.getElementById('chn-notifications-empty');
        const listEl = document.getElementById('chn-notification-list');
        const messages = JSON.parse(dropdown.dataset.messages || '{}');
        const msg = (key, params = {}) => (messages[key] || key).replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m));

        const updateCountUi = (remainingCount) => {
            const count = Math.max(0, Number(remainingCount) || 0);
            if (badge) {
                badge.hidden = count === 0;
                badge.textContent = count > 99 ? '99+' : String(count);
            }
            if (toggle) {
                toggle.setAttribute(
                    'aria-label',
                    count > 0 ? msg('unreadText', { count }) : msg('notifications')
                );
            }
            if (clearAllBtn) {
                clearAllBtn.hidden = count === 0;
            }
            const hasVisibleItems = Boolean(listEl && listEl.querySelector('.topbar__notification-item'));
            if (listEl) listEl.hidden = !hasVisibleItems;
            if (emptyEl) emptyEl.hidden = hasVisibleItems;
        };

        const renderNotifications = (items) => {
            if (!listEl) return;
            listEl.textContent = '';

            items.forEach((item) => {
                const wrap = document.createElement('div');
                wrap.className = 'topbar__notification-item' + (item.read ? '' : ' topbar__notification-item--unread');
                if (item.id) wrap.dataset.notificationId = String(item.id);

                const heading = document.createElement('div');
                heading.className = 'topbar__notification-heading';

                const strong = document.createElement('strong');
                strong.textContent = item.title || msg('notificationTitle');

                const controls = document.createElement('span');
                controls.className = 'topbar__notification-controls';

                if (!item.read) {
                    const dot = document.createElement('span');
                    dot.className = 'topbar__notification-dot';
                    dot.setAttribute('aria-label', msg('unread'));
                    controls.appendChild(dot);
                }

                if (item.id) {
                    const dismissBtn = document.createElement('button');
                    dismissBtn.type = 'button';
                    dismissBtn.className = 'topbar__notification-dismiss';
                    dismissBtn.dataset.dismissNotification = String(item.id);
                    dismissBtn.setAttribute('aria-label', msg('dismiss'));
                    dismissBtn.textContent = '×';
                    controls.appendChild(dismissBtn);
                }

                heading.appendChild(strong);
                heading.appendChild(controls);
                wrap.appendChild(heading);

                if (item.message) {
                    const p = document.createElement('p');
                    p.textContent = item.message;
                    wrap.appendChild(p);
                }

                listEl.appendChild(wrap);
            });
        };

        const fetchLatestNotifications = async () => {
            if (!getUrl) return;
            try {
                const res = await fetch(getUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                const payload = await res.json().catch(() => null);
                if (res.ok && payload && payload.ok && Array.isArray(payload.data?.notifications)) {
                    renderNotifications(payload.data.notifications);
                    updateCountUi(payload.data.total_count ?? payload.data.notifications.length);
                }
            } catch {
                // Keep existing UI state on transient fetch error.
            }
        };

        dropdown.addEventListener('click', async (event) => {
            const dismissBtn = event.target.closest('[data-dismiss-notification]');
            const isClearAll = event.target.closest('#chn-notifications-clear');
            if (!dismissBtn && !isClearAll) return;

            event.stopPropagation();

            const targetBtn = dismissBtn || clearAllBtn;
            if (!targetBtn || targetBtn.disabled) return;
            targetBtn.disabled = true;

            const body = dismissBtn
                ? { notification_id: Number(dismissBtn.dataset.dismissNotification || '0') }
                : { clear_all: true };

            try {
                const res = await fetch(clearUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });
                const payload = await res.json().catch(() => null);
                if (!res.ok || !payload || !payload.ok) {
                    targetBtn.disabled = false;
                    return;
                }

                if (isClearAll && listEl) {
                    listEl.textContent = '';
                } else if (dismissBtn) {
                    dismissBtn.closest('.topbar__notification-item')?.remove();
                }

                const remaining = Number(payload.data?.remaining_count ?? 0);
                if (remaining > 0 && listEl && listEl.querySelectorAll('.topbar__notification-item').length === 0) {
                    await fetchLatestNotifications();
                } else {
                    updateCountUi(remaining);
                }
            } catch {
                targetBtn.disabled = false;
            }
        });
    }

    function safeRedirect(value) {
        if (typeof value !== 'string' || value === '') return '';
        try {
            const url = new URL(value, window.location.href);
            if (url.origin !== window.location.origin) return '';
            if (url.protocol !== 'http:' && url.protocol !== 'https:') return '';
            return url.href;
        } catch {
            return '';
        }
    }

    function initLogoutButton() {
        const button = document.querySelector('.topbar [data-logout-button]');
        if (!button) return;

        button.addEventListener('click', async () => {
            if (button.disabled) return;
            const logoutUrl = button.dataset.logoutUrl || '';
            if (!logoutUrl) return;

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(logoutUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({}),
                });

                let body = null;
                try {
                    body = await response.json();
                } catch {
                    body = null;
                }

                if (response.ok && body && body.ok === true) {
                    const target = safeRedirect(body.data?.redirect) || safeRedirect(button.dataset.loginUrl);
                    if (target) {
                        window.location.assign(target);
                        return;
                    }
                }
            } catch {
                // Handled in finally by re-enabling the button.
            }

            button.disabled = false;
            button.removeAttribute('aria-busy');
        });
    }

    function initTopbar() {
        initTopbarDropdowns();
        initTopbarNotifications();
        initLogoutButton();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTopbar);
    } else {
        initTopbar();
    }
})();
