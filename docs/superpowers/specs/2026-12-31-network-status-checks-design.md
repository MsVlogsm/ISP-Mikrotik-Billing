# Network Status Checks — Design

**Date:** 2026-12-31  
**Repository:** MsVlogsm/ISP-Mikrotik-Billing  
**Scope:** Phase 1 — Status Checks and Incident Lifecycle foundation

## Intent

Add configurable HTTP/HTTPS, TCP, DNS, ICMP, SSL-expiry and SNMP health checks for approved network targets. Persist check results, open one incident after the configured failure threshold, and resolve that incident after a successful recovery. Keep all probes in background jobs; the Filament UI reads persisted state only.

## Existing system constraints

- Reuse network_inventory_devices, network_events, existing device health and alert delivery infrastructure.
- Do not introduce a duplicate incident table.
- Register a separate staff Filament panel under /network; never place these resources in app/Filament/Resources, which is already discovered by the customer PPP portal.
- Use the web guard and the existing Spatie web role/permission system.
- Staff panel access is restricted to Super Admin, Admin, and NOC in this first slice. Reseller/Lineman scoped read-only status views remain a follow-up because their POP/OLT zone assignment source must be confirmed before exposing any network inventory.
- Device probes are never executed during HTTP page rendering or inside a Livewire/Filament action request.
- No network configuration or mitigation action is part of this feature.
- Keep Asia/Dhaka as the scheduler display/dispatch timezone; persist timestamps using the application's UTC database convention.
- Preserve Laravel 13.46.0, Filament 5.12.4 and Livewire 4.4.14. Do not add Bootstrap or jQuery usage.

## Approaches considered

1. Extend the existing one-minute network inventory poller. This is smaller but conflates device reachability with service-specific HTTP/TCP/DNS/SSL/SNMP probes and cannot express multiple checks per device.
2. Add a separate status-check target/result subsystem and reuse network_events. This gives each target its own protocol, cadence, threshold and history while reusing the incident lifecycle. **Selected** because it separates responsibility without duplicating incident storage.
3. Adopt an external monitoring service. Rejected for this first-party panel because the required data scope, permissions and audit boundary must remain inside this application.

## Data model

### status_check_targets
- optional network_inventory_device_id
- name, check_type, target, optional port
- interval_seconds, timeout_ms, failure_threshold, ssl_warning_days
- is_enabled, is_public
- last_status, last_checked_at, last_success_at
- timestamps

Allowed check types: http, https, tcp, dns, icmp, ssl, snmp.

### status_check_results
- status_check_target_id
- checked_at, status, latency_ms
- optional HTTP code and SSL expiry days
- safe error_code and non-secret metadata
- timestamps

### network_events
Add nullable status_check_target_id with a foreign key. Reuse existing fingerprint, status, occurrences, first_seen_at, last_seen_at, resolved_at and resolved_by fields. Fingerprint format: status-check-target:{target-id}.

## Execution flow

1. Scheduler runs once per minute in Asia/Dhaka.
2. A dispatcher selects enabled targets whose configured interval has elapsed and queues one unique job per target.
3. A queued runner performs only the configured read-only probe, stores one result and updates target summary fields.
4. Consecutive failure threshold opens or updates the single matching network_events record.
5. A successful check resolves an existing open incident and stores its recovery timestamp.
6. Public status rendering reads only targets explicitly marked public and must never reveal private addresses, credentials or internal topology details.

Use a unique job plus an overlapping lock keyed by target ID. Polling failure must never trigger retries that cause an unbounded probe loop.

## Security

- Only authorized staff can create or edit targets.
- Validate target format by check type; reject embedded credentials and unsupported schemes.
- Do not persist SNMP communities, API secrets, arbitrary command output or full exception messages in result metadata.
- SNMP is read-only and queries a fixed system uptime OID.
- ICMP uses a process argument array; never interpolate a shell command string.
- Each target has a bounded timeout and poll interval.
- Reseller/Lineman visibility is not opened until zone/assignment scoping is implemented and tested.

## UI

- New Network panel: isolated resource discovery path, web guard, staff-only middleware.
- Status Checks resource: desktop table with type/status/target/interval/last check; deferred filters; row details and slide-over editor.
- Mobile: responsive Split::make([...])->from('md') cards and 44px minimum touch targets; no wide uncontained table.
- Actions enqueue checks; they never probe synchronously.

## Non-goals

- No public status-page route in this slice.
- No DDoS, flow ingestion, Cambium, traffic history, topology editing, Ubiquiti, Zabbix or device configuration changes.
- No production migration or deployment.

## Acceptance criteria

- Targets/results persist with useful composite indexes and foreign keys.
- Every supported type is validated and probe failures are represented safely.
- Failed checks open/update exactly one incident after threshold; recovery resolves it.
- Duplicate/overlapping jobs for one target are prevented.
- /network is isolated from /portal; non-staff users cannot enter it.
- Status actions are permission-checked server-side.
- Tests cover persistence, failure threshold, duplicate incident prevention, recovery, timeout/error handling and staff-panel isolation.
