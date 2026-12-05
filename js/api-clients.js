(() => {
    'use strict';

    const notice = document.getElementById('api-clients-notice');
    let messages = {};
    if (notice && notice.dataset.messages) {
        try {
            messages = JSON.parse(notice.dataset.messages);
        } catch (e) {
            messages = {};
        }
    }
    const msg = (key) => messages[key] || key;

    const showNotice = (text, isError = false) => {
        if (!notice) return;
        notice.textContent = text;
        notice.className = 'alert ' + (isError ? 'alert--danger' : 'alert--success') + ' api-clients__notice';
        notice.hidden = false;
        notice.focus();
    };

    const postJson = async (payload) => {
        const res = await fetch('../backend/manage_api_clients.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const body = await res.json().catch(() => ({}));
        if (!res.ok || !body.ok) {
            throw new Error(body.message || msg('request_failed'));
        }
        return body;
    };

    // Requester create/update form
    const reqForm = document.getElementById('requester-form');
    const reqId = document.getElementById('requester-id');
    const reqName = document.getElementById('requester-name');
    const orgName = document.getElementById('organization-name');
    const contactEmail = document.getElementById('contact-email');
    const allowedIp = document.getElementById('allowed-ip');
    const reqTitle = document.getElementById('requester-form-title');
    const reqSubmit = document.getElementById('requester-submit');
    const reqCancel = document.getElementById('requester-cancel');

    const resetRequesterForm = () => {
        if (!reqForm) return;
        reqForm.reset();
        reqId.value = '';
        reqTitle.textContent = msg('add_requester');
        reqSubmit.textContent = msg('save_requester');
        reqCancel.hidden = true;
    };

    if (reqCancel) {
        reqCancel.addEventListener('click', resetRequesterForm);
    }

    if (reqForm) {
        reqForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const isEdit = reqId.value !== '';
                await postJson({
                    action: isEdit ? 'update_requester' : 'create_requester',
                    requester_id: isEdit ? Number(reqId.value) : undefined,
                    requester_name: reqName.value.trim(),
                    organization_name: orgName.value.trim(),
                    contact_email: contactEmail.value.trim(),
                    allowed_ip: allowedIp.value.trim(),
                });
                window.location.reload();
            } catch (err) {
                showNotice(err.message, true);
            }
        });
    }

    document.querySelectorAll('.js-edit-requester').forEach((btn) => {
        btn.addEventListener('click', () => {
            reqId.value = btn.dataset.id || '';
            reqName.value = btn.dataset.name || '';
            orgName.value = btn.dataset.org || '';
            contactEmail.value = btn.dataset.email || '';
            allowedIp.value = btn.dataset.ip || '';
            reqTitle.textContent = msg('edit_requester');
            reqSubmit.textContent = msg('update_requester');
            reqCancel.hidden = false;
            reqName.focus();
        });
    });

    document.querySelectorAll('.js-toggle-requester').forEach((btn) => {
        btn.addEventListener('click', async () => {
            try {
                await postJson({ action: 'toggle_requester', requester_id: Number(btn.dataset.id) });
                window.location.reload();
            } catch (err) {
                showNotice(err.message, true);
            }
        });
    });

    // Token generation + one-time reveal dialog
    const tokenForm = document.getElementById('token-form');
    const dialog = document.getElementById('token-reveal-dialog');
    const tokenBox = document.getElementById('token-reveal-value');
    const copyBtn = document.getElementById('token-copy-btn');
    const closeBtn = document.getElementById('token-close-btn');

    if (tokenForm) {
        tokenForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const requesterId = Number(document.getElementById('token-requester-id').value);
            const permissions = Array.from(tokenForm.querySelectorAll('input[name="permissions[]"]:checked'))
                .map((cb) => cb.value);
            const expiresDays = Number(document.getElementById('expires-days').value);
            const rateLimitRaw = document.getElementById('rate-limit').value.trim();

            try {
                const res = await postJson({
                    action: 'create_token',
                    requester_id: requesterId,
                    permissions,
                    expires_days: expiresDays,
                    rate_limit_per_minute: rateLimitRaw === '' ? null : Number(rateLimitRaw),
                });
                if (dialog && tokenBox && res.data && res.data.raw_token) {
                    tokenBox.textContent = res.data.raw_token;
                    if (copyBtn) copyBtn.textContent = msg('copy_token');
                    dialog.showModal();
                } else {
                    window.location.reload();
                }
            } catch (err) {
                showNotice(err.message, true);
            }
        });
    }

    if (copyBtn && tokenBox) {
        copyBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(tokenBox.textContent || '');
                copyBtn.textContent = msg('copied');
            } catch (e) {
                // Clipboard API unavailable; token-box has user-select: all
            }
        });
    }

    if (closeBtn && dialog) {
        closeBtn.addEventListener('click', () => {
            dialog.close();
            window.location.reload();
        });
    }

    document.querySelectorAll('.js-revoke-token').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!window.confirm(msg('revoke_confirm'))) return;
            try {
                await postJson({ action: 'revoke_token', api_auth_id: Number(btn.dataset.id) });
                window.location.reload();
            } catch (err) {
                showNotice(err.message, true);
            }
        });
    });

    const clearBtn = document.getElementById('api-clients-clear-btn');
    if (clearBtn) {
        clearBtn.addEventListener('click', async () => {
            if (!window.confirm(msg('clear_all_confirm'))) return;
            try {
                await postJson({ action: 'clear_all' });
                window.location.reload();
            } catch (err) {
                showNotice(err.message, true);
            }
        });
    }
})();
