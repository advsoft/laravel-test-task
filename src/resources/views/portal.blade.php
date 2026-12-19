<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Trade Ledger positions</title>
    <style>
        body { font-family: sans-serif; margin: 1.5rem; color: #1b1b18; background: #fff; }
        form { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end; margin-bottom: 1.25rem; }
        label { display: flex; flex-direction: column; gap: 0.25rem; font-size: 0.9rem; }
        input, button { font: inherit; padding: 0.4rem 0.55rem; }
        .note { color: #555; max-width: 40rem; }
        .error { color: #9b1c1c; }
    </style>
</head>
<body>
    <h1>Open positions</h1>
    <p class="note">
        Local demo host for <code>&lt;positions-table&gt;</code>.
        <code>{account}</code> is <code>trading_accounts.id</code>, not the MT5 login.
        On a fresh database, account <code>1</code> is login <code>5012345</code> for
        <code>demo1@example.com</code>.
        After login, publish a trade from the console:
        <code>docker compose exec app php artisan trades:open --account=1</code>
        then
        <code>docker compose exec app php artisan trades:close --account=1</code>.
    </p>

    <form id="login-form">
        <label>
            Email
            <input id="email" name="email" type="email" value="demo1@example.com" autocomplete="username" required>
        </label>
        <label>
            Password
            <input id="password" name="password" type="password" value="password" autocomplete="current-password" required>
        </label>
        <label>
            Account id
            <input id="account-id" name="account-id" type="number" min="1" value="1" required>
        </label>
        <button type="submit">Log in and load</button>
    </form>
    <p id="login-error" class="error" hidden></p>

    <positions-table
        id="positions"
        api-base="/api"
        per-page="{{ $widgetPerPage }}"
        poll-interval-ms="{{ $pollIntervalMs }}"
        reverb-key="{{ $reverbKey }}"
        reverb-host="{{ $reverbHost }}"
        reverb-port="{{ $reverbPort }}"
        reverb-scheme="{{ $reverbScheme }}"
    ></positions-table>

    <script type="module" src="/js/positions-table.js"></script>
    <script type="module">
        const LOGIN_PATH = '/api/login';
        const form = document.getElementById('login-form');
        const errorBox = document.getElementById('login-error');
        const table = document.getElementById('positions');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            errorBox.hidden = true;
            errorBox.textContent = '';

            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            const accountId = document.getElementById('account-id').value;

            try {
                const response = await fetch(LOGIN_PATH, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ email, password }),
                });
                const payload = await response.json();

                if (!response.ok || typeof payload.token !== 'string' || payload.token === '') {
                    throw new Error('Login failed.');
                }

                table.token = payload.token;
                table.setAttribute('account-id', accountId);
            } catch (error) {
                errorBox.hidden = false;
                errorBox.textContent = error instanceof Error ? error.message : 'Login failed.';
            }
        });
    </script>
</body>
</html>
