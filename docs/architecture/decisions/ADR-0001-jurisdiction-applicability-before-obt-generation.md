# ADR-0001: Jurisdiction Applicability Before OBT Generation

Status: Accepted for the R&D prerequisite on 2026-11-15 by user instruction.
This does not approve official electoral source data.
Date: 2026-11-14.
Affected slice: Jurisdiction-specific ballot styles and actual OBT generation.

## Problem

The agreed next slice must determine the correct national, legislative-district
and local contests for a selected precinct cluster. The current package
contracts cannot express the authoritative relationship needed to do this.

Implementing that relationship as EMS-specific hard-coded logic would bypass
the documented package ownership of topology and election applicability.
A general PDF renderer alone would not satisfy this slice.

## Context

Inspection of installed package code and the corresponding checkouts found:

- POP LocalityDto contains name, type and barangays. BarangayDto contains name
  and clusters. Neither provides an election-specific district assignment.
- ElectionRules owns unique contest codes. ContestRule contains candidate codes,
  selection limits, order and a scope string, but no jurisdiction applicability
  relation. Its README explicitly defers jurisdiction applicability rules.
- Candidate records have optional districtCode and localityCode. These describe
  candidates; they do not establish which district a precinct belongs to.
- POP ResolveBallotStyle binds a supplied style ID and an existing OBT hash.
  It does not resolve the applicable contest/candidate composition.
- EMS VerifyElectionInputs currently requires an OBT manifest even before
  providing its combined verified-input result.
- ballot-pdf's generate-manila-obt.mjs is a fixed-coordinate overlay on an
  existing published PDF. It is useful reference tooling, not a reusable
  arbitrary-style OBT generator.
- PdfMaterializer in ballot-pdf materializes finalized ballot payloads and QR
  scans. It is not a pre-election OBT-generation contract.

These are implementation/contract gaps, not evidence that the chosen architecture
is unworkable. The decision concerns how to close them without shifting domain
ownership or pretending a demonstration assignment is an official source.

## Current Architecture

The documented pipeline is:

    static source snapshots
      -> package-owned registries and election rules
      -> ballot-style resolution
      -> OBT generation
      -> review/approval
      -> prepared or commissioned precinct package

POP owns topology; election-rules owns applicability and limits; candidate-registry
owns candidate identity and membership. EMS composes these capabilities.

The EMS compass calls for reusable ballot-PDF generation capabilities, but the
current package exposes finalization and fixture tooling rather than a reusable
OBT generator. Generator ownership and the integration contract must be explicit
before treating that fixture script as a production dependency.

## Proposed Change

Keep all existing domain boundaries and packages. Add the missing contracts
before resuming the full OBT slice:

1. Introduce an explicit election-scoped jurisdiction assignment contract,
   linked to an approved POP snapshot and unambiguous cluster identities.
   Keep topology lookup in POP. Keep electoral applicability in election-rules.
   The assignment must carry provenance, version, status and a canonical hash.
   Do not infer legislative districts from city names or candidate records.
2. Extend election-rules to express applicable contest instances and their
   jurisdictions. Distinguish an office (for example, mayor) from its jurisdiction-
   specific contest instance so two localities cannot be conflated.
   Preserve compatibility with the existing bounded v1 rules where possible.
3. Resolve content using the approved assignment, rules and candidate registry.
   Reject missing/ambiguous assignments, unknown candidates, incompatible offices
   and ineligible candidates. Preserve explicit source ballot ordering.
4. Separate source-input verification from verification of an already generated
   OBT. Generation must not depend on a placeholder OBT hash. Package assembly
   must require and verify the real generated PDF and mapping hashes.
5. Define a narrow reusable OBT-rendering contract accepting resolved content and
   a versioned rendering profile, returning PDF bytes, field/candidate mapping and
   conformance evidence. Keep content decisions in EMS's resolver and electoral
   packages; rendering must not derive jurisdiction or candidate eligibility.
   Do not repurpose the finalized-ballot PdfMaterializer contract.
6. Begin with a fully labeled synthetic bounded-jurisdiction fixture, including
   national, district and local contests. Production data requires a reviewed
   assignment source. Never label synthetic review as COMELEC approval.

Exact DTO/schema changes require a follow-up implementation plan and compatibility
tests. This ADR does not approve a production schema or change existing artifacts.

## Alternatives Considered

### Hard-code a Manila or Santa Teresita assignment in EMS

Fast, but makes EMS the hidden authority for district/contest applicability and
does not generalize to districts crossing or subdividing localities. Rejected.

### Infer applicability from candidate district/locality fields

Candidate metadata alone cannot establish precinct membership or prove a complete
candidate list. Missing or inconsistent fields would silently omit candidates.
Rejected.

### Overlay the published COMELEC ballot using the existing script

Useful as a golden comparison fixture. Does not establish the required
source-registry-to-generated-OBT workflow. Rejected as the primary implementation.

### Generate a national-only demonstration immediately

Technically possible, but does not satisfy the requested jurisdiction-specific
slice. Could be a separate explicitly narrowed slice, not a substitute reported
as completed work.

### Extend existing package contracts before generation

Adds a prerequisite but preserves ownership, provenance and fail-closed behavior.
Recommended.

## Consequences

- This iteration does not generate an OBT or change executable application code.
- Existing prepared-package compilation remains available with its documented
  demonstration limitations.
- The next work requires changes and tests across election-rules, POP integration
  and EMS; candidate-registry compatibility must remain covered.
- A source-backed jurisdiction assignment dataset must be provided or reviewed
  before any real electoral-completeness claim.
- No new package, database source of truth, custody model or voting lifecycle
  change is proposed.

## Recommendation

Agree on the explicit assignment/applicability contract and the renderer boundary,
then implement the prerequisite package slice with synthetic fixtures and
cross-package tests. Resume the bounded OBT workflow afterward.

Acceptance tests for the prerequisite must include: same office in two localities,
a city split across districts, a district spanning localities, national-only
voting, ambiguous/missing assignments, incompatible candidates, deterministic
hashes, and source/version changes invalidating dependent outputs.

The prerequisite contracts, CLI integration and reference renderer are implemented.
The parent operator-facing OBT slice is not complete. See
../../JURISDICTION_OBT_PREREQUISITE.md for implemented scope and remaining work.
