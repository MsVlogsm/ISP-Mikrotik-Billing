<button
    type="button"
    class="aix-template-customizer-edge"
    data-bs-toggle="offcanvas"
    data-bs-target="#aixTemplateCustomizer"
    aria-controls="aixTemplateCustomizer"
    aria-label="Open Template Customizer"
    title="Template Customizer"
>
    <i class="bi bi-palette2"></i>
    <span>Template Customizer</span>
</button>

<div class="offcanvas offcanvas-end aix-template-customizer" tabindex="-1" id="aixTemplateCustomizer" aria-labelledby="aixTemplateCustomizerLabel">
    <div class="offcanvas-header aix-template-customizer-header">
        <div>
            <h5 class="offcanvas-title mb-1" id="aixTemplateCustomizerLabel">Template Customizer</h5>
            <p class="mb-0">Customize and preview in real time</p>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body aix-template-customizer-body">
        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Theming</h6>
            <label class="aix-template-label">Primary Color</label>
            <div class="aix-template-color-presets" role="radiogroup" aria-label="Primary Color">
                <input class="visually-hidden" type="radio" name="aix-primary-preset" id="aix-primary-preset-1" value="#7367F0" checked>
                <label for="aix-primary-preset-1" style="--aix-swatch:#7367F0" aria-label="Primary color 1"></label>
                <input class="visually-hidden" type="radio" name="aix-primary-preset" id="aix-primary-preset-2" value="#28C76F">
                <label for="aix-primary-preset-2" style="--aix-swatch:#28C76F" aria-label="Primary color 2"></label>
                <input class="visually-hidden" type="radio" name="aix-primary-preset" id="aix-primary-preset-3" value="#00CFE8">
                <label for="aix-primary-preset-3" style="--aix-swatch:#00CFE8" aria-label="Primary color 3"></label>
                <input class="visually-hidden" type="radio" name="aix-primary-preset" id="aix-primary-preset-4" value="#FF9F43">
                <label for="aix-primary-preset-4" style="--aix-swatch:#FF9F43" aria-label="Primary color 4"></label>
                <input class="visually-hidden" type="radio" name="aix-primary-preset" id="aix-primary-preset-5" value="#EA5455">
                <label for="aix-primary-preset-5" style="--aix-swatch:#EA5455" aria-label="Primary color 5"></label>
                <button type="button" class="aix-template-color-picker-toggle" aria-label="toggle color picker dialog" aria-expanded="false" aria-controls="aixTemplateColorPicker">
                    <i class="bi bi-eyedropper"></i>
                </button>
            </div>

            <div class="aix-template-color-picker" id="aixTemplateColorPicker" hidden>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <button type="button" class="aix-template-previous-color" aria-label="use previous color" title="Use previous color">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </button>
                    <input aria-label="color input field" type="text" class="form-control form-control-sm" id="aixTemplateColorValue" value="#7367F0" spellcheck="false" autocomplete="off">
                    <input type="color" class="form-control form-control-color" id="aixTemplateNativeColor" value="#7367F0" aria-label="Choose primary color">
                </div>
                <div class="aix-template-color-formats" role="group" aria-label="Color format">
                    <button type="button" class="active" data-color-format="HEXA">HEXA</button>
                    <button type="button" data-color-format="RGBA">RGBA</button>
                    <button type="button" data-color-format="HSLA">HSLA</button>
                    <button type="button" data-color-format="HSVA">HSVA</button>
                    <button type="button" data-color-format="CMYK">CMYK</button>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <input aria-label="save and close" type="button" class="btn btn-primary btn-sm" value="Save" data-color-action="save">
                    <input aria-label="cancel and close" type="button" class="btn btn-outline-secondary btn-sm" value="Cancel" data-color-action="cancel">
                    <input aria-label="clear and close" type="button" class="btn btn-outline-danger btn-sm" value="Clear" data-color-action="clear">
                </div>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Theme</h6>
            <div class="aix-template-choice-grid aix-template-choice-grid-3">
                <label class="aix-template-choice"><input type="radio" name="aix-theme" value="light"><span>Light</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-theme" value="dark"><span>Dark</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-theme" value="system"><span>System</span></label>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Skins</h6>
            <div class="aix-template-choice-grid aix-template-choice-grid-3">
                <label class="aix-template-choice"><input type="radio" name="aix-skin" value="default"><span>Default</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-skin" value="bordered"><span>Bordered</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-skin" value="semi-dark"><span>Semi Dark</span></label>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Layout</h6>
            <label class="aix-template-label">Menu (Navigation)</label>
            <div class="aix-template-choice-grid aix-template-choice-grid-2">
                <label class="aix-template-choice"><input type="radio" name="aix-menu" value="expanded"><span>Expanded</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-menu" value="collapsed"><span>Collapsed</span></label>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Navbar Type</h6>
            <div class="aix-template-choice-grid aix-template-choice-grid-3">
                <label class="aix-template-choice"><input type="radio" name="aix-navbar-type" value="sticky"><span>Sticky</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-navbar-type" value="static"><span>Static</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-navbar-type" value="hidden"><span>Hidden</span></label>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Content</h6>
            <div class="aix-template-choice-grid aix-template-choice-grid-2">
                <label class="aix-template-choice"><input type="radio" name="aix-content" value="compact"><span>Compact</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-content" value="wide"><span>Wide</span></label>
            </div>
        </section>

        <section class="aix-template-section">
            <h6 class="aix-template-section-title">Direction</h6>
            <div class="aix-template-choice-grid aix-template-choice-grid-2">
                <label class="aix-template-choice"><input type="radio" name="aix-direction" value="ltr"><span>Left to Right (En)</span></label>
                <label class="aix-template-choice"><input type="radio" name="aix-direction" value="rtl"><span>Right to Left (Ar)</span></label>
            </div>
        </section>
    </div>
