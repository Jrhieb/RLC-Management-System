function initializeEmailCode(form, view) {
    const input = form.elements.code;
    const slots = form.querySelector('.staff-code-slots');
    const button = form.querySelector('button[type="submit"]');
    const idle = button.querySelector('[data-code-idle]');
    const loading = button.querySelector('[data-login-submit-pending]');
    const error = form.querySelector('#staff-email-code-error');
    const resend = form.parentElement.querySelector('[data-code-resend]');
    const resendAt = view.performance.now() + Number(resend.dataset.codeResend) * 1000;
    const length = input.maxLength;
    let pending = false;

    function renderResend() {
        const remaining = Math.max(0, Math.ceil((resendAt - view.performance.now()) / 1000));
        resend.disabled = pending || remaining > 0;
        resend.textContent = remaining ? `Resend in 0:${String(remaining).padStart(2, '0')}` : 'Resend code';
        return remaining;
    }

    function render() {
        Array.from(slots.children).forEach((slot, index) => { slot.textContent = input.value[index] || ''; });
        form.setAttribute('aria-busy', String(pending));
        input.readOnly = pending;
        button.disabled = pending || input.value.length !== length;
        idle.hidden = pending;
        loading.hidden = !pending;
        renderResend();
    }

    function update() {
        const digits = input.value.replace(/[^0-9]/g, '');
        if (digits !== input.value) input.value = digits;
        input.removeAttribute('aria-invalid');
        if (error) {
            error.hidden = true;
            input.setAttribute('aria-describedby', 'staff-email-code-help');
        }
        render();
        if (!pending && input.value.length === length) form.requestSubmit();
    }

    input.addEventListener('input', update);
    input.addEventListener('paste', (event) => {
        const digits = event.clipboardData?.getData('text').replace(/[^0-9]/g, '') || '';
        if (digits.length < length) return;
        event.preventDefault();
        if (digits.length !== length || pending) return;
        input.value = digits;
        update();
    });
    form.addEventListener('submit', (event) => {
        if (pending) {
            event.preventDefault();
            return;
        }
        pending = true;
        render();
    });

    slots.hidden = false;
    form.dataset.codeEnhanced = '';
    render();
    if (renderResend()) {
        const timer = view.setInterval(() => {
            if (!renderResend()) view.clearInterval(timer);
        }, 1000);
    }

    function reset() {
        pending = false;
        input.value = '';
        render();
    }

    view.addEventListener('pageshow', (event) => { if (event.persisted) reset(); });
    return reset;
}

