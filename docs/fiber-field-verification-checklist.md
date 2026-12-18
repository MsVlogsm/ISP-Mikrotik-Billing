# Physical Fiber Field Verification Checklist

This checklist records measured field connections before they are published
in Network Topology. Do not infer a cable route, splice, splitter port, ONU
assignment, or GPS point from a customer address or logical topology.

## Required field evidence

1. **OLT / PON:** select the exact inventory OLT, slot, PON port, and the
   physical feeder cable connected to that port. Record the visible port label
   or field note.
2. **Cable segment:** record the installed cable ID, route name, start/end
   locations, core count, colour standard, and measured route length when known.
3. **Splice closure:** record closure ID, tray reference, and both cable IDs
   with exact source and target core numbers. Confirm neither core is already
   assigned to another splice.
4. **Splitter:** record splitter ID, physical location, ratio, input cable/core,
   input port, and each used output port. Link each output to the actual next
   splitter or drop cable/core.
5. **Customer drop:** record the customer ID, exact splitter output, ONU MAC
   or serial, and matching ONU inventory record when available.
6. **GPS:** record actual surveyed latitude/longitude for the customer/drop
   location and its field note. Do not derive coordinates from a postal
   address or map estimate.
7. **Verification:** the operator must verify each dependent physical record
   in sequence. Keep any uncertain or incomplete record Pending verification.

## Publication order

Verify the feeder cable before its OLT/PON link; both cables before a splice;
the input cable before a splitter; the splitter and output mapping before a
customer mapping; and the customer location before the final ONU/customer
mapping. Publish only verified nodes and links.

## Current audit boundary

The Development source contains the manual entry, audit, dependency checks,
and verified-only trace/publish workflow. No real field survey records or
field-confirmed GPS coordinates were present in the clean Development checkout
used for the 2026-12-18 source audit. The physical network cannot be marked
complete until operators enter and verify those actual field connections.