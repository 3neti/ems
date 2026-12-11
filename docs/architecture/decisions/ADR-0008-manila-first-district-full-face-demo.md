# ADR-0008: Manila First District Full-Face Demo

Status: Accepted

## Problem

The named EMS full-face approval path cannot compile a Manila demo. It
accepts only the two Santa Teresita cases and validates their contest layout
and 254-control mapping. Manila has different contests and 269 controls.

## Context

The existing BDT scenario produced `MANILA-1ST-DISTRICT-39010001` with the
same full-face BDT v1.0.0. Its six contests are Senator (12), House (1),
Mayor (1), Vice-Mayor (1), Sangguniang Panlungsod (6), and Party List (1).
It has no Governor, Vice-Governor, or Sangguniang Panlalawigan contest.
The mounted 2025 POP snapshot, worksheet row 8284, agrees with the reference
mapping on cluster 39010001 membership: 0001A, 0001B, 0002A, 0002B, and
0003A. This agreement is not independent electoral approval.

## Current Architecture

ADR-0004, ADR-0005, and ADR-0007 scope full-face approval to named demo
revisions with pinned inputs. The renderer and approval verifier hard-code
Santa Teresita contest identifiers, positions, and count.

## Proposed Change

Add Manila First District as one explicitly registered demonstration case.
Reuse the immutable BDT. Pin the Manila contest style, cluster assignment,
candidate and rule inputs, reference PDF, and mapping to a separate named
demo revision. Validate the case's exact contest order, labels, codes,
limits, and widget pages against its pinned mapping. Do not infer province
or district membership from labels or reuse Santa Teresita inputs.

Verify both preview pages and all five persisted packages against the
new cluster, approval, PDF, and mapping. Add wrong-case and mixed-artifact
rejection checks. Keep both existing demo cases and their artifacts unchanged.

## Alternatives Considered

- Leave Manila in the standalone scenario runner. This proves rendering but
  does not prove named review or precinct-package binding.
- Enable arbitrary geographic cases. Rejected until each case has scoped
  assignments, references, and negative tests.

## Consequences

The demo can show one design producing two different jurisdictional contest
sets. It neither certifies historical eligibility nor commissions devices.
Existing Sinipian and Antipolo bundles and the verified replay remain intact.

## Recommendation

Use the single Manila demo extension. Preserve all
prior approvals and do not weaken their renderer or package-binding checks.
