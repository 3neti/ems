# EMS Implementation Compass

Agreed direction: 2026-11-14.

## Purpose

The Official Ballot Template (OBT) is a primary EMS deliverable. The EMS also
produces the commissioned configuration defining which ballot each device may
use, who may operate it, and how its outputs are verified and delivered.

```text
Election data
  -> ballot-style resolution
  -> reviewed and approved OBT
  -> commissioned precinct package
  -> ACM
```

The OBT defines the ballot. The precinct package binds it to its authorized
election context. The ACM uses these resources to prepare and finalize
individual ballots under the agreed ballot lifecycle.

An OBT is not necessarily unique to a cluster. Clusters can share one when
their contests, candidates, language, and layout are identical. Precinct-specific
assignments and configuration remain distinct.

## High-Level Actions

| Action | Responsibility | Main output |
|---|---|---|
| 1. Define the election | Set identity, title, date, languages, and applicable rules. | Election definition |
| 2. Organize voting jurisdictions | Establish geography, districts, precinct clusters, polling places, and voter totals. | Validated precinct and jurisdiction registry |
| 3. Register contests and candidates | Define offices, seats, selection limits, eligible candidates, names, and order. | Contest and candidate registries |
| 4. Resolve ballot styles | Determine exactly which contests and candidates apply to each voting jurisdiction. | Ballot-style definitions and precinct assignments |
| 5. Design and generate OBTs | Produce layout, interactive fields, candidate-code mappings, language labels, and security elements. | OBTs, mapping registries, and hashes |
| 6. Review and approve | Preview, check completeness and consistency, correct errors, and record authorized approval. | Approved, versioned election assets |
| 7. Manage ballot production | Configure serial allocations, quantities, FTS ballots, replacements, and reprints for the chosen pathway. | Production instructions and accountability records |
| 8. Configure devices and operators | Assign devices, personnel, roles, certificates, trust anchors, and operational settings. | ACM, DRE, and CCS configurations |
| 9. Configure reports and destinations | Define report templates, recipients, and contest-specific delivery and canvassing relationships. | Report templates and routing configuration |
| 10. Commission and export | Assemble, sign, encrypt, and verify approved resources for offline deployment. | Commissioned election packages |
| 11. Manage changes | Version amendments, identify affected artifacts, regenerate them, and supersede obsolete versions. | Traceable replacement releases |
| 12. Account and audit | Track approvals, generation, media programming, exports, backups, and operator activity. | Audit evidence and production reports |

## Ownership

- `project-of-precincts`: precinct topology, cluster membership, polling places,
  source provenance, and POP snapshot contracts.
- `election-rules`: contest rules, limits, and eligibility/scope contracts.
- `candidate-registry`: candidate identity, codes, status, and contest membership.
- `philippine-reference-data`: reusable geographic reference data.
- `ballot-pdf`: reusable ballot document generation and verification capabilities
  consumed through its OBT rendering contract; now an EMS dependency.
- EMS: orchestration, operator workflows, review/approval, production runs,
  commissioning, and distribution. Compose package behavior rather than copying it.

Routing rules must be backed by election-specific authority. Geographic hierarchy
alone does not establish delivery destinations or canvassing jurisdiction.

## Current Baseline

ADR-0004 adds a Sinipian full-face demo and synchronized reference comparison.
Both pages passed Safari verification. An isolated named revision generated
the same full-face PDF, verified 254 controls across nine contests, recorded
`approved_demo`, and bound 0066A, 0067A and 0068A to that exact PDF.
ADR-0005 adds revision-scoped historical inputs and exposes full-face review
for revisions using the registered Sinipian set. The isolated full-face
approval and package run passed with scoped inputs. Next: authenticated
browser acceptance of the live named workflow. Independently reviewed
electoral inputs remain a separate acceptance gate.

The Sinipian rehearsal passed the viewer-marked ballot, 10-voter FTS, and
565-voter digital scan and signed return checks. Signed-in Chrome acceptance
of the EMS read-only replay passed. Separately, the interactive one-ballot
exercise passed through BEI attestation, simulated CCS read-back, and
post-handoff reconciliation. The portable evidence ZIP was verified outside
EMS. The retention offer is preview-only; no cleanup, new full-turnout run,
physical paper read-back, or live CCS transmission was performed.

ADR-0007 adds Antipolo as a second scoped Santa Teresita demonstration.
Named-workspace preview, demo approval and package binding passed for cluster
10270003 using the same full-face BDT. This does not satisfy the independent
electoral review gate.

ADR-0008 adds Manila First District as a third scoped demo. The same full-face
BDT generated six Manila contests and 269 controls; all five prepared packages
were verified against the demo-approved OBT and mapping for cluster 39010001.

Next: resume the main EMS track with one bounded jurisdiction using
independently reviewed electoral inputs. Verify the named workspace path
from OBT preview and approval to precinct packages bound to the approved
PDF and mapping. Signed export and independent offline ACM verification
follow that acceptance gate.

2026-11-17: extracted structured BDT `santa-teresita-a4` v1.0.0 into ballot-pdf.
Existing EMS generation actions now apply the versioned design and bind its hash
in new OBT review bundles. Names are fixed; candidate controls remain interactive.
The named workspace requires explicit selection of a bundled design version
before OBT generation. Administrators can save palette-only edits as new
versions under ADR-0003 without changing earlier OBTs. Administrator browser
acceptance passed. PDF/raster-backed
authoring remains deferred. No official approval is
implied by the prototype BDT version.