// Pinamamahalaan ang pagbukas at pagsara ng staff login at ang focus pagkatapos gamitin ang dialog.
export function initializeStaffLogin(doc = document) {
    const dialog = doc.querySelector('#staff-login-dialog');
    if (!dialog || typeof dialog.showModal !== 'function' || dialog.dataset.initialized) return;
    dialog.dataset.initialized = 'true';
    const panels = new Map([...dialog.querySelectorAll('[data-auth-panel]')]
        .map((panel) => [panel.dataset.authPanel, panel]));
    const loginEmail = dialog.querySelector('#staff-login-email');
    const loginPassword = dialog.querySelector('#staff-login-password');
    const rejectedPassword = dialog.querySelector('[data-login-rejected]');
    const recoveryForm = dialog.querySelector('[data-recovery-form]');
    const emailCodeForm = dialog.querySelector('[data-staff-code-form]');
    const resetEmailCode = emailCodeForm && initializeEmailCode(emailCodeForm, doc.defaultView);
    let panelAnimation;
    let recoveryRequest;
    let activePanel;

    function showPanel(name, { animate = true, focus = true } = {}) {
        const next = panels.get(name);
        if (!next) return;
        const previous = activePanel;
        activePanel = name;
        panelAnimation?.cancel();
        for (const panel of panels.values()) panel.hidden = panel !== next;
        const heading = next.querySelector('[data-auth-heading]');
        dialog.setAttribute('aria-labelledby', heading.id);
        if (focus) {
            const target = name === 'login'
                ? (next.querySelector('[aria-invalid="true"]') || loginEmail)
                : (next.querySelector('#staff-email-verify-code') || heading);
            target.focus();
        }
        if (animate && previous !== name && next.animate && !doc.defaultView.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            panelAnimation = next.animate(
                [{ opacity: .5, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }],
                { duration: 180, easing: 'ease-out' },
            );
        }
    }

    dialog.querySelectorAll('[data-auth-switch]').forEach((link) => {
        link.addEventListener('click', (event) => {
            const panel = link.dataset.authSwitch;
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || !panels.has(panel)) return;
            event.preventDefault();
            const previousEmail = panels.get(activePanel)?.querySelector('[name=email]');
            if (panel === 'forgot') recoveryForm.elements.email.value ||= previousEmail?.value || '';
            if (panel === 'login') loginEmail.value ||= previousEmail?.value || '';
            showPanel(panel);
        });
    });

    recoveryForm?.addEventListener('submit', async (event) => {
        if (typeof doc.defaultView.fetch !== 'function') return;
        event.preventDefault();
        if (recoveryRequest) return;
        const request = new AbortController();
        recoveryRequest = request;
        const submit = recoveryForm.querySelector('button[type=submit]');
        const status = dialog.querySelector('[data-recovery-status]');
        const error = dialog.querySelector('[data-recovery-error]');
        const email = recoveryForm.elements.email;
        const label = submit.textContent;
        submit.disabled = true;
        submit.textContent = 'Sending\u2026';
        status.hidden = error.hidden = true;
        email.removeAttribute('aria-invalid');
        try {
            const result = await doc.defaultView.fetch(recoveryForm.action, {
                method: 'POST', body: new FormData(recoveryForm), signal: request.signal,
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
            });
            if (result.status === 422) {
                const body = await result.json();
                email.setAttribute('aria-invalid', 'true');
                email.focus();
                throw new Error(body.errors?.email?.[0] || 'Enter a valid email address.');
            }
            if (!result.ok || result.redirected) throw new Error('Unable to send the reset link. Please try again.');
            const body = await result.json();
            status.textContent = body.message;
            status.hidden = false;
        } catch (failure) {
            if (request.signal.aborted) return;
            error.textContent = email.getAttribute('aria-invalid') === 'true'
                ? failure.message : 'Unable to send the reset link. Please try again.';
            error.hidden = false;
        } finally {
            recoveryRequest = undefined;
            submit.disabled = false;
            submit.textContent = label;
        }
    });

    const loginSubmit = dialog.querySelector('[data-login-submit]');
    const loginForm = loginSubmit.form;
    const loginReturn = dialog.querySelector('[name="login_return_to"]');
    const submitIdle = loginSubmit.querySelector('[data-login-submit-idle]');
    const submitPending = loginSubmit.querySelector('[data-login-submit-pending]');
    const setLoginPending = (pending) => {
        loginSubmit.disabled = pending;
        loginForm.setAttribute('aria-busy', String(pending));
        submitIdle.hidden = pending;
        submitPending.hidden = !pending;
    };

    const feedback = loginForm.querySelector('[data-login-feedback]');

    loginForm.addEventListener('submit', async (event) => {
        if (loginSubmit.disabled) {
            event.preventDefault();
        } else if (!event.defaultPrevented) {
            if (loginReturn) {
                const { pathname, search, hash } = doc.defaultView.location;
                loginReturn.value = pathname + search + hash;
            }
            setLoginPending(true);
            if (!feedback || typeof doc.defaultView.fetch !== 'function') return;
            event.preventDefault();
            feedback.hidden = true;

            try {
                const result = await doc.defaultView.fetch(loginForm.action, {
                    method: 'POST',
                    body: new FormData(loginForm),
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Staff-Login-Modal': '1' },
                });
                const body = await result.json();
                if (result.ok) {
                    const destination = body.redirect || (body.two_factor && feedback.dataset.twoFactorUrl);
                    if (!destination) throw new Error('Missing login destination');
                    doc.defaultView.location.assign(destination);
                    return;
                }

                const emailError = body.errors?.email?.[0];
                const invalidCredentials = emailError === feedback.dataset.invalidMessage;
                const field = emailError && !invalidCredentials ? loginEmail : loginPassword;
                feedback.textContent = invalidCredentials
                    ? feedback.dataset.credentialsMessage
                    : (emailError || body.errors?.password?.[0] || (result.status === 429
                        ? 'Too many login attempts. Please try again later.'
                        : 'Unable to log in. Refresh the page and try again.'));
                feedback.hidden = false;
                loginPassword.value = '';
                if (dialog.open && activePanel === 'login') field.focus();
            } catch {
                feedback.textContent = 'Unable to log in. Refresh the page and try again.';
                feedback.hidden = false;
            } finally {
                setLoginPending(false);
            }
        }
    });
    doc.defaultView.addEventListener('pageshow', () => setLoginPending(false));

    if (rejectedPassword) {
        const clearCredentialsError = () => {
            rejectedPassword.removeAttribute('data-login-rejected');
            loginPassword.removeAttribute('aria-invalid');
            loginPassword.removeAttribute('aria-describedby');
            dialog.querySelector('#staff-login-password-error').hidden = true;
            loginEmail.removeEventListener('input', clearCredentialsError);
            loginPassword.removeEventListener('input', clearCredentialsError);
        };
        loginEmail.addEventListener('input', clearCredentialsError);
        loginPassword.addEventListener('input', clearCredentialsError);
    }

    let opener;
    doc.querySelectorAll('[data-staff-login-open]').forEach((link) => {
        link.setAttribute('aria-haspopup', 'dialog');
        link.setAttribute('aria-controls', dialog.id);
        link.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            const registration = link.closest('[data-registration-dialog]');
            opener = registration ? doc.querySelector('.public-nav-login') : link;
            const open = () => {
                if (!dialog.open) dialog.showModal();
                showPanel('login', { animate: false });
            };
            if (registration?.open) {
                registration.addEventListener('close', open, { once: true });
                registration.querySelector('[data-registration-close]').click();
            } else {
                open();
            }
        });
    });
    dialog.querySelector('.staff-login-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        recoveryRequest?.abort();
        resetEmailCode?.();
        for (const field of dialog.querySelectorAll('[autocomplete=new-password], [autocomplete=one-time-code]')) field.value = '';
        const password = dialog.querySelector('#staff-login-password');
        password.value = '';
        password.type = 'password';
        toggle.setAttribute('aria-label', 'Show password');
        toggle.setAttribute('aria-pressed', 'false');
        if (!doc.querySelector('dialog[open]')) {
            const target = opener?.getClientRects().length ? opener : doc.querySelector('[data-menu-toggle]');
            target?.focus();
        }
    });
    const toggle = dialog.querySelector('[data-login-password-toggle]');
    toggle.addEventListener('click', () => {
        const password = dialog.querySelector('[name=password]');
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        toggle.setAttribute('aria-pressed', String(show));
    });
    if (dialog.dataset.openOnLoad !== undefined || doc.defaultView.location.hash === '#staff-login') {
        opener = doc.querySelector('.public-nav-login');
        if (dialog.open && !dialog.matches(':modal')) dialog.removeAttribute('open');
        if (!dialog.open) dialog.showModal();
        showPanel(dialog.dataset.authInitial || 'login', { animate: false });
    }
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => initializeStaffLogin());
    else initializeStaffLogin();
}
