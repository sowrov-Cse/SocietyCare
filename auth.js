
const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

const toast = $('#toast');

// ==================================
// TOAST NOTIFICATION
// ==================================

function showToast(message) {
    if (!toast) {
        alert(message);
        return;
    }

    toast.textContent = message;
    toast.classList.add('show');

    setTimeout(() => {
        toast.classList.remove('show');
    }, 3500);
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
}

on('#loginTab', 'click', () => showAuthTab('login'));
on('#signupTab', 'click', () => showAuthTab('signup'));
on('#goSignup', 'click', () => showAuthTab('signup'));
on('#goLogin', 'click', () => showAuthTab('login'));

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

    const payload = {

        phone: String(form.get('identity') || '').trim(),

        password: String(form.get('password') || '')

    };

    if (!payload.phone || !payload.password) {

        showToast('Enter your phone number and password.');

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

        showToast('Login successful! Opening your dashboard...');

        window.location.replace(destination);

    } catch (error) {

        console.error('Login error:', error);

        showToast(error.message);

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

        showToast(
            'Complete all fields. Password must contain at least 6 characters.'
        );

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

        showToast(
            `Registration successful! User ID: ${result.user_id}. Please log in.`
        );

    } catch (error) {

        console.error('Registration error:', error);

        showToast(error.message);

    } finally {

        button.disabled = false;

        button.innerHTML = originalText;

    }

});

// ==================================
// FORGOT PASSWORD
// ==================================

on('#forgotPassword', 'click', () => {

    showToast(
        'Password recovery is not configured yet.'
    );

});

// ==================================
// DEMO LOGIN
// ==================================

$$('[data-demo-phone]').forEach(button => {
    button.addEventListener('click', () => {
        const loginForm = $('#loginForm');
        if (!loginForm) return;

        loginForm.elements.identity.value = button.dataset.demoPhone;
        loginForm.elements.password.value = 'Demo@12345';
        loginForm.requestSubmit();
    });
});
