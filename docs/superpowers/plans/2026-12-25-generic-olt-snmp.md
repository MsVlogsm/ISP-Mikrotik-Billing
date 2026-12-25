# Generic OLT SNMP Support Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add configurable Generic OLT ONU discovery and RX/TX optical readings, and read-only SNMP v1/v2c/v3 support for system and IF-MIB polling.

**Architecture:** Extend the existing `MultiVendorSnmpReadOnlyAdapter` and preserve its result contract. Add an injectable client around PHP's `SNMP` class so one session supports GET/WALK for all versions and can be tested without a physical OLT. Persist SNMPv3 settings separately, encrypt passphrases, and merge custom OIDs into the existing adapter configuration.

**Tech Stack:** PHP 8.5, Laravel 13, PHP SNMP extension, PHPUnit 12, Blade, SQLite test database.

**Spec:** `docs/superpowers/specs/2026-12-25-generic-olt-snmp-design.md`

## Global Constraints

- PHP runtime target is **8.5**; application requires Laravel **13.x**.
- No Composer SNMP dependency; use PHP's native SNMP extension.
- Read-only only: GET and WALK; no SET or provisioning behavior.
- Never infer vendor-private OIDs; use verified profiles or administrator-supplied numeric OIDs.
- Generic ONU mappings require explicit configured `onu_id` and `pon_port` columns with actual values.
- RX/TX scaling is explicit and defaults to divisor 1; never infer vendor scaling.
- SNMPv3 passphrases are encrypted at rest and never prefilled or returned to views.
- Blank secret edits preserve saved values; existing adapter_config keys survive OID edits.
- Preserve the existing adapter manager, live-metric snapshot storage and dashboard data contract.
- Work only in the approved Development worktree. No Staging/Production, Production migration, deployment, commit, push, PR or merge.

## Review Focus

1. Invalid SNMPv3 security combinations: require protocols/passphrases for authNoPriv/authPriv while supporting noAuthNoPriv.
2. Misaligned OID indexes: combine by OID suffix only; never use walk order as identity.
3. Missing Generic identity: never synthesize PON/ONU mapping from an ambiguous index.
4. Optical value normalization: preserve explicit dBm strings and apply divisors only to raw numeric readings.
5. SNMPv1/incomplete IF-MIB agents: use ifIn/ifOutOctets if high-capacity counters are absent; keep missing counters unknown.

---

### Task 1: Add the read-only SNMP session client

**Files:**
- Create: `app/Services/Olt/SnmpReadOnlyClient.php`
- Create: `tests/Unit/SnmpReadOnlyClientTest.php`

**Interface:**
- `__construct(?Closure $sessionFactory = null)`
- `open(string $host, string $version, string $credential, array $security, int $timeout, int $retries): bool`
- `get(string $oid): mixed`
- `walk(string $oid): array|false`
- `close(): void`
- The injected factory returns a fakeable session object in tests; production creates PHP's native `SNMP` instance. The client exposes no write method.

- [x] **Step 1: Write failing tests** for v1/v2c/v3 selection, community vs security-name selection, all v3 security-level settings, invalid v3 credential combinations, GET/WALK delegation, close, and missing-extension handling.
- [x] **Step 2: Run** `php8.5 artisan test --filter=SnmpReadOnlyClientTest`. Expected: failures because the client is not implemented.
- [x] **Step 3: Implement** the client using `SNMP::VERSION_1`, `VERSION_2C`, and `VERSION_3`; set timeout/retries at construction; apply numeric OID output where available while retaining type-prefixed values for the existing normalizers; configure v3 via `setSecurity`; provide deterministic close behavior.
- [x] **Step 4: Re-run** the focused test. Expected: all client tests pass, including no-extension handling.

### Task 2: Route adapter reads through the session and complete Generic ONU normalization

**Files:**
- Modify: `app/Services/Olt/Adapters/MultiVendorSnmpReadOnlyAdapter.php`
- Create: `tests/Unit/GenericSnmpAdapterTest.php`
- Retain `tests/Unit/MultiVendorSnmpReadOnlyAdapterTest.php` unchanged as an existing regression suite.

**Interfaces:**
- Adapter accepts an optional `SnmpReadOnlyClient` for deterministic tests; normal container resolution remains compatible.
- Existing result keys (`ok`, `status`, `device`, `onus`, `interfaces`, `meta.read_only`, `meta.writes_performed`) remain compatible with `OltLiveMetricsService`.

- [x] **Step 1: Write failing tests** for adapter reads via v1/v2c/v3, IF-MIB via the same session, HC-counter fallback, numeric custom-OID validation, explicit Generic `onu_id`/`pon_port` mapping, missing/mismatched identity, and RX/TX divisor handling. Assert dBm strings and scaled numeric readings are normalized.
- [x] **Step 2: Run** `php8.5 artisan test --filter=MultiVendorSnmpReadOnlyAdapterTest`. Expected: failures for missing session routing, Generic identity rules and missing optical-power normalizer.
- [x] **Step 3: Implement** session-based GET/WALK for system OIDs, IF-MIB, SFP DDM, hardware OIDs and ONU OIDs. Preserve profile safeguards and result metadata. Add numeric-OID validation, require explicit Generic identity, add the adapter's missing optical-power normalizer, and apply only configured RX/TX divisors to raw numeric values.
- [x] **Step 4: Re-run** the focused adapter tests. Expected: all existing profile and new session/OID/normalization tests pass.

