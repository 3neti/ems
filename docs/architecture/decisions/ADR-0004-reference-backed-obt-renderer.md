# ADR-0004: Reference-Backed OBT Renderer Profile

Status: Accepted; implemented for the local Sinipian demo only

The isolated historical acceptance path can also submit this profile to the
standard EMS review workflow. The resolved historical contests must match the
pinned reference dataset exactly in order, labels, IDs, and limits. EMS then
checks all 254 widget bindings, the page assignments, and the exact reference
PDF hash before permitting a named demonstration approval. The existing live
workspace comparison remains preview-only; official eligibility, approval,
commissioning, and other jurisdictions are out of scope.

## Problem

EMS cannot select or generate the full Santa Teresita reference-backed face
through its current OBT workflow.

## Context

Re-extraction from the Santa Teresita source PDF exactly matches the research
dataset: nine contests and 254 choices with synthetic research codes. The
standalone runner generated two pages with 254 unchecked, mapped controls and
produced a byte-identical match to the mounted Sinipian reference derivative.

## Current Architecture

Named EMS generation validates mounted election inputs, accepts a structured
BDT, and requires an `obt-acroform-a4.v1` mapping. ADR-0003 permits palette-only
variants of the bundled structured design. The separate reference renderer
uses `programmable-reference-bdt.v1`, a pinned PDF template, and a different
candidate placement and mapping contract.

## Proposed Change

Add a registered reference-backed renderer profile in ballot-pdf and dispatch
through the existing EMS generation action. Pin the source PDF, design
manifest, template bytes, reference-derived labels and selection limits, and
POP-derived Sinipian context. Keep the profile demonstration-only initially
and verify per-contest membership, field identity, and count before publishing
the preview. Preserve the structured profile and legacy bundle validation.

## Alternatives Considered

- Mount the generated PDF as another reference: useful for inspection, but
  does not prove EMS generation.
- Supply the full dataset to the structured renderer: produces a populated
  ballot, but not the two-page reference layout.
- Relax existing validators to accept either format blindly: loses profile
  and mapping verification.

## Consequences

Requires a persistent profile identity and renderer-specific validation,
packaged dependencies, and separate fixtures from the authority-backed inputs.
Acceptance must compare both rendered pages and verify that the original
approved OBT, its mapping, and its approval remain unchanged.

## Recommendation

Keep this profile isolated from the approved OBT pipeline. EMS dispatches the
registered choice to the packaged scenario runner and serves only completed
outputs matching the pinned reference. Do not replace the mounted electoral
inputs or broaden this reference-derived profile to production use.
