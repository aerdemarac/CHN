document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggles();
    initLoginForm();
    initRegisterForm();
    initForgotPasswordForm();
    initResetPasswordForm();
});

function initPasswordToggles() {
    document.querySelectorAll('.auth-form__toggle').forEach((toggle) => {
        const input = document.getElementById(toggle.getAttribute('aria-controls'));
        const icon = toggle.querySelector('.icon');
        if (!input) return;

        toggle.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(show));
            toggle.setAttribute('aria-label', show
                ? (toggle.dataset.labelHide || 'Hide password')
                : (toggle.dataset.labelShow || 'Show password'));
            icon?.classList.toggle('icon--eye', !show);
            icon?.classList.toggle('icon--eye-slash', show);
        });
    });
}

function initLoginForm() {
    const form = document.getElementById('login-form');
    if (!form) return;

    const msg = getMessages(form);
    const notice = document.getElementById('login-notice');
    const resendWrap = document.getElementById('login-resend-wrap');
    const resendBtn = document.getElementById('login-resend-btn');
    const loginTitle = document.getElementById('login-title');
    const loginSubtitle = document.getElementById('login-subtitle');
    const loginFooter = document.getElementById('login-footer');
    const twofaForm = document.getElementById('twofa-form');
    const twofaCodeInput = document.getElementById('twofa-code');
    const twofaResendBtn = document.getElementById('twofa-resend-btn');
    const twofaCancelBtn = document.getElementById('twofa-cancel-btn');
    const twofaMsg = twofaForm ? getMessages(twofaForm) : null;

    let resendTimerId = null;
    let resendRemainingSeconds = 0;
    let resendsLeft = 0;

    const stopResendTimer = () => {
        if (resendTimerId !== null) {
            window.clearInterval(resendTimerId);
            resendTimerId = null;
        }
    };

    const updateResendButton = () => {
        if (!twofaResendBtn || !twofaMsg) return;
        if (resendsLeft <= 0) {
            twofaResendBtn.disabled = true;
            twofaResendBtn.textContent = twofaMsg('resend_label');
            return;
        }
        if (resendRemainingSeconds > 0) {
            twofaResendBtn.disabled = true;
            twofaResendBtn.textContent = formatMsg(twofaMsg('resend_wait'), { seconds: resendRemainingSeconds });
        } else {
            twofaResendBtn.disabled = false;
            twofaResendBtn.textContent = twofaMsg('resend_label');
        }
    };

    const startResendCooldown = (seconds, remainingCount) => {
        stopResendTimer();
        resendRemainingSeconds = Math.max(0, Number(seconds) || 0);
        if (typeof remainingCount === 'number') {
            resendsLeft = Math.max(0, remainingCount);
        }
        updateResendButton();
        if (resendRemainingSeconds > 0 && resendsLeft > 0) {
            resendTimerId = window.setInterval(() => {
                resendRemainingSeconds = Math.max(0, resendRemainingSeconds - 1);
                updateResendButton();
                if (resendRemainingSeconds <= 0) {
                    stopResendTimer();
                }
            }, 1000);
        }
    };

    const enterTwoFactorStep = (data) => {
        if (!twofaForm || !twofaCodeInput) return;
        form.hidden = true;
        if (loginFooter) loginFooter.hidden = true;
        if (resendWrap) resendWrap.hidden = true;
        twofaForm.hidden = false;
        form.password.value = '';

        const maskedEmail = typeof data?.masked_email === 'string' ? data.masked_email : '';
        if (loginTitle && loginTitle.dataset.twofaTitle) {
            loginTitle.textContent = loginTitle.dataset.twofaTitle;
        }
        if (loginSubtitle && loginSubtitle.dataset.twofaSubtitle) {
            loginSubtitle.textContent = formatMsg(loginSubtitle.dataset.twofaSubtitle, { email: maskedEmail });
        }

        twofaCodeInput.value = '';
        twofaCodeInput.removeAttribute('aria-invalid');
        const codeErr = document.getElementById('twofa-code-error');
        if (codeErr) codeErr.textContent = '';

        startResendCooldown(
            Number(data?.resend_cooldown ?? 60),
            Number(data?.resends_remaining ?? 3)
        );
        twofaCodeInput.focus();
    };

    const exitTwoFactorStep = (noticeType = '', noticeText = '') => {
        stopResendTimer();
        if (twofaForm) twofaForm.hidden = true;
        form.hidden = false;
        if (loginFooter) loginFooter.hidden = false;

        if (loginTitle && loginTitle.dataset.defaultTitle) {
            loginTitle.textContent = loginTitle.dataset.defaultTitle;
        }
        if (loginSubtitle && loginSubtitle.dataset.defaultSubtitle) {
            loginSubtitle.textContent = loginSubtitle.dataset.defaultSubtitle;
        }

        if (twofaCodeInput) {
            twofaCodeInput.value = '';
            twofaCodeInput.removeAttribute('aria-invalid');
        }
        const codeErr = document.getElementById('twofa-code-error');
        if (codeErr) codeErr.textContent = '';

        if (noticeType && noticeText) {
            showNotice(notice, noticeType, noticeText);
        } else {
            hideNotice(notice);
        }

        form.password.value = '';
        (form.email.value.trim() ? form.password : form.email).focus();
    };

    if (twofaForm && twofaForm.dataset.active === 'true') {
        startResendCooldown(
            Number(twofaForm.dataset.resendCooldown || 0),
            Number(twofaForm.dataset.resendsRemaining || 0)
        );
        if (twofaCodeInput) {
            twofaCodeInput.focus();
        }
    }

    if (twofaCodeInput) {
        twofaCodeInput.addEventListener('paste', (event) => {
            const pasted = (event.clipboardData || window.clipboardData)?.getData('text');
            if (pasted) {
                event.preventDefault();
                twofaCodeInput.value = pasted.replace(/\s+/g, '').slice(0, 6);
                twofaCodeInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
        twofaCodeInput.addEventListener('input', () => {
            const compact = twofaCodeInput.value.replace(/\s+/g, '');
            if (compact !== twofaCodeInput.value) {
                twofaCodeInput.value = compact.slice(0, 6);
            }
        });
    }

    if (twofaForm && twofaMsg) {
        twofaForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            hideNotice(notice);

            const codeOk = validateField(twofaCodeInput, 'twofa-code-error', (value) => {
                const compact = value.replace(/\s+/g, '');
                if (!compact) return twofaMsg('code_required');
                if (!/^\d{6}$/.test(compact)) return twofaMsg('code_invalid');
                return '';
            });

            if (!codeOk) {
                twofaCodeInput.focus();
                return;
            }

            const cleanCode = twofaCodeInput.value.replace(/\s+/g, '');
            const result = await sendForm(twofaForm, { action: 'verify', code: cleanCode });

            if (result.ok) {
                stopResendTimer();
                const target = safeRedirect(result.data?.redirect);
                if (target) {
                    window.location.assign(target);
                    return;
                }
            }

            if (result.error === 'INVALID_CODE') {
                const remaining = result.data?.attempts_remaining;
                const text = typeof remaining === 'number'
                    ? formatMsg(twofaMsg('INVALID_CODE_REMAINING'), { count: remaining })
                    : twofaMsg('INVALID_CODE');
                showNotice(notice, 'danger', text);
                twofaCodeInput.value = '';
                twofaCodeInput.focus();
                return;
            }

            if (['ACCOUNT_LOCKED', 'ACCOUNT_BANNED', 'ACCOUNT_NOT_VERIFIED', 'CODE_EXPIRED', 'TWOFA_SESSION_EXPIRED'].includes(result.error)) {
                const type = result.error === 'ACCOUNT_NOT_VERIFIED' ? 'warning' : 'danger';
                exitTwoFactorStep(type, twofaMsg(result.error));
                return;
            }

            showNotice(notice, 'danger', twofaMsg(knownCode(result.error, ['INVALID_CODE_FORMAT', 'network_error'])));
            twofaCodeInput.focus();
        });
    }

    if (twofaResendBtn && twofaForm && twofaMsg) {
        twofaResendBtn.addEventListener('click', async () => {
            if (twofaResendBtn.disabled) return;
            hideNotice(notice);
            twofaResendBtn.disabled = true;
            twofaResendBtn.setAttribute('aria-busy', 'true');

            const result = await postJson(twofaForm.dataset.resendEndpoint, { action: 'resend' });
            twofaResendBtn.removeAttribute('aria-busy');

            if (result.ok) {
                startResendCooldown(
                    Number(result.data?.resend_cooldown ?? 60),
                    Number(result.data?.resends_remaining ?? Math.max(0, resendsLeft - 1))
                );
                showNotice(notice, 'success', twofaMsg('resend_sent'));
                if (twofaCodeInput) {
                    twofaCodeInput.value = '';
                    twofaCodeInput.focus();
                }
                return;
            }

            if (result.error === 'RESEND_COOLDOWN') {
                const waitSec = Number(result.data?.retry_after ?? 60);
                startResendCooldown(waitSec);
                showNotice(notice, 'warning', formatMsg(twofaMsg('RESEND_COOLDOWN'), { seconds: waitSec }));
                return;
            }

            if (result.error === 'RESEND_LIMIT_REACHED') {
                resendsLeft = 0;
                stopResendTimer();
                updateResendButton();
                showNotice(notice, 'warning', twofaMsg('RESEND_LIMIT_REACHED'));
                return;
            }

            if (['CODE_EXPIRED', 'TWOFA_SESSION_EXPIRED'].includes(result.error)) {
                exitTwoFactorStep('danger', twofaMsg(result.error));
                return;
            }

            updateResendButton();
            showNotice(notice, 'danger', twofaMsg(knownCode(result.error, ['TWOFA_EMAIL_FAILED', 'network_error'])));
        });
    }

    if (twofaCancelBtn && twofaForm) {
        twofaCancelBtn.addEventListener('click', async () => {
            twofaCancelBtn.disabled = true;
            await postJson(twofaForm.dataset.cancelEndpoint, { action: 'cancel' });
            twofaCancelBtn.disabled = false;
            exitTwoFactorStep();
        });
    }

    if (resendBtn) {
        resendBtn.addEventListener('click', async () => {
            const emailOk = validateField(form.email, 'email-error', (value) => {
                if (!value) return msg('email_required');
                if (!form.email.validity.valid) return msg('email_invalid');
                return '';
            });
            if (!emailOk) {
                form.email.focus();
                return;
            }

            resendBtn.disabled = true;
            resendBtn.setAttribute('aria-busy', 'true');
            const result = await postJson(resendBtn.dataset.endpoint, {
                email: form.email.value.trim(),
            });
            resendBtn.disabled = false;
            resendBtn.removeAttribute('aria-busy');

            if (result.ok) {
                if (resendWrap) resendWrap.hidden = true;
                showNotice(notice, 'success', msg('resend_sent'));
                return;
            }

            showNotice(notice, 'danger', msg(knownCode(result.error, ['INVALID_INPUT', 'network_error'])));
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideNotice(notice);
        if (resendWrap) resendWrap.hidden = true;

        const emailOk = validateField(form.email, 'email-error', (value) => {
            if (!value) return msg('email_required');
            if (!form.email.validity.valid) return msg('email_invalid');
            return '';
        });

        const passwordOk = validateField(form.password, 'password-error', (value) => {
            if (!value) return msg('password_required');
            return '';
        });

        if (!emailOk || !passwordOk) {
            (emailOk ? form.password : form.email).focus();
            return;
        }

        const result = await sendForm(form, {
            email: form.email.value.trim(),
            password: form.password.value,
        });

        if (result.ok) {
            if (result.data?.two_factor_required === true) {
                enterTwoFactorStep(result.data);
                return;
            }
            const target = safeRedirect(result.data?.redirect);
            if (target) {
                window.location.assign(target);
                return;
            }
        }

        if (result.error === 'TWOFA_RATE_LIMITED') {
            const waitSec = Number(result.data?.retry_after ?? 60);
            showNotice(notice, 'warning', formatMsg(msg('TWOFA_RATE_LIMITED'), { seconds: waitSec }));
            return;
        }

        const type = result.error === 'ACCOUNT_NOT_VERIFIED' ? 'warning' : 'danger';
        showNotice(notice, type, msg(knownCode(result.error, [
            'ACCOUNT_NOT_VERIFIED',
            'ACCOUNT_LOCKED',
            'ACCOUNT_BANNED',
            'INVALID_CREDENTIALS',
            'TWOFA_EMAIL_FAILED',
            'network_error',
        ])));
        if (resendWrap) {
            resendWrap.hidden = result.error !== 'ACCOUNT_NOT_VERIFIED';
        }
        if (result.error === 'INVALID_CREDENTIALS' || result.error === 'ACCOUNT_LOCKED' || result.error === 'ACCOUNT_BANNED') {
            form.password.value = '';
            form.password.focus();
        }
    });
}

function initRegisterForm() {
    const form = document.getElementById('register-form');
    if (!form) return;

    const msg = getMessages(form);
    const namePattern = /^\p{L}[\p{L}\p{M}\s'.-]*$/u;
    const phonePattern = /^\+?[0-9\s()-]+$/;
    const phoneLocalPattern = /^[0-9\s()-]+$/;
    const documentPattern = /^[A-Za-z0-9\s-]+$/;
    const addressPattern = /^[A-Za-zçÇğĞıİöÖşŞüÜ0-9\s,.\-\/:#'()]+$/;

    const updateNationalIdKeyboard = () => {
        if (form.nationality.value === 'TR') {
            form.national_id.setAttribute('inputmode', 'numeric');
        } else {
            form.national_id.removeAttribute('inputmode');
        }
    };

    form.nationality.addEventListener('change', updateNationalIdKeyboard);
    updateNationalIdKeyboard();

    const normalizeDialCode = (raw) => {
        const digits = String(raw || '').replace(/\D/g, '').slice(0, 4);
        return digits ? `+${digits}` : '';
    };

    const updatePhoneConstraints = () => {
        if (!form.phone_code) return;
        const codeDigits = form.phone_code.value.replace(/\D/g, '');
        const maxLocalDigits = Math.max(5, 15 - codeDigits.length);
        form.phone.maxLength = maxLocalDigits;
    };

    const resolveDialCode = (raw) => {
        const trimmed = String(raw || '').trim();
        const codeList = document.getElementById('phone-code-list');
        if (codeList && trimmed !== '') {
            const upper = trimmed.toUpperCase();
            const byIso = [...codeList.options].find(
                (opt) => opt.textContent.trim().toUpperCase() === upper
            );
            if (byIso) return byIso.value;
        }
        return normalizeDialCode(trimmed);
    };

    if (form.phone_code) {
        form.phone_code.addEventListener('input', () => {
            updatePhoneConstraints();
        });
        form.phone_code.addEventListener('change', () => {
            const resolved = resolveDialCode(form.phone_code.value);
            if (resolved) {
                form.phone_code.value = resolved;
            }
            updatePhoneConstraints();
        });
        form.phone_code.addEventListener('blur', () => {
            const resolved = resolveDialCode(form.phone_code.value);
            form.phone_code.value = resolved;
            updatePhoneConstraints();
        });
        updatePhoneConstraints();
    }

    form.phone.addEventListener('input', () => {
        const cleaned = form.phone.value.replace(/[^\d\s()-]/g, '');
        if (cleaned !== form.phone.value) {
            form.phone.value = cleaned;
        }
    });

    form.phone.addEventListener('paste', (event) => {
        const pasted = (event.clipboardData || window.clipboardData)?.getData('text');
        if (pasted) {
            event.preventDefault();
            const normalized = normalizePhone(pasted);
            const codeList = document.getElementById('phone-code-list');
            if (form.phone_code && codeList && normalized.startsWith('+')) {
                const options = [...codeList.options]
                    .map((opt) => opt.value)
                    .sort((a, b) => b.length - a.length);
                const matchedCode = options.find((code) => normalized.startsWith(code));
                if (matchedCode) {
                    form.phone_code.value = matchedCode;
                    updatePhoneConstraints();
                    form.phone.value = normalized.slice(matchedCode.length).slice(0, form.phone.maxLength);
                    form.phone.dispatchEvent(new Event('input', { bubbles: true }));
                    return;
                }
            }
            const digitsOnly = normalized.replace(/\D/g, '').slice(0, form.phone.maxLength || 15);
            form.phone.value = digitsOnly;
            form.phone.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });

    const getNameError = (value, field) => {
        if (!value) return msg(`${field}_required`);
        if (!namePattern.test(value)) return msg(`${field}_invalid`);
        return '';
    };

    const notice = document.getElementById('register-notice');
    const getTermsError = () => (form.terms_accepted.checked ? '' : msg('TERMS_NOT_ACCEPTED'));

    initTermsDialog();
    form.terms_accepted.addEventListener('change', () => {
        if (form.terms_accepted.checked) {
            validateField(form.terms_accepted, 'terms-accepted-error', getTermsError);
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideNotice(notice);
        const password = form.password.value;

        const checks = [
            [form.first_name, 'first-name-error', (value) => getNameError(value, 'first_name')],
            [form.last_name, 'last-name-error', (value) => getNameError(value, 'last_name')],
            [form.birth_date, 'birth-date-error', (value) => {
                if (form.birth_date.validity.badInput) return msg('birth_date_invalid');
                if (!value) return msg('birth_date_required');
                if (!form.birth_date.validity.valid) return msg('birth_date_invalid');
                return '';
            }],
            [form.gender, 'gender-error', (value) => {
                if (value !== 'female' && value !== 'male') return msg('gender_required');
                return '';
            }],
            [form.nationality, 'nationality-error', (value) => {
                if (!value) return msg('nationality_required');
                return '';
            }],
            [form.national_id, 'national-id-error', (value) => {
                if (!value) return msg('national_id_required');
                if (form.nationality.value === 'TR') {
                    if (!isValidTcKimlikNo(value.replace(/\s/g, ''))) return msg('tc_invalid');
                    return '';
                }
                const clean = value.replace(/[\s-]/g, '');
                if (!documentPattern.test(value) || clean.length < 5 || clean.length > 50 || value.length > 50) {
                    return msg('national_id_invalid');
                }
                return '';
            }],
            [form.email, 'email-error', (value) => {
                if (!value) return msg('email_required');
                if (!form.email.validity.valid) return msg('email_invalid');
                return '';
            }],
            [form.phone, 'phone-error', (value) => {
                if (!value) return msg('phone_required');
                const localDigits = value.replace(/\D/g, '');
                if (!localDigits) return msg('phone_required');
                if (form.phone_code) {
                    const normalizedCode = resolveDialCode(form.phone_code.value);
                    const codeDigits = normalizedCode.replace(/\D/g, '');
                    const totalDigits = codeDigits.length + localDigits.length;
                    if (!/^\+[1-9]\d{0,3}$/.test(normalizedCode) || !phoneLocalPattern.test(value) || localDigits.length < 5 || totalDigits < 7 || totalDigits > 15) {
                        return msg('phone_invalid');
                    }
                    form.phone_code.value = normalizedCode;
                    return '';
                }
                const normalized = normalizePhone(value);
                if (!phonePattern.test(value) || localDigits.length < 7 || normalized.length > 16) {
                    return msg('phone_invalid');
                }
                return '';
            }],
            [form.full_address, 'full-address-error', (value) => {
                if (!value) return msg('address_required');
                if (value.length > 255 || !addressPattern.test(value)) return msg('address_invalid');
                return '';
            }],
            [form.password, 'password-error', () => {
                if (!password) return msg('password_required');
                if (password.length < 8 || !/\p{L}/u.test(password) || !/\d/.test(password)) {
                    return msg('password_weak');
                }
                return '';
            }],
            [form.password_confirm, 'password-confirm-error', () => {
                if (!form.password_confirm.value) return msg('password_confirm_required');
                if (form.password_confirm.value !== password) return msg('password_mismatch');
                return '';
            }],
            [form.terms_accepted, 'terms-accepted-error', getTermsError],
        ];

        const invalid = checks
            .filter(([input, errorId, getError]) => !validateField(input, errorId, getError))
            .map(([input]) => input);

        if (invalid.length > 0) {
            invalid[0].focus();
            return;
        }

        const combinedPhone = form.phone_code
            ? resolveDialCode(form.phone_code.value) + form.phone.value.replace(/\D/g, '')
            : normalizePhone(form.phone.value);
        if (!form.phone_code) {
            form.phone.value = combinedPhone;
        }
        form.national_id.value = form.nationality.value === 'TR'
            ? form.national_id.value.replace(/\s/g, '')
            : form.national_id.value.trim();

        const result = await sendForm(form, {
            first_name: form.first_name.value.trim(),
            last_name: form.last_name.value.trim(),
            birth_date: form.birth_date.value,
            gender: form.gender.value,
            nationality: form.nationality.value,
            national_id: form.national_id.value,
            email: form.email.value.trim(),
            phone: combinedPhone,
            full_address: form.full_address.value.trim(),
            password: form.password.value,
            password_confirm: form.password_confirm.value,
            terms_accepted: form.terms_accepted.checked,
        });

        if (result.ok) {
            showAuthSuccess(form, 'register-success', 'register-footer', 'register-success-title');
            return;
        }

        if (result.error === 'EMAIL_EXISTS') {
            validateField(form.email, 'email-error', () => msg(result.error));
            showNotice(notice, 'danger', msg(result.error));
            form.email.focus();
            return;
        }

        if (result.error === 'NATIONAL_ID_EXISTS') {
            validateField(form.national_id, 'national-id-error', () => msg(result.error));
            showNotice(notice, 'danger', msg(result.error));
            form.national_id.focus();
            return;
        }

        if (result.error === 'INVALID_ADDRESS') {
            validateField(form.full_address, 'full-address-error', () => msg(result.error));
            form.full_address.focus();
            return;
        }

        if (result.error === 'TERMS_NOT_ACCEPTED') {
            validateField(form.terms_accepted, 'terms-accepted-error', () => msg(result.error));
            form.terms_accepted.focus();
            return;
        }

        showNotice(notice, 'danger', msg(knownCode(result.error, ['INVALID_INPUT', 'network_error'])));
    });
}

function initTermsDialog() {
    const link = document.getElementById('terms-link');
    const dialog = document.getElementById('terms-dialog');
    if (!link || !dialog || typeof dialog.showModal !== 'function') return;

    link.addEventListener('click', (event) => {
        event.preventDefault();
        dialog.showModal();
        const body = document.getElementById('terms-dialog-body');
        body.scrollTop = 0;
        body.focus();
    });
    document.getElementById('terms-dialog-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => link.focus());
}

function initForgotPasswordForm() {
    const form = document.getElementById('forgot-form');
    if (!form) return;

    const msg = getMessages(form);
    const notice = document.getElementById('forgot-notice');

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideNotice(notice);

        const emailOk = validateField(form.email, 'email-error', (value) => {
            if (!value) return msg('email_required');
            if (!form.email.validity.valid) return msg('email_invalid');
            return '';
        });

        if (!emailOk) {
            form.email.focus();
            return;
        }

        const result = await sendForm(form, {
            email: form.email.value.trim(),
        });

        if (result.ok) {
            showAuthSuccess(form, 'forgot-success', 'forgot-footer', 'forgot-success-title');
            return;
        }

        showNotice(notice, 'danger', msg(knownCode(result.error, ['INVALID_INPUT', 'network_error'])));
    });
}

function initResetPasswordForm() {
    const form = document.getElementById('reset-form');
    if (!form) return;

    const msg = getMessages(form);
    const notice = document.getElementById('reset-notice');

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        hideNotice(notice);
        const password = form.new_password.value;

        const checks = [
            [form.new_password, 'password-error', () => {
                if (!password) return msg('password_required');
                if (password.length < 8 || !/\p{L}/u.test(password) || !/\d/.test(password)) {
                    return msg('password_weak');
                }
                return '';
            }],
            [form.password_confirm, 'password-confirm-error', () => {
                if (!form.password_confirm.value) return msg('password_confirm_required');
                if (form.password_confirm.value !== password) return msg('password_mismatch');
                return '';
            }],
        ];

        const invalid = checks
            .filter(([input, errorId, getError]) => !validateField(input, errorId, getError))
            .map(([input]) => input);

        if (invalid.length > 0) {
            invalid[0].focus();
            return;
        }

        const result = await sendForm(form, {
            token: form.token.value,
            new_password: password,
            password_confirm: form.password_confirm.value,
        });

        if (result.ok) {
            showAuthSuccess(form, 'reset-success', 'reset-footer', 'reset-success-title');
            return;
        }

        showNotice(notice, 'danger', msg(knownCode(result.error, ['INVALID_TOKEN', 'INVALID_PASSWORD', 'PASSWORD_MISMATCH', 'network_error'])));
    });
}

function showAuthSuccess(form, successId, footerId, titleId) {
    const success = document.getElementById(successId);
    const footer = document.getElementById(footerId);

    form.reset();
    form.hidden = true;
    if (footer) footer.hidden = true;
    if (!success) return;

    success.hidden = false;
    document.getElementById(titleId)?.focus();
}

async function postJson(endpoint, payload) {
    try {
        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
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
            return { ok: false, error: 'server_error' };
        }
        if (body.ok === true && response.ok) {
            return { ok: true, data: body.data || {} };
        }
        return {
            ok: false,
            error: typeof body.error === 'string' ? body.error : 'server_error',
            data: body.data && typeof body.data === 'object' ? body.data : {},
        };
    } catch {
        return { ok: false, error: 'network_error' };
    }
}

async function sendForm(form, payload) {
    const button = form.querySelector('button[type="submit"]');
    const endpoint = form.dataset.endpoint || form.getAttribute('action');

    form.setAttribute('aria-busy', 'true');
    if (button) button.disabled = true;

    try {
        return await postJson(endpoint, payload);
    } finally {
        form.removeAttribute('aria-busy');
        if (button) button.disabled = false;
    }
}

function knownCode(code, allowed) {
    return allowed.includes(code) ? code : 'server_error';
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

function showNotice(notice, type, text) {
    if (!notice) return;
    notice.className = `auth-notice auth-notice--${type}`;
    notice.hidden = false;
    notice.textContent = text;
}

function hideNotice(notice) {
    if (!notice) return;
    notice.hidden = true;
    notice.textContent = '';
}

function getMessages(form) {
    let messages = {};
    try {
        messages = JSON.parse(form.dataset.messages || '{}');
    } catch {
        messages = {};
    }
    return (key) => messages[key] || key;
}

function formatMsg(template, params = {}) {
    return String(template || '').replace(/\{(\w+)\}/g, (match, key) => (
        Object.prototype.hasOwnProperty.call(params, key) ? String(params[key]) : match
    ));
}

function normalizePhone(value) {
    const trimmed = (value || '').trim();
    if (!trimmed) return '';
    const hasPlus = trimmed.startsWith('+');
    const digits = trimmed.replace(/\D/g, '');
    return (hasPlus ? '+' : '') + digits;
}

function isValidTcKimlikNo(value) {
    if (!/^[1-9][0-9]{10}$/.test(value)) return false;

    const d = Array.from(value, Number);
    const odd = d[0] + d[2] + d[4] + d[6] + d[8];
    const even = d[1] + d[3] + d[5] + d[7];
    const tenth = (((odd * 7 - even) % 10) + 10) % 10;
    const eleventh = d.slice(0, 10).reduce((sum, digit) => sum + digit, 0) % 10;

    return d[9] === tenth && d[10] === eleventh;
}

function validateField(input, errorId, getError) {
    const message = getError(input.value.trim());
    const error = document.getElementById(errorId);

    error.textContent = message;
    input.setAttribute('aria-invalid', message ? 'true' : 'false');
    if (!input.hasAttribute('aria-describedby')) {
        input.setAttribute('aria-describedby', errorId);
    }

    return message === '';
}
