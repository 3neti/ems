# EMS Operator Workspace

Status: First bounded workspace implemented, 2026-11-15. Broader work areas below remain design targets.
Decision: [ADR-0002](architecture/decisions/ADR-0002-relational-authoring-and-immutable-releases.md).

## Design Intent

A utilitarian, SCADA-inspired election configuration workspace: compact,
predictable, status-oriented and accountable. This is not a SCADA protocol stack,
live precinct telemetry system or control system for deployed voting devices.
Retain the existing OBT review and compiler services as the functional foundation.

## Workspace Layout

```text
Election | working revision / release | Demo or Production | Operator / role
----------------------------------------------------------------------
Work areas      | Scoped records table          | Selected record detail
                | Filters, counts, validation  | Source and dependencies
                | Explicit status and blockers | Permitted commands
----------------------------------------------------------------------
Pending jobs / exceptions | Last completed checks | Audit evidence access
```

The main workspace opens on the selected election's actionable work queue,
not marketing content or decorative metric cards. Navigation exposes only
implemented, permitted work areas. Operational visibility is derived from
recorded jobs, not invented real-time status.

## Work Areas

| Area | Primary operator work |
|---|---|
| Election and Sources | Select revision; import source files; inspect provenance, validation issues and correction proposals. |
| Jurisdictions | Navigate geographic/operational groups; inspect clusters and reviewed electoral assignments; resolve ambiguity explicitly. |
| Contests and Candidates | Review/edit authorized draft records, eligibility, order, limits, affiliations and source references. |
| Ballot Styles | Resolve scope, preview actual PDF, inspect field mapping, compare revisions, submit/review/approve. |
| Production and Releases | View generation jobs, approved package bindings and later serial/media accounting, commissioning and export. |
| Exceptions and Audit | Investigate blocked workflows, recovery cases, failed checks, approvals and traceable changes. |
| Access and Settings | Role-restricted user/permission management and approved operational settings required by the TOR. |

The access/settings area is justified by explicit TOR requirements; it does not
turn every domain action into an unrestricted administration screen.

## First End-to-End Workflow

1. Named operator selects election and draft revision.
2. Imports an electoral source through the application, with hash, version and
   provenance visible. Validation errors retain their original row/value context.
3. Inspects applicable contests and candidate codes for one explicit cluster.
4. Generates an OBT using the existing package renderer.
5. Reviews PDF layout, candidate mapping, source completeness and exact hashes.
6. Authorized reviewer records a decision against the displayed fingerprint.
7. Generates the approved-OBT-bound prepared package through existing compilation.
8. Inspects output identity, dependencies and audit events. Commissioned export
   appears only after its signing/encryption/verification implementation exists.

## Permissions and Commands

Implemented first-slice roles (scoped to the configured election):

- Regular operator: view records, generate from validated sources and prepare approved-OBT packages; no commissioning/export.
- Reviewer: operator permissions plus source validation and OBT approval; no source editing.
- Administrator: reviewer permissions plus revision creation and source imports.
  Account provisioning is a private local command, not a web management screen.
  Administrative access is not unrestricted authority to rewrite releases/logs.

Server-side checks apply to every read/write command. Disabled controls include
an understandable reason; hiding a button is not authorization. Whether reviewers
may approve their own changes is an explicit commissioning policy, not an
accidental consequence of administrator privileges.

In this bounded local workflow administrators may validate and approve their own
imports. Dual control is not implemented or claimed. Named mode rejects token-only
sessions and legacy generation/compilation writes. Existing filesystem-only OBT
reviews are not automatically adopted into SQL revisions.

Keep commands contextual: Validate, Generate preview, Submit review, Approve,
Reject, Prepare package, and later Commission/Export. Show approval/release scope,
revision, affected artifacts and consequences before consequential actions.
Require reasons for rejection, correction, supersession and revocation.

## Visual and Interaction Rules

- Persistent election/revision/environment indicators; never rely on color alone.
- Compact semantic tables with sortable headers, filters, paging and clear counts.
- Neutral surfaces, high-contrast text and restrained green/amber/red state accents.
- Explicit labels distinguish Draft, Invalid, Awaiting review, Approved, Prepared,
  Commissioned, Superseded and Revoked. They are not interchangeable successes.
- Show source and normalized values separately; do not silently repair data.
- Use focused detail panels and full-width preview surfaces, not nested cards.
- Keyboard-accessible controls, visible focus, readable PDF preview and an
  independent open/download option. Do not depend solely on embedded PDF support.
- Background jobs display queued/running/completed/failed/recovery-required and
  actual progress when measurable. Reconnection must not repeat publication.
- Preserve selection/filter context after review; use refresh-safe GET pages
  after commands and provide visible, actionable failure messages.
- Provide contextual help and role-appropriate operation manuals, as required by
  the TOR. Avoid decorative explanatory copy masquerading as operational status.

## Acceptance Before Replacing the Prototype UI

Demonstrate the complete bounded workflow with real MySQL, package validators,
actual PDF preview, named-user authorization and immutable review evidence.
Test regular/reviewer/admin restrictions, changed-content approval rejection,
duplicate commands, refresh/back navigation, session expiration, job recovery,
long identifiers/names and desktop/narrow-screen layout. Do not claim full TOR
parity until the remaining reporting, production, security and export gaps close.
