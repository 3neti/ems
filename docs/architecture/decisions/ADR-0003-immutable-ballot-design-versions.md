# ADR-0003: Immutable Ballot Design Versions

Status: Accepted and implemented for the bounded palette slice

## Problem

The named workspace can explicitly select a BDT, but it cannot author a new
usable version. Both the PHP template loader and the Node renderer reject any
definition that differs from the bundled Santa Teresita v1.0.0.

## Context

Operators need bounded edits that create a new version. Existing OBT PDFs,
mappings, review fingerprints, approvals, and precinct packages must not change.

## Current Architecture

EMS owns operator permissions and MySQL authoring state. Ballot PDF owns the
template contract and rendering. Released OBT bundles preserve the exact design
definition and its identity alongside the rendered artifacts.

## Proposed Change

Define a shared, versioned validation contract for derived structured designs.
Start with contest-heading background color only, expressed as an allowlisted
palette value. Keep geometry, contest data, selection behavior and reserved
regions fixed. EMS should reserve a unique version in MySQL and append the
canonical definition, hash, parent hash, and author in one transaction.

Rendering must use the exact selected definition. Review must verify the pinned
definition and artifact hashes without substituting the latest design. Keep
existing bundled v1.0.0 and legacy verification behavior compatible. New design
versions do not confer OBT approval.

## Alternatives Considered

- Register each design by deploying code: preserves current enforcement but
  does not support operator editing.
- Accept arbitrary JSON in the renderer: broadens the trusted input surface
  and removes the bounded-edit guarantee.

## Consequences

This needs coordinated package and EMS changes, with shared cross-runtime
fixtures for valid and invalid versions. Test duplicate version allocation,
authorization, rendering and review of the new version, and byte-for-byte
preservation and continued verification of pre-existing bundles.

## Recommendation

Keep the initial editor restricted to an allowlisted contest-heading background.
Authenticated browser acceptance confirmed that the selector is required before
generation. The EMS feature test covers new-version authoring, generation, and
continued verification of the original approved bundle.
