# Network Status Checks Implementation Plan

> For agentic workers: Native inline execution in the current session. Steps use checkbox syntax for tracking.

**Goal:** Deliver the first reusable Phase 1 network operations slice: configurable status targets, background probes, incident open/recovery lifecycle, and an isolated staff Filament resource.

**Architecture:** Add target/result tables and Eloquent models, then a protocol-specific read-only probe service and a unique queued job. Reuse network_events for incidents. Register a separate staff Filament panel under /network with its own resource discovery path so the customer PPP portal cannot discover NOC resources.

**Tech Stack:** Laravel Framework 13.46.0, Filament 5.12.4, Livewire 4.4.14, Spatie Permission 6.x, PHPUnit 12, MySQL production / SQLite feature tests.

**Spec:** docs/superpowers/specs/2026-12-31-network-status-checks-design.md

## Global Constraints

- Keep Laravel 13.46.0, Filament 5.12.4 and Livewire 4.4.14.
- No Bootstrap 5 or jQuery usage in new Network UI.
- Use Filament Schemas, Filament Actions, recordActions(), toolbarActions(), Split::make()->from('md') and deferFilters().
- Reuse network_events; do not create a duplicate incidents table.
- All probes run in queued jobs, never in UI requests.
- No production changes, network configuration writes, live mitigation, Ubiquiti or Zabbix feature work.
- Credentials and raw exception messages must not be persisted in status result metadata.
- Staff panel uses web guard and isolated resource/page discovery; the existing PPP portal must remain customer-only.
- Reseller/Lineman scoped panel access is deferred until real zone/assignment mapping is verified; do not broaden access speculatively.

## Review Focus

- Invalid URL/host/port, embedded credentials, malformed DNS names, and unsupported protocols.
- Probe timeout, DNS failure, unreachable TCP endpoint, expired SSL certificate, missing SNMP extension.
- Concurrent dispatcher/job executions and duplicate incident races.
- Repeated failures and successful recovery with an already-open incident.
- Customer PPP portal must not discover or expose NOC resources; non-staff web users must be denied /network.

---

### Task 1: Status target and result persistence

**Files:**
- Create: database/migrations/2026_12_31_000001_create_status_check_targets_table.php
- Create: database/migrations/2026_12_31_000002_create_status_check_results_table.php
- Create: database/migrations/2026_12_31_000003_add_status_check_target_to_network_events.php
- Create: app/Models/StatusCheckTarget.php
- Create: app/Models/StatusCheckResult.php
- Modify: app/Models/NetworkEvent.php
- Modify: app/Models/NetworkInventoryDevice.php
- Test: tests/Feature/Network/StatusCheckPersistenceTest.php

**Interfaces:**
- Produces StatusCheckTarget::results(): HasMany, StatusCheckTarget::device(): BelongsTo, StatusCheckTarget::networkEvents(): HasMany, StatusCheckResult::target(): BelongsTo, and NetworkEvent::statusCheckTarget(): BelongsTo.

- [x] Write the failing persistence/relationship/migration test.
- [x] Run the targeted PHPUnit test and verify it fails because the schema/models are missing (CI RED: 706 tests, 1 expected failure at line 18).
- [ ] Add only the three migrations and model relationships required by the test.
- [ ] Run the targeted test and then the complete Feature suite.
- [ ] Commit: feat(network): add status check target and result storage.

### Task 2: Read-only probe and incident lifecycle

**Files:**
- Create: app/Services/Network/StatusCheckRunner.php
- Create: app/Services/Network/StatusCheckIncidentManager.php
- Create: app/Jobs/RunStatusCheckJob.php
- Test: tests/Feature/Network/StatusCheckRunnerTest.php
- Test: tests/Feature/Network/StatusCheckIncidentLifecycleTest.php

**Interfaces:**
- StatusCheckRunner::run(StatusCheckTarget $target): array returns a sanitized status payload: status, latency_ms, http_status, ssl_days_remaining, error_code, metadata.
- StatusCheckIncidentManager::record(StatusCheckTarget $target, array $result): StatusCheckResult.
- RunStatusCheckJob accepts one target ID, is unique per target, and uses a target-scoped overlapping lock.

- [x] Write RED tests for per-type result handling, sanitization, timeout and threshold.
- [x] Verify RED (CI run #1126: 713 tests, 7 expected errors for the missing runner/incident services).
- [ ] Implement protocol adapters with bounded timeouts and no arbitrary shell execution.
- [ ] Write RED/GREEN tests for one incident across repeated failures and automatic recovery.
- [ ] Run targeted tests and complete Feature suite.
- [ ] Commit: feat(network): add queued status checks and incident recovery.

### Task 3: Due-target dispatcher and scheduler

**Files:**
- Create: app/Console/Commands/DispatchDueStatusChecks.php
- Modify: routes/console.php
- Test: tests/Feature/Network/DispatchDueStatusChecksTest.php

**Interfaces:**
- Artisan signature: network:dispatch-due-status-checks.
- Select only enabled targets whose interval has elapsed.
- Dispatch one job per due target to the configured default queue so existing workers consume the jobs; do not run probes inside the command.
- Add one-minute schedule using Asia/Dhaka, onOneServer() and withoutOverlapping().

- [ ] Write RED tests for due/not-due/disabled targets and queue dispatch.
- [ ] Verify RED.
- [ ] Implement the dispatcher and scheduler registration.
- [ ] Verify scheduler entry and targeted tests, then run the Feature suite.
- [ ] Commit: feat(network): dispatch due status checks on schedule.

### Task 4: Isolated staff Network panel and Status Checks resource

**Files:**
- Create: app/Providers/Filament/NetworkPanelProvider.php
- Create: app/Http/Middleware/EnsureNetworkPanelAccess.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/StatusCheckTargetResource.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/Pages/ListStatusCheckTargets.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/Pages/CreateStatusCheckTarget.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/Pages/EditStatusCheckTarget.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/Schemas/StatusCheckTargetForm.php
- Create: app/Filament/Network/Resources/StatusCheckTargets/Tables/StatusCheckTargetsTable.php
- Create: database/migrations/2026_12_31_000004_add_network_status_permissions.php
- Modify: bootstrap/providers.php
- Modify: app/Models/User.php only if required for panel access integration.
- Test: tests/Feature/Network/NetworkPanelAccessTest.php

**Interfaces:**
- Panel ID network, path /network, guard web.
- Staff roles Super Admin, Admin, NOC can access the panel.
- Resource lives only in app/Filament/Network/Resources; no NOC resource is added to the PPP portal discovery tree.
- network.status.view, network.status.manage, network.status.check permissions.

- [ ] Write RED tests for staff allowlist, customer PPP separation and resource permission enforcement.
- [ ] Verify RED.
- [ ] Add isolated panel provider, middleware, permission migration and the responsive resource.
- [ ] Verify panel routes, permission boundaries and targeted tests; then run complete Feature suite.
- [ ] Commit: feat(network): add staff status checks panel.

## Closing verification

- Run targeted Network tests and full php artisan test.
- Run php artisan route:list --path=network.
- Run php artisan schedule:list and confirm one-minute dispatcher is registered in Asia/Dhaka.
- Run composer validate --no-check-publish.
- Inspect the final diff; ensure no unrelated files changed and no production deploy or migration was run.
