<x-guest-layout>
<script>
    (() => {
        try {
            const preference = localStorage.getItem('theme') || 'auto';
            const effective = preference === 'auto'
                ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : preference;
            document.documentElement.setAttribute('data-bs-theme', effective);
            document.documentElement.classList.toggle('dark', effective === 'dark');
        } catch (error) {
            document.documentElement.setAttribute('data-bs-theme', 'light');
        }
    })();
</script>
<style>
    html { font-size: 16px !important; min-height: 100%; }
    body.xlink-login-page {
        margin: 0 !important;
        min-height: 100vh;
        min-height: 100dvh;
        overflow: hidden;
        background: #f4f4f4 !important;
        color: #172b3d;
        font-family: Arial, Helvetica, sans-serif !important;
        line-height: 1.45;
    }
    body.xlink-login-page > div:first-child {
        width: 100%;
        min-height: 100vh;
        min-height: 100dvh;
    }
    body.xlink-login-page > section { display: none !important; }
    .xlink-login-screen {
        min-height: 100vh;
        min-height: 100dvh;
        width: 100%;
        display: grid;
        grid-template-columns: 33.1% 66.9%;
        background: #f4f4f4;
    }
    .xlink-login-brand {
        position: relative;
        display: flex;
        justify-content: center;
        align-items: center;
        min-width: 0;
        padding: 30px 20px 58px;
        background: #21415b;
        color: #fff;
    }
    .xlink-login-brand-inner {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 16px;
        width: 100%;
        margin-top: -2px;
        text-align: center;
    }
    .xlink-login-logo-circle {
        width: 205px;
        height: 205px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        border-radius: 50%;
        background: #f6f6f6;
    }
    .xlink-login-logo-frame {
        width: 90px;
        height: 90px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        background: #fff;
    }
    .xlink-login-logo-frame img {
        display: block;
        max-width: 100%;
        max-height: 100%;
        width: 100%;
        height: 100%;
        padding: 12px;
        object-fit: contain;
    }
    .xlink-login-company {
        margin: 0;
        color: #fff;
        font-size: 31px;
        line-height: 1.2;
        font-weight: 750;
        letter-spacing: .1px;
    }
    .xlink-login-version {
        position: absolute;
        left: 16px;
        bottom: 15px;
        color: #fff;
        font-size: 14px;
        font-weight: 700;
        line-height: 1;
    }
    .xlink-login-main {
        position: relative;
        display: flex;
        align-items: center;
        min-width: 0;
        background: #f4f4f4;
        padding: 60px 28px 30px clamp(36px, 5.2vw, 95px);
    }
    .xlink-client-registration {
        position: absolute;
        top: 20px;
        right: 35px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 36px;
        padding: 7px 14px;
        border: 1px solid #24435d;
        border-radius: 4px;
        background: transparent;
        color: #24435d;
        font-size: 14px;
        line-height: 20px;
        text-decoration: none;
        white-space: nowrap;
    }
    .xlink-client-registration:hover,
    .xlink-client-registration:focus {
        background: #21415b;
        color: #fff;
        text-decoration: none;
    }
    .xlink-login-content {
        width: 100%;
        max-width: 380px;
        margin-top: -3px;
    }
    .xlink-login-title {
        margin: 0 0 25px;
        color: #111f2d;
        font-size: 28px;
        line-height: 1.25;
        font-weight: 700;
        letter-spacing: 0;
    }
    .xlink-login-field {
        display: grid;
        grid-template-columns: 36px minmax(0, 1fr);
        width: 100%;
        min-height: 37px;
        margin: 0 0 14px;
        overflow: hidden;
        border: 1px solid #cbd3dc;
        border-radius: 4px;
        background: #fff;
        box-sizing: border-box;
    }
    .xlink-login-field:focus-within {
        border-color: #7891a7;
        box-shadow: 0 0 0 2px rgba(33, 65, 91, .08);
    }
    .xlink-login-field-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 36px;
        background: #21415b;
        color: #fff;
    }
    .xlink-login-field-icon svg { width: 16px; height: 16px; display: block; }
    .xlink-login-field input {
        display: block;
        width: 100%;
        min-width: 0;
        height: 35px;
        padding: 7px 12px;
        border: 0 !important;
        outline: 0 !important;
        border-radius: 0;
        box-shadow: none !important;
        background: #fff !important;
        color: #26384a !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 14px;
        line-height: 20px;
        box-sizing: border-box;
    }
    .xlink-login-field input::placeholder { color: #66788a; opacity: 1; }
    .xlink-login-options {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        column-gap: 16px;
        row-gap: 8px;
        margin: 16px 0 15px;
        color: #28445e;
        font-size: 14px;
    }
    .xlink-login-remember {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 0;
        cursor: pointer;
        white-space: nowrap;
        font-weight: 400;
    }
    .xlink-login-remember input {
        width: 19px;
        height: 19px;
        margin: 0;
        accent-color: #21415b;
    }
    .xlink-login-forgot {
        color: #0878ef;
        font-size: 14px;
        text-decoration: none;
        white-space: nowrap;
    }
    .xlink-login-forgot:hover { color: #0759b0; text-decoration: underline; }
    .xlink-login-submit {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 62px;
        min-height: 36px;
        padding: 7px 13px;
        border: 1px solid #21415b;
        border-radius: 4px;
        background: #21415b;
        color: #fff;
        font-size: 14px;
        line-height: 20px;
        font-weight: 400;
        cursor: pointer;
    }
    .xlink-login-submit:hover,
    .xlink-login-submit:focus { background: #17334a; border-color: #17334a; color: #fff; }
    .xlink-login-errors,
    .xlink-login-status {
        margin: 0 0 14px;
        padding: 10px 12px;
        border: 1px solid #f1b7b7;
        border-radius: 4px;
        background: #fff1f1;
        color: #912525;
        font-size: 13px;
    }
    .xlink-login-status { border-color: #b7e3cb; background: #effbf4; color: #17663a; }
    .xlink-login-errors ul { margin: 0; padding-left: 18px; }
    @media (max-width: 900px) {
        .xlink-login-screen { grid-template-columns: 32% 68%; }
        .xlink-login-logo-circle { width: 155px; height: 155px; }
        .xlink-login-logo-frame { width: 76px; height: 76px; }
        .xlink-login-company { font-size: 25px; }
        .xlink-login-main { padding-left: 34px; padding-right: 24px; }
        .xlink-client-registration { right: 20px; }
    }
    @media (max-width: 640px) {
        body.xlink-login-page { overflow-y: auto; }
        .xlink-login-screen {
            min-height: 100vh;
            min-height: 100dvh;
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: 190px minmax(420px, 1fr);
        }
        .xlink-login-brand { padding: 18px 16px 28px; }
        .xlink-login-brand-inner { flex-direction: row; gap: 14px; margin-top: 0; }
        .xlink-login-logo-circle { width: 104px; height: 104px; }
        .xlink-login-logo-frame { width: 65px; height: 65px; }
        .xlink-login-company { font-size: 22px; text-align: left; }
        .xlink-login-version { left: 12px; bottom: 8px; font-size: 11px; }
        .xlink-login-main { align-items: flex-start; padding: 68px 22px 32px; }
        .xlink-client-registration { top: 13px; right: 16px; min-height: 32px; padding: 5px 10px; font-size: 12px; }
        .xlink-login-content { max-width: 420px; margin: 20px auto 0; }
        .xlink-login-title { font-size: 25px; margin-bottom: 22px; }
    }
    @media (max-width: 360px) {
        .xlink-login-screen { grid-template-rows: 165px minmax(400px, 1fr); }
        .xlink-login-logo-circle { width: 86px; height: 86px; }
        .xlink-login-logo-frame { width: 56px; height: 56px; }
        .xlink-login-company { font-size: 19px; }
        .xlink-login-main { padding-right: 16px; padding-left: 16px; }
    }

    html[data-bs-theme="light"] body.xlink-login-page {
        --xlink-login-canvas: #F8F7FA;
        --xlink-login-surface: #FFFFFF;
        --xlink-login-raised: #F5F5F9;
        --xlink-login-border: #DBDADE;
        --xlink-login-text: #444050;
        --xlink-login-muted: #6F6B7D;
        --xlink-login-primary: #7367F0;
        --xlink-login-primary-hover: #6559E8;
        --xlink-login-brand: #0B1522;
    }
    html[data-bs-theme="dark"] body.xlink-login-page {
        --xlink-login-canvas: #000000;
        --xlink-login-surface: #16181C;
        --xlink-login-raised: #202327;
        --xlink-login-border: #2F3336;
        --xlink-login-text: #E7E9EA;
        --xlink-login-muted: #A8B0B8;
        --xlink-login-primary: #7367F0;
        --xlink-login-primary-hover: #6559E8;
        --xlink-login-brand: #16181C;
    }
    body.xlink-login-page {
        background: var(--xlink-login-canvas, #F8F7FA) !important;
        color: var(--xlink-login-text, #444050);
    }
    body.xlink-login-page .xlink-login-screen {
        background: var(--xlink-login-canvas, #F8F7FA);
    }
    body.xlink-login-page .xlink-login-brand {
        background: var(--xlink-login-brand, #0B1522);
        color: #E7E9EA;
    }
    body.xlink-login-page .xlink-login-logo-circle {
        background: var(--xlink-login-raised, #F5F5F9);
    }
    body.xlink-login-page .xlink-login-logo-frame {
        background: var(--xlink-login-surface, #FFFFFF);
    }
    body.xlink-login-page .xlink-login-company,
    body.xlink-login-page .xlink-login-version {
        color: #E7E9EA;
    }
    body.xlink-login-page .xlink-login-main {
        background: var(--xlink-login-canvas, #F8F7FA);
    }
    body.xlink-login-page .xlink-login-toolbar {
        position: absolute;
        top: 20px;
        right: 35px;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 10px;
    }
    body.xlink-login-page .xlink-login-toolbar .xlink-client-registration {
        position: static;
        min-height: 36px;
        border-color: var(--xlink-login-border);
        color: var(--xlink-login-text);
    }
    body.xlink-login-page .xlink-login-toolbar .xlink-client-registration:hover,
    body.xlink-login-page .xlink-login-toolbar .xlink-client-registration:focus {
        border-color: var(--xlink-login-primary);
        background: var(--xlink-login-primary);
        color: #FFFFFF;
    }
    body.xlink-login-page .xlink-login-theme-switch {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 3px;
        border: 1px solid var(--xlink-login-border);
        border-radius: 8px;
        background: var(--xlink-login-surface);
    }
    body.xlink-login-page .xlink-login-theme-switch button {
        min-height: 28px;
        padding: 4px 9px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: var(--xlink-login-muted);
        font: 600 12px/18px Arial, Helvetica, sans-serif;
        cursor: pointer;
    }
    body.xlink-login-page .xlink-login-theme-switch button:hover,
    body.xlink-login-page .xlink-login-theme-switch button:focus-visible {
        outline: 2px solid rgba(115, 103, 240, .24);
        outline-offset: 1px;
        color: var(--xlink-login-text);
    }
    body.xlink-login-page .xlink-login-theme-switch button[aria-pressed="true"] {
        background: var(--xlink-login-primary);
        color: #FFFFFF;
    }
    body.xlink-login-page .xlink-login-title {
        color: var(--xlink-login-text);
    }
    body.xlink-login-page .xlink-login-field {
        border-color: var(--xlink-login-border);
        background: var(--xlink-login-surface);
    }
    body.xlink-login-page .xlink-login-field:focus-within {
        border-color: var(--xlink-login-primary);
        box-shadow: 0 0 0 3px rgba(115, 103, 240, .16);
    }
    body.xlink-login-page .xlink-login-field-icon {
        background: var(--xlink-login-primary);
        color: #FFFFFF;
    }
    body.xlink-login-page .xlink-login-field input {
        background: var(--xlink-login-surface) !important;
        color: var(--xlink-login-text) !important;
        caret-color: var(--xlink-login-primary);
    }
    body.xlink-login-page .xlink-login-field input::placeholder {
        color: var(--xlink-login-muted);
    }
    body.xlink-login-page .xlink-login-options {
        color: var(--xlink-login-muted);
    }
    body.xlink-login-page .xlink-login-remember input {
        accent-color: var(--xlink-login-primary);
    }
    body.xlink-login-page .xlink-login-forgot {
        color: var(--xlink-login-primary);
    }
    body.xlink-login-page .xlink-login-forgot:hover {
        color: var(--xlink-login-primary-hover);
    }
    body.xlink-login-page .xlink-login-submit {
        border-color: var(--xlink-login-primary);
        background: var(--xlink-login-primary);
        color: #FFFFFF;
    }
    body.xlink-login-page .xlink-login-submit:hover,
    body.xlink-login-page .xlink-login-submit:focus {
        border-color: var(--xlink-login-primary-hover);
        background: var(--xlink-login-primary-hover);
        color: #FFFFFF;
    }
    body.xlink-login-page .xlink-login-errors {
        border-color: #F1B7B7;
        background: #FFF1F1;
        color: #912525;
    }
    body.xlink-login-page .xlink-login-status {
        border-color: #A7DCC0;
        background: #EAF8F0;
        color: #17663A;
    }
    @media (max-width: 640px) {
        body.xlink-login-page .xlink-login-toolbar {
            top: 13px;
            right: 16px;
            gap: 6px;
        }
        body.xlink-login-page .xlink-login-toolbar .xlink-client-registration {
            min-height: 32px;
            padding: 5px 9px;
            font-size: 12px;
        }
        body.xlink-login-page .xlink-login-theme-switch button {
            min-height: 26px;
            padding: 4px 7px;
            font-size: 11px;
        }
    }
    @media (max-width: 360px) {
        body.xlink-login-page .xlink-login-toolbar {
            right: 10px;
            gap: 4px;
        }
        body.xlink-login-page .xlink-login-toolbar .xlink-client-registration {
            padding-right: 7px;
            padding-left: 7px;
            font-size: 11px;
        }
        body.xlink-login-page .xlink-login-theme-switch button {
            padding-right: 5px;
            padding-left: 5px;
            font-size: 10px;
        }
    }
    @media (prefers-reduced-motion: reduce) {
        body.xlink-login-page .xlink-login-theme-switch button {
            transition: none !important;
        }
    }
</style>
<script>
    document.body.classList.add('xlink-login-page');
</script>
<main class="xlink-login-screen">
    <section class="xlink-login-brand" aria-label="X-Link Limited">
        <div class="xlink-login-brand-inner">
            <div class="xlink-login-logo-circle">
                <div class="xlink-login-logo-frame">
                    @if(siteUrlSettings('site_logo'))
                        <img src="{{ site_image(siteUrlSettings('site_logo')) }}" alt="{{ siteUrlSettings('site_name') ?? 'X-Link Limited' }}">
                    @elseif(siteUrlSettings('site_icon'))
                        <img src="{{ site_image(siteUrlSettings('site_icon')) }}" alt="{{ siteUrlSettings('site_name') ?? 'X-Link Limited' }}">
                    @else
                        <img src="{{ asset('images/logo.png') }}" alt="X-Link Limited">
                    @endif
                </div>
            </div>
            <h1 class="xlink-login-company">{{ siteUrlSettings('site_name') ?? 'X-Link Limited' }}</h1>
        </div>
        <div class="xlink-login-version">v8.2.4</div>
    </section>

    <section class="xlink-login-main" aria-label="Sign in">
        <div class="xlink-login-toolbar">
            @if(Route::has('register'))
                <a class="xlink-client-registration" href="{{ route('register') }}">Client Registration</a>
            @endif
            <div class="xlink-login-theme-switch" role="group" aria-label="Color theme">
                <button type="button" data-xlink-theme="light" aria-pressed="false">Light</button>
                <button type="button" data-xlink-theme="dark" aria-pressed="false">Dark</button>
                <button type="button" data-xlink-theme="auto" aria-pressed="false">System</button>
            </div>
        </div>

        <div class="xlink-login-content">
            <h2 class="xlink-login-title">Login To Your Account</h2>

            @if(session('status'))
                <div class="xlink-login-status" role="status">{{ session('status') }}</div>
            @endif

            @if($errors->any())
                <div class="xlink-login-errors" role="alert">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" novalidate>
                @csrf
                <label class="xlink-login-field" for="email">
                    <span class="xlink-login-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 16 16" fill="currentColor"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM2 14s-1 0-1-1 1-4 7-4 7 3 7 4-1 1-1 1H2Z"/></svg>
                    </span>
                    <input id="email" type="text" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="Username" autofocus>
                </label>

                <label class="xlink-login-field" for="password">
                    <span class="xlink-login-field-icon" aria-hidden="true">
                        <svg viewBox="0 0 16 16" fill="currentColor"><path d="M3.5 11.5a3.5 3.5 0 1 1 2.8-1.4L5 11.4V13H3.5v1.5H1V12l3.1-3.1a3.5 3.5 0 0 1-.6 2.6ZM10.5 1a4.5 4.5 0 0 0-3.9 6.8l2.1-2.1a2 2 0 1 1 1.4 1.4L8 9.2A4.5 4.5 0 1 0 10.5 1Z"/></svg>
                    </span>
                    <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Password">
                </label>

                <div class="xlink-login-options">
                    <label class="xlink-login-remember" for="remember">
                        <input id="remember" type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>Remember Me</span>
                    </label>
                    @if(Route::has('password.request'))
                        <a class="xlink-login-forgot" href="{{ route('password.request') }}">Forgot Password?</a>
                    @endif
                </div>

                <button class="xlink-login-submit" type="submit">Login</button>
            </form>
        </div>
    </section>
</main>

<script>
    (() => {
        const root = document.documentElement;
        const buttons = document.querySelectorAll('[data-xlink-theme]');
        let preference = 'auto';

        try {
            preference = localStorage.getItem('theme') || 'auto';
        } catch (error) {
            preference = 'auto';
        }

        const applyTheme = (nextPreference, persist = false) => {
            preference = ['light', 'dark', 'auto'].includes(nextPreference) ? nextPreference : 'auto';
            const effective = preference === 'auto'
                ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : preference;

            root.setAttribute('data-bs-theme', effective);
            root.classList.toggle('dark', effective === 'dark');

            buttons.forEach((button) => {
                button.setAttribute('aria-pressed', String(button.dataset.xlinkTheme === preference));
            });

            if (persist) {
                try {
                    localStorage.setItem('theme', preference);
                } catch (error) {
                    // Theme remains active for this page when storage is unavailable.
                }
            }
        };

        buttons.forEach((button) => {
            button.addEventListener('click', () => applyTheme(button.dataset.xlinkTheme, true));
        });

        applyTheme(preference);

        if (window.matchMedia) {
            const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
            systemTheme.addEventListener('change', () => {
                if (preference === 'auto') {
                    applyTheme('auto');
                }
            });
        }
    })();
</script>
</x-guest-layout>
