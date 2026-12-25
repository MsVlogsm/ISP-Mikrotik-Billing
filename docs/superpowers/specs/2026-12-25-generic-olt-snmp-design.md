# Generic OLT SNMP Support Design

**Status:** Approved by the user on 2026-12-25.

## Goal

Extend X-Link's existing multi-vendor OLT adapter to support configurable Generic ONU discovery and optical RX/TX readings, plus complete read-only SNMP v1/v2c/v3 access to standard system and IF-MIB objects.

## Chosen architecture

Extend `App\\Services\\Olt\\Adapters\\MultiVendorSnmpReadOnlyAdapter`; do not add a competing Generic adapter. Introduce a small read-only session client around PHP's `SNMP` class so one session handles GET and WALK operations consistently for v1, v2c and v3. Keep the existing OLT adapter manager and `OltLiveMetricsService` data contract intact.

Generic vendor/private MIB data is never guessed. ONU discovery uses only administrator-supplied numeric OIDs. A Generic ONU row is eligible for mapping only when both its configured ONU ID and PON-port columns yield explicit values; missing or ambiguous identity remains unmapped. RX/TX values use explicit per-metric divisors (default 1) and the adapter's normalized dBm output.

## Configuration and credential handling

- Reuse the existing `snmp_version`, `snmp_port`, and encrypted `snmp_community` fields for v1/v2c.
- Add dedicated SNMPv3 security name, security level, authentication protocol/passphrase, privacy protocol/passphrase and optional context-name fields.
- Encrypt SNMPv3 authentication and privacy passphrases using the model's established encrypted-credential accessor pattern. Never prefill saved secrets in edit forms; blank means preserve existing value.
- Add form inputs for custom ONU OIDs: `onu_id`, `pon_port`, `status`, `onu_mac`, `onu_serial`, `onu_model`, `rx_power`, `tx_power`, and `distance`. Add RX/TX divisor settings.
- Merge these values into existing `adapter_config` JSON without dropping unrelated settings such as SFP DDM, hardware OIDs, timeout values or bridge configuration.
- Validate every configured OID as a numeric dotted OID on the server. Validate SNMPv3 security-level credential requirements.

## Read-only and compatibility rules

- Expose only GET and WALK through the new client. Do not add SET, write or provisioning behavior.
- Retain current exact-model/private-MIB profile safeguards and all existing read-only adapter result keys.
- Use standard IF-MIB interface columns already consumed by live metrics; use 64-bit high-capacity counters when available and 32-bit counters as fallback.
- Preserve interface/ONU metric snapshot persistence and existing dashboard consumers.
- Keep vendor-private OIDs disabled unless an existing exact-model profile is verified or an administrator explicitly supplies the OID.
- Add the missing Generic adapter optical-power normalizer so configured RX/TX columns produce valid normalized telemetry.

## Scope boundary

Development repository only. Do not use Staging or Production, do not run Production migrations, and do not deploy. Do not commit, push, open a PR or merge without separate explicit approval. Do not modify the unrelated dirty checkout; use the approved isolated worktree.
