(() => {
    'use strict';

    const main = document.querySelector('.feedback');
    if (!main) return;

    const messages = JSON.parse(main.dataset.messages || '{}');
    const msg = (key, params = {}) => (messages[key] || key).replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m));
    const currentView = main.dataset.currentView || '';
    let totalCount = Number(main.dataset.totalCount || '0');

    const textPattern = /^[A-Za-zçÇğĞıİöÖşŞüÜ0-9\s.,!?@#$%&*()\-_+=\/:;'"\[\]]+$/;

    function validateText(value, requiredKey, tooLongKey) {
        const trimmed = value.trim();
        if (!trimmed) return msg(requiredKey);
        if (trimmed.length > 255) return msg(tooLongKey);
        if (!textPattern.test(trimmed)) return msg('invalidChars');
        return '';
    }

    const entriesList = document.getElementById('feedback-entries');
    const emptyState = document.getElementById('feedback-empty');
    const countLabel = document.getElementById('feedback-count');

    function updateCountDisplay() {
        if (!countLabel || !entriesList) return;
        const shown = entriesList.querySelectorAll('li[data-feedback-id]').length;
        const template = totalCount === 1 ? msg('countOne') : msg('countOther');
        countLabel.textContent = template.replace('{shown}', String(shown)).replace('{count}', String(totalCount));
    }

    // 1. Non-admin feedback submission form
    const form = document.getElementById('feedback-form');
    if (form) {
        const message = document.getElementById('feedback-message');
        const counter = document.getElementById('feedback-counter');
        const error = document.getElementById('feedback-error');
        const result = document.getElementById('feedback-result');
        const submitBtn = document.getElementById('feedback-submit');
        let attempted = false;

        const showResult = (text, isError = false) => {
            result.textContent = text;
            result.className = 'alert feedback__result ' + (isError ? 'alert--danger' : 'alert--success');
            result.hidden = !text;
        };

        const validate = (showError) => {
            const len = message.value.length;
            const problem = validateText(message.value, 'required', 'tooLong');
            counter.textContent = msg('counter', { count: len });
            counter.classList.toggle('is-invalid', len > 255);
            error.textContent = showError ? problem : '';
            message.setAttribute('aria-invalid', String(showError && Boolean(problem)));
            return !problem;
        };

        const prependEntry = (data) => {
            if (!entriesList) return;
            totalCount += 1;

            if (currentView !== 'answered') {
                const li = document.createElement('li');
                li.dataset.feedbackId = String(data.feedback_id);
                li.dataset.status = 'pending';

                const article = document.createElement('article');
                article.className = 'feedback__entry';
                article.setAttribute('aria-labelledby', `feedback-entry-${data.feedback_id}`);

                const header = document.createElement('header');
                header.className = 'feedback__entry-header';

                const metaWrap = document.createElement('div');
                const h3 = document.createElement('h3');
                h3.className = 'feedback__entry-title';
                h3.id = `feedback-entry-${data.feedback_id}`;
                h3.textContent = `#${data.feedback_id}`;

                const dateP = document.createElement('p');
                dateP.className = 'card__subtitle';
                dateP.textContent = `${msg('feedbackDate')} `;
                const timeEl = document.createElement('time');
                timeEl.dateTime = data.feedback_date;
                timeEl.textContent = data.formatted_date || data.feedback_date;
                dateP.appendChild(timeEl);

                metaWrap.appendChild(h3);
                metaWrap.appendChild(dateP);

                const badge = document.createElement('span');
                badge.className = 'badge badge--warning';
                badge.dataset.role = 'status-badge';
                badge.textContent = msg('statusPending');

                header.appendChild(metaWrap);
                header.appendChild(badge);

                const msgP = document.createElement('p');
                msgP.className = 'feedback__message';
                msgP.textContent = data.feedback_msg;

                const respDiv = document.createElement('div');
                respDiv.className = 'feedback__response';
                respDiv.dataset.role = 'response-box';
                const pendingP = document.createElement('p');
                pendingP.className = 'feedback__pending';
                pendingP.textContent = msg('noResponse');
                respDiv.appendChild(pendingP);

                article.appendChild(header);
                article.appendChild(msgP);
                article.appendChild(respDiv);
                li.appendChild(article);

                entriesList.prepend(li);
                entriesList.hidden = false;
                if (emptyState) emptyState.hidden = true;
            }
            updateCountDisplay();
        };

        message.addEventListener('input', () => {
            showResult('');
            validate(attempted);
        });
        message.addEventListener('paste', () => {
            queueMicrotask(() => {
                showResult('');
                validate(true);
            });
        });
        message.addEventListener('blur', () => {
            if (message.value.trim() !== '') validate(true);
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (submitBtn.disabled) return;
            attempted = true;
            showResult('');

            if (!validate(true)) {
                message.focus();
                return;
            }

            submitBtn.disabled = true;
            try {
                const response = await fetch(form.getAttribute('action') || '../backend/create_feedback.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ feedback_msg: message.value.trim() }),
                });
                const payload = await response.json().catch(() => null);

                if (!response.ok || !payload || !payload.ok) {
                    showResult((payload && payload.message) ? payload.message : msg('submitFailed'), true);
                    submitBtn.disabled = false;
                    return;
                }

                attempted = false;
                form.reset();
                validate(false);
                showResult(msg('submitted'), false);
                if (payload.data) prependEntry(payload.data);
            } catch {
                showResult(msg('submitFailed'), true);
            } finally {
                submitBtn.disabled = false;
            }
        });

        form.addEventListener('reset', () => {
            attempted = false;
            showResult('');
            setTimeout(() => validate(false), 0);
        });

        validate(false);
    }

    // 2. Admin reply forms (send once, read-only)
    const adminNotice = document.getElementById('feedback-admin-notice');
    const showAdminNotice = (text, isError = false) => {
        if (!adminNotice) return;
        adminNotice.textContent = text;
        adminNotice.className = 'alert feedback__admin-notice ' + (isError ? 'alert--danger' : 'alert--success');
        adminNotice.hidden = !text;
    };

    if (entriesList) {
        entriesList.addEventListener('click', (event) => {
            const toggle = event.target.closest('.feedback__respond-toggle');
            if (toggle) {
                const targetForm = document.getElementById(toggle.getAttribute('aria-controls'));
                if (targetForm) {
                    targetForm.hidden = false;
                    toggle.setAttribute('aria-expanded', 'true');
                    toggle.hidden = true;
                    targetForm.querySelector('textarea')?.focus();
                }
                return;
            }

            const cancelBtn = event.target.closest('.feedback__reply-cancel');
            if (cancelBtn) {
                const targetForm = cancelBtn.closest('[data-respond-form]');
                const respBox = targetForm?.closest('[data-role="response-box"]');
                const toggleBtn = respBox?.querySelector('.feedback__respond-toggle');
                if (targetForm) {
                    targetForm.reset();
                    targetForm.hidden = true;
                    const errEl = targetForm.querySelector('[data-role="reply-error"]');
                    const cntEl = targetForm.querySelector('[data-role="reply-counter"]');
                    const textarea = targetForm.querySelector('textarea');
                    if (errEl) errEl.textContent = '';
                    if (cntEl) {
                        cntEl.textContent = msg('counter', { count: 0 });
                        cntEl.classList.remove('is-invalid');
                    }
                    if (textarea) textarea.setAttribute('aria-invalid', 'false');
                }
                if (toggleBtn) {
                    toggleBtn.hidden = false;
                    toggleBtn.setAttribute('aria-expanded', 'false');
                    toggleBtn.focus();
                }
            }
        });

        entriesList.querySelectorAll('[data-respond-form]').forEach((replyForm) => {
            const textarea = replyForm.querySelector('textarea');
            const counter = replyForm.querySelector('[data-role="reply-counter"]');
            const errorEl = replyForm.querySelector('[data-role="reply-error"]');
            const submitBtn = replyForm.querySelector('[data-role="reply-submit"]');
            let replyAttempted = false;

            const validateReply = (showError) => {
                const len = textarea.value.length;
                const problem = validateText(textarea.value, 'responseRequired', 'responseTooLong');
                counter.textContent = msg('counter', { count: len });
                counter.classList.toggle('is-invalid', len > 255);
                errorEl.textContent = showError ? problem : '';
                textarea.setAttribute('aria-invalid', String(showError && Boolean(problem)));
                return !problem;
            };

            textarea.addEventListener('input', () => validateReply(replyAttempted));
            textarea.addEventListener('paste', () => {
                queueMicrotask(() => validateReply(true));
            });
            textarea.addEventListener('blur', () => {
                if (textarea.value.trim() !== '') validateReply(true);
            });

            replyForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (submitBtn.disabled) return;
                replyAttempted = true;

                if (!validateReply(true)) {
                    textarea.focus();
                    return;
                }

                submitBtn.disabled = true;
                try {
                    const feedbackId = Number(replyForm.dataset.feedbackId || '0');
                    const response = await fetch(replyForm.getAttribute('action') || '../backend/respond_feedback.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            feedback_id: feedbackId,
                            response_msg: textarea.value.trim(),
                        }),
                    });
                    const payload = await response.json().catch(() => null);

                    if (!response.ok || !payload || !payload.ok) {
                        errorEl.textContent = (payload && payload.message) ? payload.message : msg('responseFailed');
                        textarea.setAttribute('aria-invalid', 'true');
                        submitBtn.disabled = false;
                        return;
                    }

                    const data = payload.data || {};
                    const item = replyForm.closest('li[data-feedback-id]');
                    const respBox = replyForm.closest('[data-role="response-box"]');
                    const badge = item?.querySelector('[data-role="status-badge"]');

                    if (respBox) {
                        respBox.textContent = '';
                        const h4 = document.createElement('h4');
                        h4.className = 'feedback__response-title';
                        h4.textContent = msg('responseTitle');

                        const dateP = document.createElement('p');
                        dateP.className = 'card__subtitle';
                        dateP.textContent = `${msg('responseDate')} `;
                        const timeEl = document.createElement('time');
                        timeEl.dateTime = data.response_date || '';
                        timeEl.textContent = data.formatted_date || data.response_date || '';
                        dateP.appendChild(timeEl);

                        const msgP = document.createElement('p');
                        msgP.className = 'feedback__message';
                        msgP.textContent = data.response_msg || '';

                        respBox.appendChild(h4);
                        respBox.appendChild(dateP);
                        respBox.appendChild(msgP);
                    }

                    if (badge) {
                        badge.className = 'badge badge--success';
                        badge.textContent = msg('statusAnswered');
                    }
                    if (item) {
                        item.dataset.status = 'answered';
                    }

                    const pendingMetric = document.getElementById('metric-pending');
                    const answeredMetric = document.getElementById('metric-answered');
                    if (pendingMetric) {
                        pendingMetric.textContent = String(Math.max(0, Number(pendingMetric.textContent) - 1));
                    }
                    if (answeredMetric) {
                        answeredMetric.textContent = String(Number(answeredMetric.textContent) + 1);
                    }

                    showAdminNotice(msg('responseSaved', { id: feedbackId }), false);
                } catch {
                    errorEl.textContent = msg('responseFailed');
                    submitBtn.disabled = false;
                }
            });
        });
    }
})();
