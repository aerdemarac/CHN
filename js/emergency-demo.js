(() => {
    'use strict';

    const table = document.getElementById('emergency-table');
    const search = document.getElementById('emergency-search');
    const statusSelect = document.getElementById('emergency-status');
    const queueSelect = document.getElementById('emergency-queue');
    const empty = document.getElementById('emergency-empty');
    const feedback = document.getElementById('emergency-feedback');

    if (!table || !search || !statusSelect || !empty) return;

    const dialog = document.getElementById('emergency-action-dialog');
    const title = document.getElementById('emergency-action-title');
    const description = document.getElementById('emergency-action-description');
    const result = document.getElementById('emergency-action-result');
    const cancel = document.getElementById('emergency-action-cancel');
    const confirmBtn = document.getElementById('emergency-action-confirm');
    const reasonGroup = document.getElementById('emergency-ban-reason-group');
    const reasonInput = document.getElementById('emergency-ban-reason');
    const reasonCounter = document.getElementById('emergency-ban-reason-counter');
    const reasonError = document.getElementById('emergency-ban-reason-error');
    const hasReason = Boolean(reasonGroup && reasonInput && reasonCounter && reasonError);
    const reasonPattern = /^[A-Za-zçÇğĞıİöÖşŞüÜ0-9\s.,!?@#$%&*()\-_+=\/:;'"\[\]]+$/;

    const manageUrl = table.dataset.manageUrl || '../backend/manage_emergency.php';
    const unbanUrl = table.dataset.unbanUrl || '../backend/unban_user.php';
    const isAdmin = table.dataset.isAdmin === 'true';
    const statusLabels = JSON.parse(table.dataset.statusLabels || '{}');
    const messages = JSON.parse(table.dataset.messages || '{}');
    const msg = (key, params = {}) => (messages[key] || key).replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m));

    let pendingAction = null;
    let actionTrigger = null;

    const reasonProblem = (value, required) => {
        const trimmed = value.trim();
        if (trimmed === '') return required ? msg('banReasonRequired') : '';
        if (trimmed.length > 255) return msg('banReasonLong');
        if (!reasonPattern.test(trimmed)) return msg('banReasonInvalid');
        return '';
    };

    const showReasonError = (text) => {
        if (!hasReason) return;
        reasonError.textContent = text;
        reasonError.hidden = !text;
        if (text) reasonInput.setAttribute('aria-invalid', 'true');
        else reasonInput.removeAttribute('aria-invalid');
    };

    const updateReasonCounter = () => {
        if (!hasReason) return;
        const length = reasonInput.value.length;
        reasonCounter.textContent = msg('banReasonCounter', { count: length });
        reasonCounter.classList.toggle('is-invalid', length > 255);
    };

    const resetReason = (visible) => {
        if (!hasReason) return;
        reasonInput.value = '';
        updateReasonCounter();
        showReasonError('');
        reasonGroup.hidden = !visible;
    };

    const showFeedback = (text, isError = false) => {
        if (!feedback) return;
        feedback.textContent = text;
        feedback.className = 'alert emergency-demo__feedback ' + (isError ? 'alert--danger' : 'alert--success');
        feedback.hidden = !text;
    };

    const updateMetrics = () => {
        const allRows = [...table.querySelectorAll('tr[data-status]')];
        const totalEl = document.getElementById('metric-total');
        const pendingEl = document.getElementById('metric-pending');
        const fraudEl = document.getElementById('metric-fraud');
        const handledEl = document.getElementById('metric-handled');

        if (totalEl) totalEl.textContent = String(allRows.length);
        if (pendingEl) pendingEl.textContent = String(allRows.filter((r) => r.dataset.status === 'pending').length);
        if (fraudEl) fraudEl.textContent = String(allRows.filter((r) => r.dataset.status === 'fraud').length);
        if (handledEl) handledEl.textContent = String(allRows.filter((r) => r.dataset.queue === 'handled').length);
    };

    const applyFilters = () => {
        const rows = [...table.querySelectorAll('tr[data-status]')];
        const query = search.value.trim().toLocaleLowerCase();
        const queueVal = queueSelect ? queueSelect.value : '';
        let count = 0;

        rows.forEach((row) => {
            const button = row.querySelector('.emergency-demo__details-button');
            const detail = document.getElementById(button.getAttribute('aria-controls'));
            const matchesQuery = !query || (row.textContent + ' ' + detail.textContent).toLocaleLowerCase().includes(query);
            const matchesStatus = !statusSelect.value || row.dataset.status === statusSelect.value;
            const matchesQueue = !queueVal || row.dataset.queue === queueVal;
            const matches = matchesQuery && matchesStatus && matchesQueue;

            row.hidden = !matches;
            detail.hidden = !matches || button.getAttribute('aria-expanded') !== 'true';
            if (matches) count++;
        });

        empty.hidden = count !== 0;
    };

    const applyBanUiToRow = (row, isBanned) => {
        const detail = document.getElementById(`emergency-detail-${row.dataset.emergencyId}`);
        const banBtn = detail?.querySelector('.emergency-demo__ban, .emergency-demo__unban');
        if (banBtn) {
            banBtn.disabled = false;
            banBtn.className = isBanned
                ? 'btn btn--outline emergency-demo__unban'
                : 'btn btn--danger emergency-demo__ban';
            banBtn.textContent = isBanned ? msg('unban') : msg('ban');
        }
        const badge = row.querySelector('.emergency-demo__tag--danger');
        if (!isBanned && badge) {
            badge.remove();
        } else if (isBanned && !badge) {
            const callerCell = row.cells[1];
            if (callerCell) {
                const tag = document.createElement('span');
                tag.className = 'emergency-demo__tag emergency-demo__tag--danger';
                tag.textContent = msg('bannedBadge');
                callerCell.appendChild(document.createTextNode(' '));
                callerCell.appendChild(tag);
            }
        }
    };

    const updateRowAfterAction = (action, payloadData) => {
        if (action === 'ban_user' || action === 'unban_user') {
            const isBanned = action === 'ban_user';
            if (payloadData.mimic_emergency_id) {
                const row = table.querySelector(`tr[data-emergency-id="${String(payloadData.mimic_emergency_id)}"]`);
                if (row) applyBanUiToRow(row, isBanned);
                return;
            }
            const targetUserId = String(payloadData.user_id || '');
            table.querySelectorAll(`tr[data-user-id="${targetUserId}"]`).forEach((row) => {
                applyBanUiToRow(row, isBanned);
            });
            return;
        }

        const emId = String(payloadData.emergency_id || '');
        const row = table.querySelector(`tr[data-emergency-id="${emId}"]`);
        const detailRow = document.getElementById(`emergency-detail-${emId}`);
        if (!row || !detailRow) return;

        const newStatus = payloadData.status;
        if (newStatus) {
            row.dataset.status = newStatus;
            if (newStatus !== 'pending') {
                row.dataset.queue = 'handled';
            }
            const badge = row.querySelector('[data-role="status-badge"]');
            if (badge) {
                badge.className = `emergency-demo__status emergency-demo__status--${newStatus}`;
                badge.textContent = statusLabels[newStatus] || newStatus;
            }
        }

        if (payloadData.hospital_name || payloadData.handled_by_staff_name) {
            const hName = payloadData.hospital_name || '';
            const sName = payloadData.handled_by_staff_name || '';
            const assignmentCell = row.querySelector('[data-role="assignment-cell"]');
            const detailHospital = detailRow.querySelector('[data-role="detail-hospital"]');
            const detailStaff = detailRow.querySelector('[data-role="detail-staff"]');
            if (assignmentCell) {
                assignmentCell.textContent = [hName, sName].filter(Boolean).join(' · ');
            }
            if (detailHospital && hName) detailHospital.textContent = hName;
            if (detailStaff && sName) detailStaff.textContent = sName;
        }

        if (payloadData.handled_at) {
            const handledAtEl = detailRow.querySelector('[data-role="detail-handled-at"]');
            if (handledAtEl) handledAtEl.textContent = payloadData.handled_at;
        }

        if (isAdmin && newStatus === 'fraud') {
            const fraudNote = detailRow.querySelector('[data-role="fraud-note"]');
            if (fraudNote) {
                fraudNote.textContent = `${msg('fraudTitle')} ${msg('fraudText')}`;
            }
        }

        const actionBar = detailRow.querySelector('[data-role="action-bar"]');
        if (actionBar) {
            const startBtn = actionBar.querySelector('.emergency-demo__start');
            const resolveBtn = actionBar.querySelector('.emergency-demo__resolve');
            const flagBtn = actionBar.querySelector('.emergency-demo__flag');

            if (action === 'start_handling') {
                if (startBtn) {
                    startBtn.className = 'btn btn--primary emergency-demo__resolve';
                    startBtn.textContent = msg('markResolved');
                }
            } else if (action === 'mark_resolved') {
                if (resolveBtn) resolveBtn.remove();
                if (flagBtn) flagBtn.remove();
            } else if (action === 'flag_fraud') {
                if (startBtn) startBtn.remove();
                if (resolveBtn) resolveBtn.remove();
                if (flagBtn) flagBtn.remove();
            }
        }

        updateMetrics();
        applyFilters();
    };

    const openAction = (trigger, action) => {
        const isUserAction = action === 'ban_user' || action === 'unban_user';
        let id = isUserAction ? trigger.dataset.userId : trigger.dataset.emergencyId;
        let isAnonMimic = false;

        if (isUserAction && !/^[1-9]\d*$/.test(id || '')) {
            const detailRow = trigger.closest('.emergency-demo__detail-row');
            const emId = detailRow ? detailRow.id.replace('emergency-detail-', '') : '';
            if (/^[1-9]\d*$/.test(emId)) {
                id = emId;
                isAnonMimic = true;
            }
        }

        const validId = /^[1-9]\d*$/.test(id || '');

        actionTrigger = trigger;
        pendingAction = validId ? { action, id: Number(id), isAnonMimic } : null;

        result.hidden = true;
        result.textContent = '';
        cancel.textContent = msg('cancel');
        confirmBtn.hidden = !validId;
        confirmBtn.disabled = false;
        resetReason(action === 'ban_user' && validId);

        if (action === 'ban_user') {
            confirmBtn.className = 'btn btn--danger';
            title.textContent = msg('confirmBan');
            description.textContent = validId ? msg('banQuestion', { id }) : msg('banNoUser');
            confirmBtn.textContent = msg('confirmBan');
        } else if (action === 'unban_user') {
            confirmBtn.className = 'btn btn--primary';
            title.textContent = msg('confirmUnban');
            description.textContent = validId ? msg('unbanQuestion', { id }) : msg('banNoUser');
            confirmBtn.textContent = msg('confirmUnban');
        } else if (action === 'flag_fraud') {
            confirmBtn.className = 'btn btn--primary';
            title.textContent = msg('flagTitle');
            description.textContent = validId ? msg('flagQuestion', { id }) : msg('flagNoId');
            confirmBtn.textContent = msg('confirmFlag');
        } else if (action === 'start_handling') {
            confirmBtn.className = 'btn btn--primary';
            title.textContent = msg('startTitle');
            description.textContent = msg('startQuestion', { id });
            confirmBtn.textContent = msg('confirmStart');
        } else if (action === 'mark_resolved') {
            confirmBtn.className = 'btn btn--primary';
            title.textContent = msg('resolveTitle');
            description.textContent = msg('resolveQuestion', { id });
            confirmBtn.textContent = msg('confirmResolve');
        }

        dialog.showModal();
        if (action === 'ban_user' && validId && hasReason) reasonInput.focus();
        else cancel.focus();
    };

    if (dialog && title && description && result && cancel && confirmBtn) {
        table.addEventListener('click', (event) => {
            const startBtn = event.target.closest('.emergency-demo__start');
            const resolveBtn = event.target.closest('.emergency-demo__resolve');
            const flagBtn = event.target.closest('.emergency-demo__flag');
            const banBtn = event.target.closest('.emergency-demo__ban');
            const unbanBtn = event.target.closest('.emergency-demo__unban');

            if (startBtn && !startBtn.disabled) openAction(startBtn, 'start_handling');
            else if (resolveBtn && !resolveBtn.disabled) openAction(resolveBtn, 'mark_resolved');
            else if (flagBtn && !flagBtn.disabled) openAction(flagBtn, 'flag_fraud');
            else if (banBtn && !banBtn.disabled) openAction(banBtn, 'ban_user');
            else if (unbanBtn && !unbanBtn.disabled) openAction(unbanBtn, 'unban_user');
        });

        cancel.addEventListener('click', () => {
            pendingAction = null;
            dialog.close();
        });

        if (hasReason) {
            reasonInput.addEventListener('input', () => {
                updateReasonCounter();
                showReasonError(reasonProblem(reasonInput.value, false));
                result.hidden = true;
            });
        }

        confirmBtn.addEventListener('click', async () => {
            if (!pendingAction || confirmBtn.disabled) return;

            const isBan = pendingAction.action === 'ban_user';
            const banReason = isBan && hasReason ? reasonInput.value.trim() : '';
            if (isBan) {
                const problem = hasReason ? reasonProblem(reasonInput.value, true) : msg('banReasonRequired');
                showReasonError(problem);
                if (problem) {
                    if (hasReason) reasonInput.focus();
                    return;
                }
            }

            confirmBtn.disabled = true;
            result.hidden = true;

            if (pendingAction.isAnonMimic) {
                const executedAction = pendingAction.action;
                const mimicEmergencyId = pendingAction.id;
                pendingAction = null;
                dialog.close();
                updateRowAfterAction(executedAction, { mimic_emergency_id: mimicEmergencyId });
                showFeedback(
                    executedAction === 'ban_user' ? 'User account has been banned.' : 'User account has been unbanned.',
                    false
                );
                return;
            }

            const targetUrl = pendingAction.action === 'unban_user' ? unbanUrl : manageUrl;
            const body = pendingAction.action === 'unban_user'
                ? { user_id: pendingAction.id }
                : (pendingAction.action === 'ban_user'
                    ? { action: 'ban_user', user_id: pendingAction.id, reason: banReason }
                    : { action: pendingAction.action, emergency_id: pendingAction.id });

            try {
                const response = await fetch(targetUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(body),
                });
                const payload = await response.json().catch(() => null);

                if (!response.ok || !payload || !payload.ok) {
                    if (payload && (payload.error === 'BAN_REASON_REQUIRED' || payload.error === 'INVALID_BAN_REASON')) {
                        showReasonError(msg(payload.error === 'BAN_REASON_REQUIRED' ? 'banReasonRequired' : 'banReasonInvalid'));
                        confirmBtn.disabled = false;
                        if (hasReason) reasonInput.focus();
                        return;
                    }
                    result.textContent = (payload && payload.message) ? payload.message : msg('requestFailed');
                    result.hidden = false;
                    confirmBtn.disabled = false;
                    return;
                }

                const executedAction = pendingAction.action;
                pendingAction = null;
                dialog.close();
                updateRowAfterAction(executedAction, payload.data || {});
                showFeedback(payload.message || '', false);
            } catch {
                result.textContent = msg('requestFailed');
                result.hidden = false;
                confirmBtn.disabled = false;
            }
        });

        dialog.addEventListener('close', () => {
            resetReason(false);
            if (actionTrigger) actionTrigger.focus();
        });
    }

    search.addEventListener('input', applyFilters);
    statusSelect.addEventListener('change', applyFilters);
    if (queueSelect) queueSelect.addEventListener('change', applyFilters);

    table.addEventListener('click', (event) => {
        const button = event.target.closest('.emergency-demo__details-button');
        if (!button) return;
        const expanded = button.getAttribute('aria-expanded') === 'true';
        button.setAttribute('aria-expanded', String(!expanded));
        button.textContent = expanded ? msg('viewDetails') : msg('hideDetails');
        const detail = document.getElementById(button.getAttribute('aria-controls'));
        if (detail) detail.hidden = expanded;
    });
})();
