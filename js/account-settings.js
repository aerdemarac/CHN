/* Authenticated account settings interactions (fetch + JSON). */
(() => {
    'use strict';
    const form = document.getElementById('account-form');
    if (!form) return;

    const result = document.getElementById('account-result');
    const unsaved = document.getElementById('account-unsaved');
    const saveButton = document.getElementById('account-save');
    const messages = JSON.parse(form.dataset.messages || '{}');
    const msg = (key, params = {}) => (messages[key] || key).replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m));

    const namePattern = /^[A-Za-zçÇğĞıİöÖşŞüÜ][A-Za-zçÇğĞıİöÖşŞüÜ '.-]*$/;
    const addressPattern = /^[A-Za-zçÇğĞıİöÖşŞüÜ0-9\s,.\-\/:#'()]+$/;
    const passwordHasLetter = /[A-Za-zçÇğĞıİöÖşŞüÜ]/;
    const passwordHasDigit = /\d/;

    const fields = [...form.querySelectorAll('input, select')].filter(field => !field.readOnly && !field.disabled);
    const snapshot = () => JSON.stringify(fields.map(field => [field.name, field.type === 'checkbox' ? field.checked : field.value]));
    let initial = snapshot();
    let dirty = false;

    const maskEmailValue = (val) => {
        const trimmed = (val || '').trim();
        const at = trimmed.indexOf('@');
        if (at <= 0) return trimmed;
        const local = trimmed.slice(0, at);
        const domain = trimmed.slice(at + 1);
        if (local.length === 1) return `*@${domain}`;
        if (local.length === 2) return `${local[0]}*@${domain}`;
        return `${local[0]}${'*'.repeat(Math.min(4, local.length - 2))}${local[local.length - 1]}@${domain}`;
    };

    const maskPhoneValue = (val) => {
        const trimmed = (val || '').trim();
        if (!trimmed) return '';
        const hasPlus = trimmed.startsWith('+');
        const digits = trimmed.replace(/\D/g, '');
        const len = digits.length;
        if (len <= 4) return (hasPlus ? '+' : '') + '*'.repeat(len);
        const prefixLen = Math.min(3, len - 2);
        const prefix = (hasPlus ? '+' : '') + digits.slice(0, prefixLen);
        const suffix = digits.slice(-2);
        const maskedCount = Math.max(2, len - prefixLen - 2);
        const stars = '*'.repeat(maskedCount).replace(/(.{3})(?=.)/g, '$1 ');
        return `${prefix} ${stars} ${suffix}`;
    };

    const setSecretVisible = (wrap, visible) => {
        const input = wrap.querySelector('input');
        const masked = wrap.querySelector('.account-settings__masked');
        const btn = wrap.querySelector('[data-secret-toggle]');
        if (!input || !masked || !btn) return;
        const icon = btn.querySelector('.account-settings__eye-icon');

        input.hidden = !visible;
        masked.hidden = visible;
        btn.setAttribute('aria-pressed', String(visible));
        btn.setAttribute('aria-label', visible ? (btn.dataset.labelHide || 'Hide') : (btn.dataset.labelShow || 'Show'));
        if (icon) {
            icon.classList.toggle('account-settings__eye-icon--show', !visible);
            icon.classList.toggle('account-settings__eye-icon--hide', visible);
        }
    };

    const refreshMaskedDisplays = () => {
        form.querySelectorAll('[data-secret-field]').forEach((wrap) => {
            const type = wrap.dataset.secretField;
            const input = wrap.querySelector('input');
            const masked = wrap.querySelector('.account-settings__masked');
            if (!input || !masked) return;
            masked.textContent = type === 'email' ? maskEmailValue(input.value) : maskPhoneValue(input.value);
            if (type === 'phone' && input.value.trim() === '') {
                setSecretVisible(wrap, true);
                wrap.querySelector('[data-secret-toggle]')?.setAttribute('hidden', '');
            } else {
                wrap.querySelector('[data-secret-toggle]')?.removeAttribute('hidden');
            }
        });
    };

    form.querySelectorAll('[data-secret-field]').forEach((wrap) => {
        const input = wrap.querySelector('input');
        const btn = wrap.querySelector('[data-secret-toggle]');
        if (!input || !btn) return;
        btn.addEventListener('click', () => {
            const nextVisible = input.hidden;
            setSecretVisible(wrap, nextVisible);
            if (nextVisible && !input.readOnly) {
                input.focus();
            }
        });
    });

    const track = () => {
        dirty = snapshot() !== initial;
        unsaved.textContent = dirty ? msg('unsaved') : msg('noUnsaved');
    };

    const validate = (field) => {
        const error = document.getElementById(`${field.id}-error`);
        if (!error) return true;

        let message = '';
        const value = field.value.trim();

        if (field.required && !value) {
            message = msg('required');
        } else if (field.maxLength > 0 && field.value.length > field.maxLength) {
            message = msg('maxChars', { max: field.maxLength });
        } else if ((field.name === 'name' || field.name === 'surname') && value && !namePattern.test(value)) {
            message = msg('invalidChars');
        } else if (field.name === 'email' && (field.validity.typeMismatch || !/^[A-Za-z0-9._%+\-@]+$/.test(value) || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value))) {
            message = msg('email');
        } else if (field.name === 'phone' && value && !/^\+?[0-9\s()-]+$/.test(value)) {
            message = msg('phone');
        } else if (field.name === 'phone' && value) {
            const hasPlus = value.startsWith('+');
            const digits = value.replace(/\D/g, '');
            const normalizedLen = (hasPlus ? 1 : 0) + digits.length;
            if (digits.length < 7 || normalizedLen > 16) {
                message = msg('phone');
            }
        } else if (field.name === 'nationality' && value && !/^[A-Z]{2}$/.test(value)) {
            message = msg('nationality');
        } else if (field.name === 'full_address' && value && !addressPattern.test(value)) {
            message = msg('addressInvalid');
        } else if (field.name === 'birth_date') {
            const today = new Date();
            const localDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
            if (field.validity.badInput || (value && (Number.isNaN(Date.parse(value)) || value > localDate || value < '1900-01-01'))) {
                message = msg('birthDate');
            }
        }

        error.textContent = message;
        field.setAttribute('aria-invalid', String(Boolean(message)));
        return !message;
    };

    fields.forEach(field => {
        field.addEventListener('blur', () => validate(field));
        field.addEventListener('input', () => {
            track();
            result.textContent = '';
            validate(field);
        });
        field.addEventListener('paste', () => {
            queueMicrotask(() => {
                track();
                validate(field);
            });
        });
        field.addEventListener('change', track);
    });

    const submitAccount = async (event) => {
        event.preventDefault();
        if (saveButton.disabled) return;

        const invalid = fields.filter(field => !validate(field));
        if (invalid.length > 0) {
            result.dataset.error = 'true';
            result.textContent = msg('review');
            invalid[0].focus();
            return;
        }

        const updateUrl = form.dataset.updateUrl || form.getAttribute('action');
        if (!updateUrl) return;

        const payload = {};
        fields.forEach(field => {
            payload[field.name] = field.value.trim();
        });

        saveButton.disabled = true;
        saveButton.setAttribute('aria-busy', 'true');
        result.textContent = '';

        try {
            const response = await fetch(updateUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });

            let body = null;
            try {
                body = await response.json();
            } catch {
                body = null;
            }

            if (response.ok && body && body.ok === true) {
                const phoneField = form.querySelector('#account-phone');
                if (phoneField && typeof body.data?.phone === 'string') {
                    phoneField.value = body.data.phone;
                }
                refreshMaskedDisplays();
                form.querySelectorAll('[data-secret-field]').forEach((wrap) => {
                    const input = wrap.querySelector('input');
                    if (input && input.value.trim() !== '') {
                        setSecretVisible(wrap, false);
                    }
                });
                initial = snapshot();
                track();
                result.dataset.error = 'false';
                result.textContent = msg('validated');
                if (body.data?.language_changed) {
                    window.location.reload();
                }
                return;
            }

            result.dataset.error = 'true';
            if (body?.error === 'EMAIL_EXISTS') {
                result.textContent = msg('emailExists');
            } else if (typeof body?.message === 'string' && body.message !== '') {
                result.textContent = body.message;
            } else {
                result.textContent = msg('saveError');
            }
        } catch {
            result.dataset.error = 'true';
            result.textContent = msg('saveError');
        } finally {
            saveButton.disabled = false;
            saveButton.removeAttribute('aria-busy');
        }
    };

    form.addEventListener('submit', submitAccount);
    saveButton.addEventListener('click', submitAccount);

    form.addEventListener('reset', () => {
        fields.forEach(field => {
            field.removeAttribute('aria-invalid');
            const error = document.getElementById(`${field.id}-error`);
            if (error) error.textContent = '';
        });
        result.dataset.error = 'false';
        result.textContent = msg('cancelled');
        queueMicrotask(() => {
            refreshMaskedDisplays();
            form.querySelectorAll('[data-secret-field]').forEach((wrap) => {
                const input = wrap.querySelector('input');
                if (input && input.value.trim() !== '') {
                    setSecretVisible(wrap, false);
                }
            });
            track();
        });
    });

    window.addEventListener('beforeunload', event => {
        if (!dirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    const dialog = document.getElementById('password-dialog');
    if (!dialog) return;

    const passwordForm = document.getElementById('password-form');
    const currentPassword = document.getElementById('password-current');
    const password = document.getElementById('password-new');
    const confirmation = document.getElementById('password-confirm');
    const passwordResult = document.getElementById('password-result');
    const passwordSaveBtn = document.getElementById('password-check');
    const passwordFields = [currentPassword, password, confirmation];

    const clearPasswords = () => {
        passwordForm.reset();
        passwordFields.forEach(field => {
            field.value = '';
            field.removeAttribute('aria-invalid');
            document.getElementById(`${field.id}-error`).textContent = '';
        });
        passwordResult.dataset.error = 'false';
        passwordResult.textContent = '';
    };

    document.getElementById('password-open').addEventListener('click', () => {
        clearPasswords();
        dialog.showModal();
        currentPassword.focus();
    });

    const closePassword = () => {
        clearPasswords();
        dialog.close();
        document.getElementById('password-open').focus();
    };

    document.getElementById('password-cancel').addEventListener('click', closePassword);
    dialog.addEventListener('close', () => {
        clearPasswords();
        document.getElementById('password-open').focus();
    });
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        closePassword();
    });
    window.addEventListener('pagehide', clearPasswords);

    const submitPassword = async (event) => {
        event.preventDefault();
        if (passwordSaveBtn.disabled) return;

        const currentVal = currentPassword.value;
        const val = password.value;
        const validPw = val.length >= 8 && val.length <= 255 && passwordHasLetter.test(val) && passwordHasDigit.test(val);
        const newPwError = !validPw
            ? msg('passwordShort')
            : (currentVal !== '' && val === currentVal ? msg('passwordSame') : '');
        const errors = [
            currentVal !== '' ? '' : msg('passwordCurrentRequired'),
            newPwError,
            !confirmation.value || confirmation.value !== val ? msg('passwordMismatch') : '',
        ];

        passwordFields.forEach((field, index) => {
            field.setAttribute('aria-invalid', String(Boolean(errors[index])));
            document.getElementById(`${field.id}-error`).textContent = errors[index];
        });

        const invalid = passwordFields.find((field, index) => errors[index]);
        passwordResult.textContent = '';
        if (invalid) {
            invalid.focus();
            return;
        }

        const passwordUrl = passwordForm.dataset.passwordUrl || passwordForm.getAttribute('action');
        if (!passwordUrl) return;

        passwordSaveBtn.disabled = true;
        passwordSaveBtn.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(passwordUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    current_password: currentVal,
                    new_password: val,
                    password_confirm: confirmation.value,
                }),
            });

            let body = null;
            try {
                body = await response.json();
            } catch {
                body = null;
            }

            if (response.ok && body && body.ok === true) {
                clearPasswords();
                passwordResult.dataset.error = 'false';
                passwordResult.textContent = msg('passwordPassed');
                return;
            }

            if (body?.error === 'INVALID_CURRENT_PASSWORD' || body?.error === 'PASSWORD_UNCHANGED') {
                const isSame = body.error === 'PASSWORD_UNCHANGED';
                const targetField = isSame ? password : currentPassword;
                const errText = msg(isSame ? 'passwordSame' : 'passwordCurrentInvalid');
                if (!isSame) currentPassword.value = '';
                targetField.setAttribute('aria-invalid', 'true');
                document.getElementById(`${targetField.id}-error`).textContent = errText;
                passwordResult.dataset.error = 'true';
                passwordResult.textContent = errText;
                targetField.focus();
                return;
            }

            passwordResult.dataset.error = 'true';
            passwordResult.textContent = (typeof body?.message === 'string' && body.message !== '')
                ? body.message
                : msg('passwordError');
        } catch {
            passwordResult.dataset.error = 'true';
            passwordResult.textContent = msg('passwordError');
        } finally {
            passwordSaveBtn.disabled = false;
            passwordSaveBtn.removeAttribute('aria-busy');
        }
    };

    passwordForm.addEventListener('submit', submitPassword);
    passwordSaveBtn.addEventListener('click', submitPassword);

    // -------------------------------------------------------------------------
    // Two-Factor Authentication (Email OTP) management
    // -------------------------------------------------------------------------
    const twofaSection = document.getElementById('twofa-section');
    const enableDialog = document.getElementById('twofa-enable-dialog');
    const disableDialog = document.getElementById('twofa-disable-dialog');
    if (!twofaSection || !enableDialog || !disableDialog) return;

    const twofaUrl = twofaSection.dataset.twofaUrl || '';
    const twofaMessages = JSON.parse(twofaSection.dataset.messages || '{}');
    const tMsg = (key, params = {}) => (twofaMessages[key] || key).replace(/\{(\w+)\}/g, (m, k) => (k in params ? String(params[k]) : m));

    const statusBadge = document.getElementById('twofa-status-badge');
    const enabledMeta = document.getElementById('twofa-enabled-meta');
    const toggleBtn = document.getElementById('twofa-toggle-btn');

    const enableStep1 = document.getElementById('twofa-enable-step1');
    const enableStep2 = document.getElementById('twofa-enable-step2');
    const enableDesc = document.getElementById('twofa-enable-desc');
    const step2Intro = document.getElementById('twofa-step2-intro');
    const enablePassword = document.getElementById('twofa-enable-password');
    const enablePasswordError = document.getElementById('twofa-enable-password-error');
    const enableCode = document.getElementById('twofa-enable-code');
    const enableCodeError = document.getElementById('twofa-enable-code-error');
    const sendCodeBtn = document.getElementById('twofa-send-code');
    const confirmEnableBtn = document.getElementById('twofa-confirm-enable');
    const resendEnableBtn = document.getElementById('twofa-resend-enable');
    const enableResult = document.getElementById('twofa-enable-result');

    const disableForm = document.getElementById('twofa-disable-form');
    const disablePassword = document.getElementById('twofa-disable-password');
    const disablePasswordError = document.getElementById('twofa-disable-password-error');
    const confirmDisableBtn = document.getElementById('twofa-confirm-disable');
    const disableResult = document.getElementById('twofa-disable-result');

    let isEnabled = twofaSection.dataset.enabled === 'true';
    let inEnableStep2 = false;
    let enableCooldownTimer = null;
    let enableCooldownSec = 0;
    let enableResendsLeft = 0;

    const stopEnableTimer = () => {
        if (enableCooldownTimer !== null) {
            window.clearInterval(enableCooldownTimer);
            enableCooldownTimer = null;
        }
    };

    const updateEnableResendButton = () => {
        if (enableResendsLeft <= 0) {
            resendEnableBtn.disabled = true;
            resendEnableBtn.textContent = tMsg('resendLabel');
            return;
        }
        if (enableCooldownSec > 0) {
            resendEnableBtn.disabled = true;
            resendEnableBtn.textContent = tMsg('resendWait', { seconds: enableCooldownSec });
        } else {
            resendEnableBtn.disabled = false;
            resendEnableBtn.textContent = tMsg('resendLabel');
        }
    };

    const startEnableCooldown = (seconds, remainingCount) => {
        stopEnableTimer();
        enableCooldownSec = Math.max(0, Number(seconds) || 0);
        if (typeof remainingCount === 'number') {
            enableResendsLeft = Math.max(0, remainingCount);
        }
        updateEnableResendButton();
        if (enableCooldownSec > 0 && enableResendsLeft > 0) {
            enableCooldownTimer = window.setInterval(() => {
                enableCooldownSec = Math.max(0, enableCooldownSec - 1);
                updateEnableResendButton();
                if (enableCooldownSec <= 0) {
                    stopEnableTimer();
                }
            }, 1000);
        }
    };

    const postTwofa = async (payload) => {
        try {
            const response = await fetch(twofaUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });
            let body = null;
            try {
                body = await response.json();
            } catch {
                body = null;
            }
            if (!body || typeof body !== 'object') {
                return { ok: false, error: 'SERVER_ERROR', data: {} };
            }
            if (response.ok && body.ok === true) {
                return { ok: true, data: body.data || {} };
            }
            return {
                ok: false,
                error: typeof body.error === 'string' ? body.error : 'SERVER_ERROR',
                message: typeof body.message === 'string' ? body.message : '',
                data: body.data && typeof body.data === 'object' ? body.data : {},
            };
        } catch {
            return { ok: false, error: 'NETWORK_ERROR', data: {} };
        }
    };

    const syncTwofaSummary = (enabled, enabledDateFormatted = '') => {
        isEnabled = enabled;
        twofaSection.dataset.enabled = enabled ? 'true' : 'false';
        statusBadge.textContent = enabled ? tMsg('statusOn') : tMsg('statusOff');
        statusBadge.classList.toggle('account-settings__badge--on', enabled);
        statusBadge.classList.toggle('account-settings__badge--off', !enabled);
        toggleBtn.textContent = enabled ? tMsg('disableButton') : tMsg('enableButton');
        toggleBtn.classList.toggle('btn--primary', !enabled);
        toggleBtn.classList.toggle('btn--outline', enabled);
        if (enabled && enabledDateFormatted) {
            enabledMeta.textContent = tMsg('enabledSince', { date: enabledDateFormatted });
            enabledMeta.hidden = false;
        } else {
            enabledMeta.textContent = '';
            enabledMeta.hidden = true;
        }
    };

    const resetEnableDialog = () => {
        stopEnableTimer();
        inEnableStep2 = false;
        enableStep1.reset();
        enableStep2.reset();
        enableStep1.hidden = false;
        enableStep2.hidden = true;
        enableDesc.hidden = false;
        enablePassword.value = '';
        enablePassword.removeAttribute('aria-invalid');
        enablePasswordError.textContent = '';
        enableCode.value = '';
        enableCode.removeAttribute('aria-invalid');
        enableCodeError.textContent = '';
        enableResult.dataset.error = 'false';
        enableResult.textContent = '';
    };

    const resetDisableDialog = () => {
        disableForm.reset();
        disablePassword.value = '';
        disablePassword.removeAttribute('aria-invalid');
        disablePasswordError.textContent = '';
        disableResult.dataset.error = 'false';
        disableResult.textContent = '';
    };

    const closeEnableDialog = async (notifyServer = true) => {
        const wasStep2 = inEnableStep2;
        resetEnableDialog();
        if (enableDialog.open) enableDialog.close();
        if (notifyServer && wasStep2) {
            await postTwofa({ action: 'cancel_enable' });
        }
        toggleBtn.focus();
    };

    const closeDisableDialog = () => {
        resetDisableDialog();
        if (disableDialog.open) disableDialog.close();
        toggleBtn.focus();
    };

    toggleBtn.addEventListener('click', () => {
        if (isEnabled) {
            resetDisableDialog();
            disableDialog.showModal();
            disablePassword.focus();
        } else {
            resetEnableDialog();
            enableDialog.showModal();
            enablePassword.focus();
        }
    });

    document.getElementById('twofa-enable-cancel1').addEventListener('click', () => closeEnableDialog(false));
    document.getElementById('twofa-enable-cancel2').addEventListener('click', () => closeEnableDialog(true));
    enableDialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeEnableDialog(true);
    });

    document.getElementById('twofa-disable-cancel').addEventListener('click', closeDisableDialog);
    disableDialog.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeDisableDialog();
    });

    window.addEventListener('pagehide', () => {
        resetEnableDialog();
        resetDisableDialog();
    });

    enableCode.addEventListener('paste', (event) => {
        const pasted = (event.clipboardData || window.clipboardData)?.getData('text');
        if (pasted) {
            event.preventDefault();
            enableCode.value = pasted.replace(/\s+/g, '').slice(0, 6);
        }
    });
    enableCode.addEventListener('input', () => {
        const compact = enableCode.value.replace(/\s+/g, '');
        if (compact !== enableCode.value) {
            enableCode.value = compact.slice(0, 6);
        }
    });

    const handleStartEnable = async (event) => {
        event.preventDefault();
        if (sendCodeBtn.disabled) return;

        const currentVal = enablePassword.value;
        enableResult.textContent = '';
        if (!currentVal) {
            enablePassword.setAttribute('aria-invalid', 'true');
            enablePasswordError.textContent = tMsg('passwordRequired');
            enablePassword.focus();
            return;
        }
        enablePassword.setAttribute('aria-invalid', 'false');
        enablePasswordError.textContent = '';

        sendCodeBtn.disabled = true;
        sendCodeBtn.setAttribute('aria-busy', 'true');

        const res = await postTwofa({
            action: 'start_enable',
            current_password: currentVal,
        });

        sendCodeBtn.disabled = false;
        sendCodeBtn.removeAttribute('aria-busy');

        if (res.ok) {
            enablePassword.value = '';
            inEnableStep2 = true;
            enableStep1.hidden = true;
            enableDesc.hidden = true;
            enableStep2.hidden = false;
            const masked = res.data.masked_email || twofaSection.dataset.maskedEmail || '';
            step2Intro.textContent = tMsg('step2Intro', { email: masked });
            enableResult.dataset.error = 'false';
            enableResult.textContent = '';
            startEnableCooldown(
                Number(res.data.resend_cooldown ?? 60),
                Number(res.data.resends_remaining ?? 3)
            );
            enableCode.focus();
            return;
        }

        enableResult.dataset.error = 'true';
        if (res.error === 'INVALID_CURRENT_PASSWORD') {
            enablePassword.value = '';
            enablePassword.setAttribute('aria-invalid', 'true');
            enablePasswordError.textContent = tMsg('passwordInvalid');
            enableResult.textContent = '';
            enablePassword.focus();
        } else if (res.error === 'RESEND_COOLDOWN') {
            enableResult.textContent = tMsg('resendCooldown', { seconds: Number(res.data.retry_after ?? 60) });
        } else if (res.error === 'TWOFA_EMAIL_FAILED') {
            enableResult.textContent = tMsg('emailFailed');
        } else {
            enableResult.textContent = tMsg('genericError');
        }
    };

    enableStep1.addEventListener('submit', handleStartEnable);
    sendCodeBtn.addEventListener('click', handleStartEnable);

    const handleConfirmEnable = async (event) => {
        event.preventDefault();
        if (confirmEnableBtn.disabled) return;

        const cleanCode = enableCode.value.replace(/\s+/g, '');
        enableResult.textContent = '';
        if (!cleanCode) {
            enableCode.setAttribute('aria-invalid', 'true');
            enableCodeError.textContent = tMsg('codeRequired');
            enableCode.focus();
            return;
        }
        if (!/^\d{6}$/.test(cleanCode)) {
            enableCode.setAttribute('aria-invalid', 'true');
            enableCodeError.textContent = tMsg('codeInvalid');
            enableCode.focus();
            return;
        }
        enableCode.setAttribute('aria-invalid', 'false');
        enableCodeError.textContent = '';

        confirmEnableBtn.disabled = true;
        confirmEnableBtn.setAttribute('aria-busy', 'true');

        const res = await postTwofa({
            action: 'confirm_enable',
            code: cleanCode,
        });

        confirmEnableBtn.disabled = false;
        confirmEnableBtn.removeAttribute('aria-busy');

        if (res.ok) {
            syncTwofaSummary(true, res.data.enabled_at_formatted || '');
            await closeEnableDialog(false);
            return;
        }

        enableResult.dataset.error = 'true';
        if (res.error === 'INVALID_CODE') {
            const rem = res.data.attempts_remaining;
            const text = typeof rem === 'number'
                ? tMsg('codeIncorrectRemaining', { count: rem })
                : tMsg('codeIncorrect');
            enableCode.value = '';
            enableCode.setAttribute('aria-invalid', 'true');
            enableCodeError.textContent = text;
            enableResult.textContent = '';
            enableCode.focus();
            return;
        }

        if (['CODE_EXPIRED', 'TOO_MANY_ATTEMPTS', 'ENABLE_SESSION_EXPIRED'].includes(res.error)) {
            const keyMap = {
                CODE_EXPIRED: 'codeExpired',
                TOO_MANY_ATTEMPTS: 'tooManyAttempts',
                ENABLE_SESSION_EXPIRED: 'sessionExpired',
            };
            resetEnableDialog();
            enableResult.dataset.error = 'true';
            enableResult.textContent = tMsg(keyMap[res.error]);
            enablePassword.focus();
            return;
        }

        enableResult.textContent = tMsg('genericError');
    };

    enableStep2.addEventListener('submit', handleConfirmEnable);
    confirmEnableBtn.addEventListener('click', handleConfirmEnable);

    resendEnableBtn.addEventListener('click', async () => {
        if (resendEnableBtn.disabled) return;
        enableResult.textContent = '';
        resendEnableBtn.disabled = true;
        resendEnableBtn.setAttribute('aria-busy', 'true');

        const res = await postTwofa({ action: 'resend_enable' });
        resendEnableBtn.removeAttribute('aria-busy');

        if (res.ok) {
            startEnableCooldown(
                Number(res.data.resend_cooldown ?? 60),
                Number(res.data.resends_remaining ?? Math.max(0, enableResendsLeft - 1))
            );
            enableResult.dataset.error = 'false';
            enableResult.textContent = tMsg('resendSent');
            enableCode.value = '';
            enableCode.focus();
            return;
        }

        enableResult.dataset.error = 'true';
        if (res.error === 'RESEND_COOLDOWN') {
            const waitSec = Number(res.data.retry_after ?? 60);
            startEnableCooldown(waitSec);
            enableResult.textContent = tMsg('resendCooldown', { seconds: waitSec });
        } else if (res.error === 'RESEND_LIMIT_REACHED') {
            enableResendsLeft = 0;
            stopEnableTimer();
            updateEnableResendButton();
            enableResult.textContent = tMsg('resendLimit');
        } else if (['CODE_EXPIRED', 'ENABLE_SESSION_EXPIRED'].includes(res.error)) {
            resetEnableDialog();
            enableResult.dataset.error = 'true';
            enableResult.textContent = tMsg(res.error === 'CODE_EXPIRED' ? 'codeExpired' : 'sessionExpired');
            enablePassword.focus();
        } else if (res.error === 'TWOFA_EMAIL_FAILED') {
            updateEnableResendButton();
            enableResult.textContent = tMsg('emailFailed');
        } else {
            updateEnableResendButton();
            enableResult.textContent = tMsg('genericError');
        }
    });

    const handleDisable = async (event) => {
        event.preventDefault();
        if (confirmDisableBtn.disabled) return;

        const currentVal = disablePassword.value;
        disableResult.textContent = '';
        if (!currentVal) {
            disablePassword.setAttribute('aria-invalid', 'true');
            disablePasswordError.textContent = tMsg('passwordRequired');
            disablePassword.focus();
            return;
        }
        disablePassword.setAttribute('aria-invalid', 'false');
        disablePasswordError.textContent = '';

        confirmDisableBtn.disabled = true;
        confirmDisableBtn.setAttribute('aria-busy', 'true');

        const res = await postTwofa({
            action: 'disable',
            current_password: currentVal,
        });

        confirmDisableBtn.disabled = false;
        confirmDisableBtn.removeAttribute('aria-busy');

        if (res.ok) {
            syncTwofaSummary(false);
            closeDisableDialog();
            return;
        }

        disableResult.dataset.error = 'true';
        if (res.error === 'INVALID_CURRENT_PASSWORD') {
            disablePassword.value = '';
            disablePassword.setAttribute('aria-invalid', 'true');
            disablePasswordError.textContent = tMsg('passwordInvalid');
            disableResult.textContent = '';
            disablePassword.focus();
        } else {
            disableResult.textContent = tMsg('genericError');
        }
    };

    disableForm.addEventListener('submit', handleDisable);
    confirmDisableBtn.addEventListener('click', handleDisable);
})();
