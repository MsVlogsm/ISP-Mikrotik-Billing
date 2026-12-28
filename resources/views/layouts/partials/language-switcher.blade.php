@once
<style>
    .xlink-language-switcher {
        display: inline-flex;
        align-items: center;
    }
    .xlink-language-switcher__toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        min-height: 2.35rem;
        padding: .42rem .75rem;
        border: 1px solid var(--bs-border-color, #d2d5df);
        border-radius: 999px;
        background: var(--bs-body-bg, #ffffff);
        color: var(--bs-body-color, #343145);
        font-size: .82rem;
        font-weight: 750;
        line-height: 1.2;
        box-shadow: 0 3px 10px rgba(23, 32, 56, .08);
        white-space: nowrap;
    }
    .xlink-language-switcher__toggle:hover,
    .xlink-language-switcher__toggle:focus-visible {
        border-color: #1d9bf0;
        color: var(--bs-emphasis-color, #211e2e);
        box-shadow: 0 0 0 .2rem rgba(29, 155, 240, .16);
        outline: none;
    }
    .xlink-language-switcher__menu {
        min-width: 10.5rem;
        margin-top: .55rem !important;
        padding: .35rem;
        border: 1px solid var(--bs-border-color, #d2d5df);
        border-radius: .85rem;
        background: var(--bs-body-bg, #ffffff);
        box-shadow: 0 12px 30px rgba(15, 23, 42, .14);
    }
    .xlink-language-switcher__menu .dropdown-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .8rem;
        padding: .58rem .7rem;
        border-radius: .55rem;
        color: var(--bs-body-color, #343145);
        font-size: .84rem;
        font-weight: 650;
    }
    .xlink-language-switcher__menu .dropdown-item.active {
        background: #5749d6;
        color: #ffffff;
    }
    html[data-bs-theme="dark"] .xlink-language-switcher__toggle {
        border-color: #454b54;
        background: #202327;
        color: #f4f6f8;
    }
    html[data-bs-theme="dark"] .xlink-language-switcher__toggle:hover,
    html[data-bs-theme="dark"] .xlink-language-switcher__toggle:focus-visible {
        color: #ffffff;
    }
    html[data-bs-theme="dark"] .xlink-language-switcher__menu .dropdown-item.active {
        background: #7367f0;
        color: #ffffff;
    }
    .xlink-language-switcher-guest {
        position: fixed;
        top: 1rem;
        right: 1rem;
        z-index: 1090;
    }
    @media (max-width: 640px) {
        .xlink-language-switcher-guest {
            top: .75rem;
            right: .75rem;
        }
    }
</style>
@endonce

<div class="dropdown xlink-language-switcher">
    <button
        class="btn xlink-language-switcher__toggle dropdown-toggle"
        type="button"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        aria-label="{{ app()->getLocale() === 'bn' ? 'ভাষা পরিবর্তন' : 'Change language' }}"
        title="{{ app()->getLocale() === 'bn' ? 'ভাষা পরিবর্তন' : 'Change language' }}"
    >
        <i class="bi bi-translate" aria-hidden="true"></i>
        <span>{{ app()->getLocale() === 'bn' ? 'বাংলা' : 'EN' }}</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end xlink-language-switcher__menu">
        <li>
            <a
                class="dropdown-item {{ app()->getLocale() === 'en' ? 'active' : '' }}"
                href="{{ route('welcome.lang', 'en') }}"
                lang="en"
                hreflang="en"
                @if (app()->getLocale() === 'en') aria-current="page" @endif
            >
                <span>English</span>
                @if (app()->getLocale() === 'en')
                    <i class="bi bi-check2" aria-hidden="true"></i>
                @endif
            </a>
        </li>
        <li>
            <a
                class="dropdown-item {{ app()->getLocale() === 'bn' ? 'active' : '' }}"
                href="{{ route('welcome.lang', 'bn') }}"
                lang="bn"
                hreflang="bn"
                @if (app()->getLocale() === 'bn') aria-current="page" @endif
            >
                <span>বাংলা</span>
                @if (app()->getLocale() === 'bn')
                    <i class="bi bi-check2" aria-hidden="true"></i>
                @endif
            </a>
        </li>
    </ul>
</div>