Architecture direction accepted 2026-11-15: MySQL-backed EMS authoring/workflow
state with immutable released artifacts, plus a utilitarian SCADA-inspired
operator workspace. The first bounded named-account, SQL revision/source-import,
validation and OBT-review workflow is implemented and tested against MySQL.
Local MySQL/named-access activation is complete; private administrator setup and
authenticated visual acceptance are pending. See
[ADR-0002](architecture/decisions/ADR-0002-relational-authoring-and-immutable-releases.md),
[Data Model](EMS_DATA_MODEL.md) and [Operator Workspace](EMS_OPERATOR_WORKSPACE.md).
Administrator provisioning and authenticated browser testing are complete.
Demonstration browser acceptance now includes visible locally rendered PDF preview
and successful approved-OBT cluster compilation. Linear POP traversal removed the
observed compilation 504. PDF.js replaces the blank native embedded viewer.
Next: expand acceptance to genuinely reviewed electoral inputs, then
repeat end-to-end visual acceptance and implement explicit recovery
inspection before wider rollout. Provision reviewed real electoral data before
production acceptance. PostgreSQL/Oracle remain
potential future backends, not qualified implementations.

Implemented as a prototype:

- Mounted POP/rules/candidate/OBT-manifest input checks.
- Approved POP snapshot consumption and rules/candidate compatibility checks.
- Unique cluster selection with individual established-precinct package outputs.
- Deterministic package identities and repeated-compilation reuse.
- Precinct summary, source evidence, geographic hierarchy, and a limited 2025
  Santa Teresita canvassing reference display.
- Operator gate, CLI operations, and a thin Vue compilation interface.

Not yet production-complete:

- The current mounted rules and candidates are synthetic; OBT hash is a placeholder.
- Legacy placeholder manifest checks do not verify an OBT file. The new approved
  review-bundle path verifies actual PDF, mapping, source and approval hashes.
- Ballot-style resolution does not yet generate the correct jurisdiction-specific
  contest/candidate composition across the country.
- Complete signed/encrypted deployment bundles, operational routing, personnel
  provisioning, approval controls, and comprehensive EMS audit are not implemented.
- Full national POP hydration currently requires a larger memory allowance.
- Existing test results demonstrate prototype behavior, not TOR compliance.

## Next Scaffold: Ballot Style and OBT Production

Current status (2026-11-15): ADR prerequisite and local operator OBT review flow
implemented. Reviewed-source mounts, PDF preview, immutable local approval and
approved PDF/mapping package binding are tested with synthetic inputs. See
[ADR-0001](architecture/decisions/ADR-0001-jurisdiction-applicability-before-obt-generation.md).
Next: provision genuinely reviewed bounded-jurisdiction inputs and real candidate
and rule records, complete operator visual acceptance, then signed export and
offline verification. No official source has been approved by this implementation.
See [OBT review workflow](OBT_REVIEW_WORKFLOW.md). The sequence below still requires
real electoral-data acceptance before it is a production capability.

The twelve-action foundations are now scaffolded. EMS contracts compose the
installed package services for verification, approved jurisdiction lookup,
mounted-style binding, compilation and artifact storage. The capability catalog
reports partial support or unavailable operations; it does not claim all twelve
workflows are implemented. See [Action Foundations](EMS_ACTION_FOUNDATIONS.md)
and [Implementation Status](IMPLEMENTATION_STATUS.md).

The next vertical slice remains actual ballot-style and OBT production:

Deliver one complete jurisdiction workflow before broad national expansion:

1. Select a bounded locality and establish validated source candidates and rules.
2. Resolve its applicable national, district, and local contests explicitly.
3. Produce a deterministic ballot-style definition with candidate order, limits,
   language, and layout references. Reject missing or ambiguous jurisdiction data.
4. Integrate ballot-PDF generation to produce an actual OBT and candidate mapping.
5. Preview the OBT and verify field-to-candidate correspondence, completeness,
   readable layout, selection limits, mapping hash, and complete-file hash.
6. Record review/approval status and version; distinguish demonstration approval
   from official commissioning authority.
7. Compile precinct artifacts against the actual approved OBT and mapping.
8. Add scenario/integration tests and update implementation status.

Acceptance for this slice: the operator can select the jurisdiction, inspect its
resolved ballot style, generate and preview the OBT, and compile a package whose
OBT reference is verified against the real file. Identical semantic inputs must
produce reproducible identities under the documented generation profile.

## Subsequent Work

- Expand jurisdiction and ballot-style coverage, including special voting modes.
- Complete imports, correction workflows, roles, approval, and change propagation.
- Add production accounting, templates, reporting, and integrated audit/backup.
- Model source-backed delivery and canvassing rules in reusable contracts.
- Commission signed/encrypted configurations with devices, trust anchors, and
  document profiles, then test independent offline ACM import.

## Working Rules

- Implement vertical slices with demonstrable operator flows and relevant tests.
- Update this compass's status and next slice after tested implementation work.
- Maintain clause-level TOR traceability; the twelve actions organize delivery
  but do not replace the detailed requirements or their acceptance gates.
- Preserve source evidence and distinguish real inputs, fixtures, and placeholders.
- Document architectural conflicts in an ADR before changing domain boundaries
  or the agreed ballot lifecycle.