</div>

<style>
    .aix-template-customizer-edge {
        position: fixed;
        z-index: 1075;
        top: 46%;
        right: 0;
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .8rem .65rem;
        border: 0;
        border-radius: .6rem 0 0 .6rem;
        background: #7367f0;
        color: #fff;
        box-shadow: 0 4px 18px rgba(35, 30, 90, .25);
        writing-mode: vertical-rl;
        transform: rotate(180deg);
        font-size: .78rem;
        font-weight: 600;
    }
    .aix-template-customizer-edge:hover,
    .aix-template-customizer-edge:focus-visible {
        background: #5e50ee;
        color: #fff;
    }
    .aix-template-customizer {
        --aix-template-accent: #7367f0;
        z-index: 1090;
        width: min(410px, 100vw);
        border: 0;
        box-shadow: -10px 0 35px rgba(15, 23, 42, .16);
    }
    .aix-template-customizer-header {
        padding: 1.25rem 1.35rem;
        color: #fff;
        background: linear-gradient(115deg, #7367f0 0%, #5e50ee 100%);
    }
    .aix-template-customizer-header p {
        font-size: .78rem;
        color: rgba(255,255,255,.82);
    }
    .aix-template-customizer-body {
        padding: 1.25rem 1.35rem 2rem;
    }
    .aix-template-section {
        padding: 0 0 1.15rem;
        margin: 0 0 1.1rem;
        border-bottom: 1px solid var(--bs-border-color);
    }
    .aix-template-section:last-child {
        margin-bottom: 0;
        border-bottom: 0;
    }
    .aix-template-section-title {
        margin: 0 0 .85rem;
        font-size: .92rem;
        font-weight: 700;
    }
    .aix-template-label {
        display: block;
        margin-bottom: .65rem;
        color: var(--bs-secondary-color);
        font-size: .78rem;
        font-weight: 600;
    }
    .aix-template-color-presets {
        display: flex;
        align-items: center;
        gap: .8rem;
    }
    .aix-template-color-presets label {
        width: 1.65rem;
        height: 1.65rem;
        margin: 0;
        border: 2px solid transparent;
        border-radius: 50%;
        background: var(--aix-swatch);
        box-shadow: inset 0 0 0 2px rgba(255,255,255,.9), 0 0 0 1px rgba(15,23,42,.12);
        cursor: pointer;
    }
    .aix-template-color-presets input:checked + label {
        outline: 2px solid var(--aix-swatch);
        outline-offset: 3px;
    }
    .aix-template-color-picker-toggle,
    .aix-template-previous-color {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        border: 1px solid var(--bs-border-color);
        border-radius: .5rem;
        background: var(--bs-tertiary-bg);
        color: var(--bs-body-color);
    }
    .aix-template-color-picker {
        padding: .8rem;
        margin-top: 1rem;
        border: 1px solid var(--bs-border-color);
        border-radius: .65rem;
        background: var(--bs-tertiary-bg);
    }
    .aix-template-color-picker[hidden] {
        display: none !important;
    }
    .aix-template-color-formats {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: .25rem;
    }
    .aix-template-color-formats button {
        padding: .35rem .15rem;
        border: 1px solid transparent;
        border-radius: .35rem;
        background: transparent;
        color: var(--bs-secondary-color);
        font-size: .65rem;
        font-weight: 700;
    }
    .aix-template-color-formats button.active {
        border-color: var(--aix-template-accent);
        background: color-mix(in srgb, var(--aix-template-accent) 12%, transparent);
        color: var(--aix-template-accent);
    }
    .aix-template-choice-grid {
        display: grid;
        gap: .55rem;
    }
    .aix-template-choice-grid-2 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .aix-template-choice-grid-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .aix-template-choice {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 2.55rem;
        padding: .45rem .35rem;
        border: 1px solid var(--bs-border-color);
        border-radius: .5rem;
        background: var(--bs-tertiary-bg);
        color: var(--bs-body-color);
        font-size: .75rem;
        text-align: center;
        cursor: pointer;
    }
    .aix-template-choice input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .aix-template-choice:has(input:checked) {
        border-color: var(--aix-template-accent);
        background: color-mix(in srgb, var(--aix-template-accent) 10%, var(--bs-body-bg));
        color: var(--aix-template-accent);
        box-shadow: 0 0 0 1px var(--aix-template-accent);
        font-weight: 700;
    }
    .aix-template-skin-bordered .navbar-vertical {
        border-right: 1px solid var(--bs-border-color) !important;
        box-shadow: none !important;
    }
    .aix-template-skin-bordered .content .card {
        border: 1px solid var(--bs-border-color) !important;
        box-shadow: none !important;
    }
    .aix-template-skin-semi-dark .navbar-vertical {
        background: #1f2937 !important;
        border-right: 1px solid #374151 !important;
        color: #e5e7eb !important;
    }
    .aix-template-skin-semi-dark .navbar-vertical .navbar-brand,
    .aix-template-skin-semi-dark .navbar-vertical .navbar-vertical-label,
    .aix-template-skin-semi-dark .navbar-vertical .nav-link,
    .aix-template-skin-semi-dark .navbar-vertical .nav-link i {
        color: #e5e7eb !important;
    }
    .aix-template-skin-semi-dark .navbar-vertical .nav-link:hover,
    .aix-template-skin-semi-dark .navbar-vertical .nav-link.active {
        background: rgba(255,255,255,.12) !important;
        color: #fff !important;
    }
    html[data-aix-template-primary="true"] .btn-primary,
    html[data-aix-template-primary="true"] .bg-primary {
        --bs-btn-bg: var(--aix-template-primary);
        --bs-btn-border-color: var(--aix-template-primary);
        background-color: var(--aix-template-primary) !important;
        border-color: var(--aix-template-primary) !important;
    }
    html[data-aix-template-primary="true"] .text-primary,
    html[data-aix-template-primary="true"] .nav-link.active {
        color: var(--aix-template-primary) !important;
    }
    html[data-aix-template-primary="true"] .form-check-input:checked {
        background-color: var(--aix-template-primary);
        border-color: var(--aix-template-primary);
    }
    @media (min-width: 1200px) {
    html[data-aix-navbar-type="sticky"] .navbar-vertical {
        position: fixed !important;
        top: 0 !important;
        align-self: flex-start;
        height: 100vh !important;
    }
    html[data-aix-navbar-type="static"] .navbar-vertical {
        position: relative !important;
        top: auto !important;
        height: auto !important;
        min-height: 100vh;
    }
    }
    html[data-aix-navbar-type="hidden"] .navbar-vertical {
        display: none !important;
    }
    html[data-aix-navbar-type="hidden"] body.fi-body .content {
        width: 100% !important;
        max-width: 100% !important;
    }
    @media (max-width: 575.98px) {
        .aix-template-customizer {
            width: 100vw;
        }
        .aix-template-customizer-edge {
            top: auto;
            bottom: 8rem;
        }
    }
</style>

<script>
    (() => {
        const panel = document.getElementById('aixTemplateCustomizer');
        if (!panel || panel.dataset.initialized === 'true') return;
        panel.dataset.initialized = 'true';

        const root = document.documentElement;
        const body = document.body;
        const storageKey = 'aix-template-customizer-settings';
        const defaultColor = '#7367F0';
        const readStored = () => {
            try {
                return JSON.parse(localStorage.getItem(storageKey) || '{}');
            } catch (error) {
                return {};
            }
        };
        const stored = readStored();
        const oldTheme = localStorage.getItem('theme') || 'auto';
        const boolValue = (key, fallback) => {
            const value = localStorage.getItem(key);
            return value === null ? fallback : JSON.parse(value);
        };
        const state = {
            primaryColor: stored.primaryColor || localStorage.getItem('aix-template-primary-color') || defaultColor,
            theme: stored.theme || (oldTheme === 'auto' ? 'system' : oldTheme),
            skin: stored.skin || 'default',
            menu: stored.menu || (boolValue('isNavbarVerticalCollapsed', false) ? 'collapsed' : 'expanded'),
            navbarType: stored.navbarType || localStorage.getItem('aix-template-navbar-type') || 'sticky',
            content: stored.content || (boolValue('isFluid', true) ? 'wide' : 'compact'),
            direction: stored.direction || (boolValue('isRTL', false) ? 'rtl' : 'ltr')
        };
        let previousColor = state.primaryColor;
        let colorFormat = 'HEXA';
        let savedColor = state.primaryColor;

        const rgbFromHex = (hex) => {
            const match = String(hex).trim().replace(/^#/, '').match(/^([0-9a-f]{3}|[0-9a-f]{6})$/i);
            if (!match) return null;
            const value = match[1].length === 3 ? match[1].split('').map(char => char + char).join('') : match[1];
            return [parseInt(value.slice(0, 2), 16), parseInt(value.slice(2, 4), 16), parseInt(value.slice(4, 6), 16)];
        };
        const hexFromRgb = (rgb) => '#' + rgb.map(value => Math.max(0, Math.min(255, Math.round(value))).toString(16).padStart(2, '0')).join('').toUpperCase();
        const rgbToHsl = ([r, g, b]) => {
            r /= 255; g /= 255; b /= 255;
            const max = Math.max(r, g, b), min = Math.min(r, g, b), delta = max - min;
            let h = 0, s = 0;
            const l = (max + min) / 2;
            if (delta) {
                s = delta / (1 - Math.abs(2 * l - 1));
                if (max === r) h = ((g - b) / delta) % 6;
                else if (max === g) h = (b - r) / delta + 2;
                else h = (r - g) / delta + 4;
                h *= 60;
                if (h < 0) h += 360;
            }
            return [Math.round(h), Math.round(s * 100), Math.round(l * 100)];
        };
        const rgbToHsv = ([r, g, b]) => {
            r /= 255; g /= 255; b /= 255;
            const max = Math.max(r, g, b), min = Math.min(r, g, b), delta = max - min;
            let h = 0;
            if (delta) {
                if (max === r) h = ((g - b) / delta) % 6;
                else if (max === g) h = (b - r) / delta + 2;
                else h = (r - g) / delta + 4;
                h *= 60;
                if (h < 0) h += 360;
            }
            return [Math.round(h), Math.round(max === 0 ? 0 : delta / max * 100), Math.round(max * 100)];
        };
        const rgbToCmyk = ([r, g, b]) => {
            const red = r / 255, green = g / 255, blue = b / 255;
            const k = 1 - Math.max(red, green, blue);
            if (k === 1) return [0, 0, 0, 100];
            return [
                Math.round((1 - red - k) / (1 - k) * 100),
                Math.round((1 - green - k) / (1 - k) * 100),
                Math.round((1 - blue - k) / (1 - k) * 100),
                Math.round(k * 100)
            ];
        };
        const formattedColor = (hex) => {
            const rgb = rgbFromHex(hex);
            if (!rgb) return hex;
            if (colorFormat === 'RGBA') return 'rgba(' + rgb.join(', ') + ', 1)';
            if (colorFormat === 'HSLA') {
                const hsl = rgbToHsl(rgb);
                return 'hsla(' + hsl[0] + ', ' + hsl[1] + '%, ' + hsl[2] + '%, 1)';
            }
            if (colorFormat === 'HSVA') {
                const hsv = rgbToHsv(rgb);
                return 'hsva(' + hsv[0] + ', ' + hsv[1] + '%, ' + hsv[2] + '%, 1)';
            }
            if (colorFormat === 'CMYK') return 'cmyk(' + rgbToCmyk(rgb).join(', ') + ')';
            return hex.toUpperCase();
        };
        const hslToRgb = (h, s, l) => {
            h = ((h % 360) + 360) % 360 / 360;
            s /= 100; l /= 100;
            const hue = (p, q, t) => {
                if (t < 0) t += 1;
                if (t > 1) t -= 1;
                if (t < 1 / 6) return p + (q - p) * 6 * t;
                if (t < 1 / 2) return q;
                if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;
                return p;
            };
            if (s === 0) return [l * 255, l * 255, l * 255];
            const q = l < .5 ? l * (1 + s) : l + s - l * s;
            const p = 2 * l - q;
            return [hue(p, q, h + 1 / 3) * 255, hue(p, q, h) * 255, hue(p, q, h - 1 / 3) * 255];
        };
        const hsvToRgb = (h, s, v) => {
            h = ((h % 360) + 360) % 360;
            s /= 100; v /= 100;
            const c = v * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = v - c;
            let rgb = [0, 0, 0];
            if (h < 60) rgb = [c, x, 0];
            else if (h < 120) rgb = [x, c, 0];
            else if (h < 180) rgb = [0, c, x];
            else if (h < 240) rgb = [0, x, c];
            else if (h < 300) rgb = [x, 0, c];
            else rgb = [c, 0, x];
            return rgb.map(value => (value + m) * 255);
        };
        const colorToHex = (value) => {
            const input = String(value).trim();
            const direct = rgbFromHex(input);
            if (direct) return hexFromRgb(direct);
            const rgbMatch = input.match(/^rgba?\(\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)/i);
            if (rgbMatch) return hexFromRgb(rgbMatch.slice(1, 4).map(Number));
            const hslMatch = input.match(/^hsla?\(\s*(-?\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)%\s*,\s*(\d+(?:\.\d+)?)%/i);
            if (hslMatch) return hexFromRgb(hslToRgb(...hslMatch.slice(1, 4).map(Number)));
            const hsvMatch = input.match(/^hsva?\(\s*(-?\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)%\s*,\s*(\d+(?:\.\d+)?)%/i);
            if (hsvMatch) return hexFromRgb(hsvToRgb(...hsvMatch.slice(1, 4).map(Number)));
            const cmykMatch = input.match(/^cmyk\(\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)\s*,\s*(\d+(?:\.\d+)?)/i);
            if (cmykMatch) {
                const [cyan, magenta, yellow, black] = cmykMatch.slice(1, 5).map(number => Number(number) / 100);
                return hexFromRgb([(1 - cyan) * (1 - black) * 255, (1 - magenta) * (1 - black) * 255, (1 - yellow) * (1 - black) * 255]);
            }
            if (!window.CSS || !CSS.supports('color', input)) return null;
            const probe = document.createElement('span');
            probe.style.color = input;
            body.appendChild(probe);
            const rgb = getComputedStyle(probe).color.match(/\d+/g);
            probe.remove();
            return rgb && rgb.length >= 3 ? hexFromRgb(rgb.slice(0, 3).map(Number)) : null;
        };
        const persist = () => {
            localStorage.setItem(storageKey, JSON.stringify(state));
        };
        const syncRadios = () => {
            panel.querySelectorAll('input[type="radio"][name^="aix-"]').forEach(input => {
                if (input.name === 'aix-primary-preset') input.checked = input.value.toUpperCase() === state.primaryColor.toUpperCase();
                else if (input.name === 'aix-theme') input.checked = input.value === state.theme;
                else if (input.name === 'aix-skin') input.checked = input.value === state.skin;
                else if (input.name === 'aix-menu') input.checked = input.value === state.menu;
                else if (input.name === 'aix-navbar-type') input.checked = input.value === state.navbarType;
                else if (input.name === 'aix-content') input.checked = input.value === state.content;
                else if (input.name === 'aix-direction') input.checked = input.value === state.direction;
            });
        };
        const applyPrimaryColor = (color, save = false) => {
            const rgb = rgbFromHex(color);
            if (!rgb) return;
            previousColor = state.primaryColor;
            state.primaryColor = hexFromRgb(rgb);
            root.style.setProperty('--aix-template-primary', state.primaryColor);
            root.style.setProperty('--aix-template-primary-rgb', rgb.join(', '));
            root.style.setProperty('--bs-primary', state.primaryColor);
            root.style.setProperty('--bs-primary-rgb', rgb.join(', '));
            root.style.setProperty('--brand-accent', state.primaryColor);
            root.dataset.aixTemplatePrimary = 'true';
            panel.style.setProperty('--aix-template-accent', state.primaryColor);
            if (save) {
                savedColor = state.primaryColor;
                localStorage.setItem('aix-template-primary-color', savedColor);
                persist();
            }
            syncRadios();
            updateColorFields();
        };
        const applyTheme = () => {
            const dark = state.theme === 'dark' || (state.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            root.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
            root.classList.toggle('dark', dark);
            localStorage.setItem('theme', state.theme === 'system' ? 'auto' : state.theme);
        };
        const applySkin = () => {
            body.classList.remove('aix-template-skin-default', 'aix-template-skin-bordered', 'aix-template-skin-semi-dark');
            if (state.skin !== 'default') body.classList.add('aix-template-skin-' + state.skin);
        };
        const applyMenu = () => {
            const collapsed = state.menu === 'collapsed';
            root.classList.toggle('navbar-vertical-collapsed', collapsed);
            localStorage.setItem('isNavbarVerticalCollapsed', String(collapsed));
            document.dispatchEvent(new CustomEvent('navbarVerticalToggled', { detail: { isCollapsed: collapsed } }));
        };
        const applyNavbarType = () => {
            root.dataset.aixNavbarType = state.navbarType;
            localStorage.setItem('aix-template-navbar-type', state.navbarType);
        };
        const applyContent = () => {
            const container = document.querySelector('[data-layout="container"]');
            if (container) {
                container.classList.toggle('container-fluid', state.content === 'wide');
                container.classList.toggle('container', state.content === 'compact');
            }
            localStorage.setItem('isFluid', String(state.content === 'wide'));
        };
        const applyDirection = () => {
            root.setAttribute('dir', state.direction);
            localStorage.setItem('isRTL', String(state.direction === 'rtl'));
        };
        const applySettings = () => {
            applyTheme();
            applySkin();
            applyMenu();
            applyNavbarType();
            applyContent();
            applyDirection();
            persist();
            syncRadios();
        };
        const updateColorFields = () => {
            const value = panel.querySelector('#aixTemplateColorValue');
            const native = panel.querySelector('#aixTemplateNativeColor');
            if (value) value.value = formattedColor(state.primaryColor);
            if (native) native.value = state.primaryColor;
        };

        syncRadios();
        applySettings();
        if (localStorage.getItem('aix-template-primary-color')) applyPrimaryColor(state.primaryColor);

        panel.querySelectorAll('input[type="radio"][name^="aix-"]').forEach(input => {
            input.addEventListener('change', () => {
                if (input.name === 'aix-primary-preset') {
                    applyPrimaryColor(input.value, true);
                    return;
                }
                const key = {
                    'aix-theme': 'theme',
                    'aix-skin': 'skin',
                    'aix-menu': 'menu',
                    'aix-navbar-type': 'navbarType',
                    'aix-content': 'content',
                    'aix-direction': 'direction'
                }[input.name];
                if (key) {
                    state[key] = input.value;
                    applySettings();
                }
            });
        });

        const pickerToggle = panel.querySelector('.aix-template-color-picker-toggle');
        const picker = panel.querySelector('#aixTemplateColorPicker');
        pickerToggle?.addEventListener('click', () => {
            const open = picker.hasAttribute('hidden');
            picker.toggleAttribute('hidden', !open);
            pickerToggle.setAttribute('aria-expanded', String(open));
        });
        panel.querySelectorAll('[data-color-format]').forEach(button => {
            button.addEventListener('click', () => {
                colorFormat = button.dataset.colorFormat;
                panel.querySelectorAll('[data-color-format]').forEach(option => option.classList.toggle('active', option === button));
                updateColorFields();
            });
        });
        panel.querySelector('#aixTemplateColorValue')?.addEventListener('input', event => {
            const color = colorToHex(event.target.value);
            if (color) {
                applyPrimaryColor(color);
                const native = panel.querySelector('#aixTemplateNativeColor');
                if (native) native.value = color;
            }
        });
        panel.querySelector('#aixTemplateNativeColor')?.addEventListener('input', event => applyPrimaryColor(event.target.value));
        panel.querySelector('.aix-template-previous-color')?.addEventListener('click', () => applyPrimaryColor(previousColor));
        panel.querySelectorAll('[data-color-action]').forEach(button => {
            button.addEventListener('click', () => {
                if (button.dataset.colorAction === 'save') {
                    applyPrimaryColor(state.primaryColor, true);
                    picker.setAttribute('hidden', '');
                    pickerToggle?.setAttribute('aria-expanded', 'false');
                } else if (button.dataset.colorAction === 'cancel') {
                    applyPrimaryColor(savedColor);
                    picker.setAttribute('hidden', '');
                    pickerToggle?.setAttribute('aria-expanded', 'false');
                } else {
                    applyPrimaryColor(defaultColor, true);
                    picker.setAttribute('hidden', '');
                    pickerToggle?.setAttribute('aria-expanded', 'false');
                }
            });
        });
        if (state.theme === 'system' && window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTheme);
        }
    })();
</script>
