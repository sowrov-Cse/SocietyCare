
const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

function showFormMessage(form, message, error = false) {
    const status = $('[data-form-message]', form);
    status.textContent = message;
    status.classList.toggle('error', error);
}

function showFieldError(field, message) {
    field.setCustomValidity(message);
    field.reportValidity();
}

// Safe event listener
function on(selector, event, callback) {
    const element = $(selector);

    if (element) {
        element.addEventListener(event, callback);
    }
}

// ==================================
// LOGIN / SIGNUP TAB SWITCHING
// ==================================

function showAuthTab(tab) {
    const login = tab === 'login';

    const loginPanel = $('#loginPanel');
    const signupPanel = $('#signupPanel');
    const loginTab = $('#loginTab');
    const signupTab = $('#signupTab');

    if (loginPanel) loginPanel.hidden = !login;
    if (signupPanel) signupPanel.hidden = login;

    if (loginTab) loginTab.classList.toggle('active', login);
    if (signupTab) signupTab.classList.toggle('active', !login);
    loginTab.setAttribute('aria-pressed', String(login));
    signupTab.setAttribute('aria-pressed', String(!login));
}

on('#loginTab', 'click', () => showAuthTab('login'));
on('#signupTab', 'click', () => showAuthTab('signup'));
on('#goSignup', 'click', () => {
    showAuthTab('signup');
    $('#signupForm [name="name"]').focus();
});
on('#goLogin', 'click', () => {
    showAuthTab('login');
    $('#loginForm [name="identity"]').focus();
});

// ==================================
// PASSWORD VISIBILITY
// ==================================

$$('.show-password').forEach(button => {

    button.addEventListener('click', () => {

        const input = $('#' + button.dataset.target);

        if (!input) return;

        input.type =
            input.type === 'password' ? 'text' : 'password';

        button.textContent =
            input.type === 'password' ? 'Show' : 'Hide';

    });

});

// ==================================
// COMMON API REQUEST
// ==================================

async function apiRequest(endpoint, payload) {

    const response = await fetch(endpoint, {

        method: 'POST',

        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },

        credentials: 'same-origin',

        body: JSON.stringify(payload)

    });

    const raw = await response.text();

    let result;

    try {

        result = JSON.parse(raw);

    } catch (error) {

        console.error('Server response:', raw);

        throw new Error(
            `Invalid server response (HTTP ${response.status}). Check PHP configuration.`
        );

    }

    if (!response.ok || !result.success) {

        throw new Error(
            result.message || `Request failed (${response.status}).`
        );

    }

    return result;
}

// ==================================
// LOGIN SYSTEM
// ==================================

on('#loginForm', 'submit', async function(event) {

    event.preventDefault();

    const loginForm = event.currentTarget;
    const form = new FormData(loginForm);
    showFormMessage(loginForm, '');

    const payload = {

        phone: String(form.get('identity') || '').trim(),

        password: String(form.get('password') || '')

    };

    if (!payload.phone || !payload.password) {

        showFieldError(loginForm.elements[payload.phone ? 'password' : 'identity'], 'Enter your phone number and password.');

        return;
    }

    const button = loginForm.querySelector(
        'button[type="submit"]'
    );

    if (!button) return;

    const originalText = button.innerHTML;

    button.disabled = true;
    button.textContent = 'Signing in...';

    try {

        const result = await apiRequest(
            'login.php',
            payload
        );

        if (!result.user || !result.user.role) {

            throw new Error(
                'Unable to identify your account role.'
            );

        }

        const role = String(
            result.user.role
        ).toUpperCase();

        // Redirect according to database role

        const dashboards = {

            RESIDENT: 'resident_dashboard.php',

            COMMITTEE: 'dashboard.php',

            WORKER: 'worker.php'

        };

        const destination = dashboards[role];

        if (!destination) {

            throw new Error(
                'Your account has an unrecognized role.'
            );

        }

        showFormMessage(loginForm, 'Signed in. Opening your dashboard.');

        window.location.replace(destination);

    } catch (error) {

        console.error('Login error:', error);

        showFormMessage(loginForm, error.message, true);

    } finally {

        button.disabled = false;

        button.innerHTML = originalText;

    }

});

// ==================================
// RESIDENT REGISTRATION
// ==================================

on('#signupForm', 'submit', async function(event) {

    event.preventDefault();

    const signupForm = event.currentTarget;
    const form = new FormData(signupForm);
    showFormMessage(signupForm, '');

    const payload = {

        name: String(form.get('name') || '').trim(),

        phone: String(form.get('phone') || '').trim(),

        flat: String(form.get('flat') || '').trim(),

        password: String(form.get('password') || '')

    };

    if (
        !payload.name ||
        !payload.phone ||
        !payload.flat ||
        payload.password.length < 6
    ) {

        const field = ['name', 'phone', 'flat'].find(key => !payload[key]) || 'password';
        showFieldError(signupForm.elements[field], field === 'password' ? 'Use at least 6 characters.' : 'Complete this field.');

        return;
    }

    const button = signupForm.querySelector(
        'button[type="submit"]'
    );

    if (!button) return;

    const originalText = button.innerHTML;

    button.disabled = true;
    button.textContent = 'Creating account...';

    try {

        const result = await apiRequest(
            'register.php',
            payload
        );

        // Reset registration form
        signupForm.reset();

        // Switch to login
        showAuthTab('login');

        // Fill registered phone number
        const identityInput = $(
            '#loginForm [name="identity"]'
        );

        if (identityInput) {
            identityInput.value = payload.phone;
        }

        $('#loginPassword').focus();
        showFormMessage($('#loginForm'), 'Account created (ID ' + result.user_id + '). Sign in to continue.');

    } catch (error) {

        console.error('Registration error:', error);

        showFormMessage(signupForm, error.message, true);

    } finally {

        button.disabled = false;

        button.innerHTML = originalText;

    }

});

// ==================================
// FORGOT PASSWORD
// ==================================

on('#forgotPassword', 'click', () => {

    showFormMessage($('#loginForm'), 'Password recovery is not configured yet.', true);

});

// ==================================
// DEMO LOGIN
// ==================================

$$('[data-demo-phone]').forEach(button => {
    button.addEventListener('click', () => {
        const loginForm = $('#loginForm');
        if (!loginForm) return;

        loginForm.elements.identity.setCustomValidity('');
        loginForm.elements.password.setCustomValidity('');
        loginForm.elements.identity.value = button.dataset.demoPhone;
        loginForm.elements.password.value = 'Demo@12345';
        loginForm.requestSubmit();
    });
});

$$('.auth-form input').forEach(input => {
    input.addEventListener('input', () => input.setCustomValidity(''));
});
