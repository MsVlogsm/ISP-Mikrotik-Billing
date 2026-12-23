# X-Link Billing — UI/UX Design System

**Status:** Active design-system baseline  
**Implementation stack:** Laravel 13, Blade, Livewire 4, Filament 5, Bootstrap 5, Tailwind CSS  
**Primary product context:** ISP billing, customer operations, finance, and network monitoring

## Design direction

Use a **data-dense dashboard with Minimalism & Swiss Style**, paired with an OLED-friendly dark theme. Prioritize scanability, operational speed, reliable status communication, and clear information hierarchy over decorative effects.

This direction follows the UI UX Pro Max product matches for Financial Dashboard, Analytics Dashboard, and Invoice & Billing Tool, with its Data-Dense Dashboard, Minimalism & Swiss Style, and Dark Mode (OLED) style guidance.

## Color system

### Dark theme

| Token | Value | Use |
|---|---|---|
| App background | `#000000` | Main canvas |
| Surface | `#16181C` | Cards, panels, menus |
| Raised surface | `#202327` | Nested panels and headers |
| Hover surface | `#292D32` | Hover and selected neutral surfaces |
| Border | `#2F3336` | Dividers and control boundaries |
| Primary text | `#E7E9EA` | Headings, values, primary content |
| Muted text | `#A8B0B8` | Supporting labels and metadata |
| Accent | `#1D9BF0` | Links, primary actions, focus |
| Accent hover | `#64B5F6` | Hover and active link state |

### Semantic status colors

| Meaning | Token |
|---|---|
| Success / paid / online | `#22C55E` |
| Warning / due / degraded | `#F59E0B` |
| Danger / failed / offline | `#EF4444` |
| Neutral / unknown | Existing neutral theme token |

Status must never be communicated by color alone. Keep the existing text labels and icons that identify each state.

### Light theme

Keep the current light theme palette and behavior. Dark-theme tokens are scoped to `html[data-bs-theme="dark"]`; do not invert the light palette or force dark surfaces into light mode.

## Typography

- Retain the existing application font setup (Poppins headings and Open Sans body); do not add a new font dependency.
- Use a clear hierarchy for page titles, section headings, labels, helper text, and table data.
- Use tabular numerals for money, balances, customer counts, traffic values, and other changing numeric columns.
- Keep body copy comfortably readable; use compact sizing only for secondary table metadata.

## Layout and density

- Use an 8px spacing rhythm and a 12-column responsive grid where a page needs a grid.
- Prefer compact dashboard cards and tables while preserving enough separation for quick scanning.
- Keep data tables inside responsive wrappers; do not create page-level horizontal overflow.
- Verify layouts at 375px, 768px, 1024px, and 1440px.
- On touch layouts, controls should retain at least a 44px interaction height where practical.

## Components

- **Cards and panels:** consistent 12px neutral-surface radius, restrained elevation, and clear section headers.
- **Tables:** compact but readable cell padding, vertically centered content, stable numeric alignment, and clear header hierarchy.
- **Forms:** visible labels, inline field errors, persistent helper text for complex fields, and clear submit/loading/success/error feedback.
- **Buttons:** one visually dominant primary action per view; secondary and destructive actions remain distinct.
- **Navigation:** preserve the existing sidebar structure, menu labels, permission visibility, and active-route behavior.
- **Charts:** retain legends and tooltips; pair status colors with text or symbols and keep chart labels readable in both themes.

## Interaction and accessibility

- Maintain keyboard-operable controls and visible focus indicators.
- Keep labels programmatically associated with their controls and connect inline errors with their fields.
- Provide loading feedback for asynchronous actions; disable duplicate submission while an action is in progress.
- Respect `prefers-reduced-motion`; motion is functional, subtle, and never blocks interaction.
- Use the application's existing icon set consistently; do not introduce emoji as interface icons.
- Preserve zoom and natural text reflow; avoid clipping labels, badges, and long identifiers.

## Implementation boundaries

- This is a presentation-only design system.
- Do not alter billing calculations, payment/expiry rules, customer state transitions, database schema, migrations, API contracts, polling jobs, routes, permissions, or authorization.
- Do not replace Bootstrap, Livewire, Filament, DataTables, or the existing theme controls.
- Do not modify the light theme, existing sidebar/navigation behavior, or page-specific business workflows as part of the shared foundation.
- For future page-specific exceptions, add an override under `design-system/x-link-billing/pages/<page>.md`; the master system remains the default source of truth.

## Source guidance

- UI UX Pro Max product dataset: Financial Dashboard (#6), Analytics Dashboard (#7), Invoice & Billing Tool (#105).
- UI UX Pro Max style dataset: Minimalism & Swiss Style (#1), Dark Mode (OLED) (#7), Data-Dense Dashboard (#28).
- UI UX Pro Max Laravel 13.x stack guidance: Blade components/layouts, Vite assets, Livewire binding and loading states, safe Blade escaping, responsive/paginated tables, and policy-backed authorization.
- Laravel 13 documentation (Context7): Blade layout/component composition and Vite entry-point loading.
