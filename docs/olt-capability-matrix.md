# OLT Vendor / Model / Firmware Capability Matrix

The dashboard matrix describes the capability evidence available for one OLT
from its inventory record and latest stored read-only observations.

## Status semantics

- **Verified live** — the exact device/model/firmware profile is identified or
  a recent read-only poll returned the corresponding data.
- **Configured** — required per-device OID or transport settings exist, but
  the latest poll has not returned a usable measurement.
- **Family profile** — an X-Link adapter entry exists for the vendor family,
  but that does not certify every model or firmware in that family.
- **Model MIB required** — no verified profile exists for the exact model;
  unknown private OIDs are not attempted.
- **Not configured / Not verified / Disabled** — the corresponding capability
  has no active configuration, no successful observation, or is deliberately
  not part of the collector.

## Known exact live profile

The currently recorded production VSOL OLT is inventory model
V1601E04-DP, firmware V1.0.2R; its SNMP profile uses the
V-Solution V1600D4 live sysDescr identity / authInfoTable mapping.
The read-only Bridge FDB collector has returned non-empty dot1q snapshots.
The capability matrix uses the firmware/model combination, latest stored FDB
snapshot, latest standard IF-MIB snapshot, ONU optical sample count and SFP DDM
records to mark capabilities as verified.

## Other vendor families

The existing adapter catalogue contains family-level entries for BDCOM,
Huawei, C-Data, HSGQ, PHOTON, ZTE, FiberHome and Nokia. Those entries do not
constitute universal model/firmware certification. Exact vendor MIB support
must be tied to a precise model and firmware and validated with read-only walks.
Vendor/model names present in the supplied APK are discovery leads, not proof
that a specific private OID works on an X-Link device.

## DDM and chassis telemetry

SFP DDM OIDs must be explicitly configured under adapter_config.sfp_ddm_oids
and must match the installed transceiver and firmware. Missing values stay
null. A standard ENTITY-SENSOR / ENTITY-MIB walk returning no rows does not
prove that every private vendor DDM MIB is unsupported.

CPU, memory and chassis temperature OIDs likewise require an exact model MIB.
A vendor-family name alone is not sufficient to query guessed private OIDs.

## Transport safety

The matrix marks SSH CLI fallback as configured only when SSH is explicitly
enabled and credentials are present. The P1 CLI collector uses its fixed
read-only command allowlist; it does not use default passwords, Telnet,
enable, configuration mode or write commands. A RouterOS SNMP proxy is
reported as configured only when an explicit proxy router ID is saved.


## Source and field-validation audit — 2026-12-18

This is a source-code capability inventory, not a claim that every listed
vendor has passed a live-device test. Private enterprise OIDs must be checked
against the exact hardware model and firmware before they are enabled.

| Vendor family | Current source profile | Private ONU MIB gate | Evidence status |
| --- | --- | --- | --- |
| VSOL | Exact V1601E04-DP / V1600D4 profile | V1.0.2R only for the validated authInfoTable profile | Existing live read-only evidence covers the V-SOL EPON profile, Bridge FDB, and realtime MAC/ONU correlation; this does not certify other firmware. |
| BDCOM | P3616-2TE EPON profile | Exact P3616-2TE model only | Source profile and regression tests exist; this audit does not establish a fresh live BDCOM hardware validation. |
| Huawei | Family entry | Private ONU OIDs disabled until an exact model profile is verified | Standard system/IF-MIB only until field verification. |
| C-DATA | Family entry | Private ONU OIDs disabled until an exact model profile is verified | Standard system/IF-MIB only until field verification. |
| ZTE | ZXA10 family entry | Private ONU OIDs disabled until an exact model profile is verified | Standard system/IF-MIB only until field verification. |
| HSGQ / PHOTON | Family placeholders | No embedded private ONU OIDs; explicit model-specific configuration is required | Not live-validated in the available evidence. |
| FiberHome / Nokia | Family placeholders | No embedded private ONU OIDs in the current adapter | Not live-validated in the available evidence. |
| PYHOME | Standard SNMP / IF-MIB profile | Private ONU OIDs remain disabled until exact model/firmware MIB is verified | Standard identity/interface polling is source-supported; private ONU MIB is not live-validated. |

The source-level vendor test suite verifies profile gating and prevents private
OIDs from being selected solely from a vendor-family name. It does not replace
live SNMP walk evidence from each exact model and firmware.

## VSOL dynamic MAC table lookup

The active realtime discovery path uses VsolSshOpmCollector::collect() and its
read-only show mac address-table parser. CustomerOnuRealtimeSyncService
consumes the resulting client_macs rows and associates a unique matching
online ONU only when the corresponding optical values are numeric. The
separately proposed VsolCliProvisioningService::readOnlyMacTable() entry point
from PR #93 is not used by the active consumer and would duplicate that
collector. Parser regression tests cover dotted, colon, and hyphen MAC
notation, and reject static entries, non-EPON interfaces, and malformed rows.

## Alert transport and hardware validation

OLT live telemetry alerts consume the existing persisted read-only metrics
snapshots. This validates a polling-based incident lifecycle; it does not
establish SNMP trap receiver coverage or live trap/MIB mapping. A real trap
capture, exact vendor/model/firmware identification, and device-side read-only
test are still required before trap support can be marked live.

No vendor beyond the specifically recorded live profile should be labelled
live-verified without a current device sample. Missing CPU, memory, thermal,
SFP DDM, or ONU optical values remain unknown rather than being inferred.