### Task 3: Persist SNMPv3 credentials and expose Generic custom-OID settings

**Files:**
- Create: `database/migrations/2026_12_25_000001_add_snmp_v3_fields_to_network_inventory_devices.php`
- Modify: `app/Models/NetworkInventoryDevice.php`
- Modify: `routes/web.php` (only OLT create/update handlers)
- Modify: `resources/views/xlink/olt-form.blade.php`
- Create: `tests/Feature/OltSnmpConfigurationTest.php`

**Interfaces:**
- Dedicated columns: `snmp_v3_security_name`, `snmp_v3_security_level`, `snmp_v3_auth_protocol`, `snmp_v3_auth_passphrase`, `snmp_v3_privacy_protocol`, `snmp_v3_privacy_passphrase`, `snmp_v3_context_name`.
- `adapter_config['onu_oids']` stores the custom OIDs; `adapter_config['onu_power_divisors']` stores RX/TX divisors.

- [x] **Step 1: Write failing model/feature tests** proving v3 passphrases are encrypted in raw storage, decrypted by model accessors, omitted from edit-form values and preserved when blank. Test create/update OID merge preserves unrelated adapter_config keys and rejects invalid OIDs/security combinations.
- [x] **Step 2: Run** `php8.5 artisan test --filter=OltSnmpConfigurationTest`. Expected: failures because schema, model and form handling are missing.
- [x] **Step 3: Implement** guarded nullable-column migration; model fillable/accessors for both passphrases; create/update validation for v3 fields and nested OIDs/divisors; safe JSON merge; blank password inputs with saved-secret placeholders.
- [x] **Step 4: Re-run** the focused feature tests. Expected: all configuration, encryption, preservation and validation assertions pass.

### Task 4: Report Generic and SNMPv3 capability state accurately

**Files:**
- Modify: `app/Services/Olt/OltCapabilityRegistry.php`
- Modify: `tests/Unit/OltCapabilityRegistryTest.php`
- Modify: `app/Http/Controllers/OltDashboardController.php`
- Modify: `resources/views/xlink/olt-dashboard.blade.php`
- Modify: `tests/Feature/OltDashboardTest.php`

- [x] **Step 1: Write failing tests** proving v3 credentials count as configured standard SNMP without exposing secrets, and Generic ONU identity stays unconfigured until both explicit identity OIDs exist.
- [x] **Step 2: Run** `php8.5 artisan test --filter=OltCapabilityRegistryTest`. Expected: the new capability assertions fail.
- [x] **Step 3: Implement** only the capability checks/messages needed to recognize v3 configuration and complete Generic identity.
- [x] **Step 4: Re-run** the capability tests. Expected: all existing and new assertions pass.

### Task 5: Integrated verification and runtime readiness report

**Files:** Tests only; no further source changes unless a failing test demonstrates a scoped defect.

- [x] **Step 1: Run** focused unit and feature test files together under PHP 8.5. Result: 52 tests, 238 assertions, exit 0.
- [x] **Step 2: Run** the full suite with php8.5 artisan test; result: exit 0, 36 passed, 1 skipped, 609 warnings, 3040 assertions; no failures reported.
- [x] **Step 3: Run** Pint --test for new and style-clean changed PHP files; run PHP -l on every changed PHP file, including legacy routes/model whose formatting must be preserved; run php8.5 artisan view:cache and git diff --check.
- [x] **Step 4: Verify** the isolated worktree contains only this feature work and related tests/docs; confirm the original Development checkout was not edited.
- [x] **Step 5: Report** test evidence and PHP 8.5 SNMP-extension readiness separately. Hardware polling is not verified without the PHP SNMP extension and a real authorized OLT endpoint.

## Execution boundary

Do not commit, push, create a PR, merge, use Staging, migrate Production or deploy. Keep implementation changes local to this worktree until a separate release decision.

## Workspace readiness and verification results

- AIX provides PHP 8.5.13. Composer dependencies were installed from composer.lock; Vite assets were built and Blade views cached.
- AIX PHP 8.5.13 does not load the native SNMP extension. Injected-session unit/integration tests validate the client and adapter paths; live OLT polling is not verified.
- Focused OLT regression suite: OK (52 tests, 238 assertions).
- Full Development suite: exit 0, 36 passed, 1 skipped, 609 warnings, 3040 assertions; no failed-test summary was reported.
- Pint --test passed for 9 implementation/test PHP files. Legacy routes/web.php, NetworkInventoryDevice.php, and OltDashboardController.php were syntax-checked with PHP 8.5 but deliberately not reformatted by Pint because that would alter existing formatting/import layout outside the requested changes.
- php8.5 artisan view:cache, git diff --check, and PHP syntax checks for all changed PHP files passed.
- Original Development checkout was only inspected read-only and not edited.
