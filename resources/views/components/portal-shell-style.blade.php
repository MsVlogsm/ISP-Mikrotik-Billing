<style>
/* Customer Portal — X-Link Billing compact admin-style shell */
:root {
    --sidebar-width: 15.5rem !important;
    --sidebar-collapsed-width: 4.5rem !important;
}
.fi-sidebar {
    background: #07111d !important;
    border-right: 1px solid rgba(255,255,255,.08) !important;
}
.fi-sidebar-header {
    min-height: 3.25rem !important;
    background: #07111d !important;
    border-bottom: 1px solid rgba(255,255,255,.08) !important;
}
.fi-sidebar-header .fi-logo {
    max-height: 2.1rem !important;
    object-fit: contain !important;
}
.fi-sidebar-nav {
    padding: .5rem !important;
}
.fi-sidebar-item-button {
    min-height: 2rem !important;
    border-radius: .4rem !important;
    padding: .35rem .5rem !important;
    font-size: .72rem !important;
}
.fi-sidebar-group-label {
    font-size: .62rem !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: .04em !important;
    color: #718096 !important;
}
.fi-sidebar-item-icon {
    width: 1rem !important;
    height: 1rem !important;
}
.fi-main {
    background: #f7f9fc !important;
}
.fi-topbar {
    min-height: 3.25rem !important;
    background: #fff !important;
    border-bottom: 1px solid #e5e7eb !important;
}
.fi-page {
    max-width: none !important;
}
.fi-page-header {
    padding-top: .55rem !important;
    padding-bottom: .55rem !important;
}
.fi-page-header-heading {
    font-size: .9rem !important;
}
.fi-section, .fi-wi, .portal-card {
    border-radius: .45rem !important;
    box-shadow: 0 1px 2px rgba(15,23,42,.05) !important;
}
</style>
<style>
/* X-Link customer portal — responsive navigation and readable work area */
.fi-sidebar {
    background: #0b1522 !important;
    border-right: 1px solid #253346 !important;
    box-shadow: 8px 0 26px rgba(4, 12, 22, .10) !important;
}
.fi-sidebar-header {
    min-height: 4.25rem !important;
    padding: .6rem 1rem !important;
    background: #0b1522 !important;
    border-bottom: 1px solid rgba(255,255,255,.10) !important;
}
.fi-sidebar-header .fi-logo {
    max-height: 2.6rem !important;
    object-fit: contain !important;
}
.fi-sidebar-nav {
    padding: .8rem .7rem 1rem !important;
}
.fi-sidebar-group-label {
    margin: .8rem .65rem .4rem !important;
    color: #92a6bc !important;
    font-size: .68rem !important;
    font-weight: 800 !important;
    letter-spacing: .08em !important;
    text-transform: uppercase !important;
}
.fi-sidebar-item-button {
    min-height: 2.65rem !important;
    margin: 2px 0 !important;
    padding: .58rem .75rem !important;
    border: 1px solid transparent !important;
    border-radius: .65rem !important;
    color: #d5dfeb !important;
    font-size: .86rem !important;
    font-weight: 600 !important;
    transition: color 150ms ease, background-color 150ms ease, border-color 150ms ease !important;
}
.fi-sidebar-item-button:hover,
.fi-sidebar-item-button:focus-visible {
    color: #fff !important;
    background: #17283b !important;
    border-color: #2b4057 !important;
}
.fi-sidebar-item.fi-active > .fi-sidebar-item-button,
.fi-sidebar-item-button[aria-current="page"] {
    color: #fff !important;
    background: rgba(29, 155, 240, .18) !important;
    border-color: rgba(29, 155, 240, .32) !important;
    box-shadow: inset 3px 0 #1d9bf0 !important;
}
.fi-sidebar-item-icon {
    width: 1.15rem !important;
    height: 1.15rem !important;
}
.fi-main {
    min-width: 0;
    background: #f4f7fb !important;
}
.fi-topbar {
    min-height: 4.15rem !important;
    background: rgba(255,255,255,.94) !important;
    border-bottom: 1px solid #e2e8f0 !important;
    box-shadow: 0 2px 8px rgba(15,23,42,.035) !important;
    backdrop-filter: blur(12px);
}
.fi-page {
    max-width: none !important;
    padding-top: 1.2rem !important;
    padding-bottom: 1.5rem !important;
}
.fi-page-header {
    padding-top: .4rem !important;
    padding-bottom: .85rem !important;
}
.fi-page-header-heading {
    color: #172033;
    font-size: 1.35rem !important;
    font-weight: 800 !important;
    letter-spacing: -.025em;
}
.fi-section,
.fi-wi,
.portal-card {
    border: 1px solid #e2e8f0 !important;
    border-radius: 1rem !important;
    background: #fff;
    box-shadow: 0 1px 3px rgba(15,23,42,.055) !important;
}
.fi-section-header {
    padding: 1rem 1.1rem !important;
}
.fi-section-content {
    padding: 1.05rem 1.1rem !important;
}
.fi-ta-header-cell {
    color: #64748b !important;
    font-size: .72rem !important;
    font-weight: 750 !important;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.fi-ta-cell {
    vertical-align: middle !important;
}
.fi-input-wrp {
    border-radius: .65rem !important;
}
.portal-card {
    padding: 1.15rem !important;
    box-shadow: 0 1px 3px rgba(15,23,42,.045) !important;
}
html[data-bs-theme="dark"] .fi-main {
    background: #000 !important;
}
html[data-bs-theme="dark"] .fi-topbar {
    background: #16181c !important;
    border-bottom-color: #2f3336 !important;
}
html[data-bs-theme="dark"] .fi-page-header-heading {
    color: #e7e9ea !important;
}
html[data-bs-theme="dark"] .fi-section,
html[data-bs-theme="dark"] .fi-wi,
html[data-bs-theme="dark"] .portal-card {
    border-color: #2f3336 !important;
    background: #16181c !important;
    box-shadow: none !important;
}
html[data-bs-theme="dark"] .fi-section-header {
    border-bottom-color: #2f3336 !important;
}
html[data-bs-theme="dark"] .fi-ta-header-cell {
    color: #a8b0b8 !important;
}
@media (max-width: 767.98px) {
    :root {
        --sidebar-width: min(17rem, 88vw) !important;
    }
    .fi-topbar {
        min-height: 3.6rem !important;
    }
    .fi-page {
        padding: .85rem .8rem 1.2rem !important;
    }
    .fi-section-content {
        padding: .85rem !important;
    }
    .portal-card {
        padding: .95rem !important;
    }
}
@media (prefers-reduced-motion: reduce) {
    .fi-sidebar-item-button {
        transition: none !important;
    }
}
/* Keep the customer dashboard unmistakably X-Link */
.cp-bg-gradient-to-r.cp-from-indigo-600.cp-via-purple-600.cp-to-pink-600,
.dark .cp-bg-gradient-to-r.cp-from-indigo-700.cp-via-purple-700.cp-to-pink-700 {
    background-image: linear-gradient(118deg, #0b2b46 0%, #1267a5 54%, #0d9394 100%) !important;
}
.portal-card h3 {
    letter-spacing: -.015em;
}
.portal-card table {
    min-width: 34rem;
}
.portal-card :is(a, button):focus-visible {
    outline: 2px solid #1d9bf0;
    outline-offset: 3px;
}
@media (max-width: 639px) {
    .fi-page-header-heading {
        font-size: 1.15rem !important;
    }
    .portal-card {
        padding: .85rem !important;
    }
    .cp-bg-gradient-to-r.cp-from-indigo-600.cp-via-purple-600.cp-to-pink-600 {
        padding: 1.1rem !important;
        border-radius: 1rem !important;
    }
}
</style>
