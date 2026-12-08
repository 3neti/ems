# EMS Relational Data Model

Status: Target logical model with first bounded migrations implemented, 2026-11-15.

Implemented tables: `ems_memberships`, `ems_elections`, `ems_revisions`,
`ems_source_imports`, `ems_validation_runs`, `ems_generation_runs` and
`ems_authoring_events`, plus `users.ems_active`. The broader logical tables below
remain targets. Source bytes are retained in SQL; generated PDF/review artifacts
remain immutable files. See [setup and limitations](EMS_AUTHORING_SETUP.md).
Decision: [ADR-0002](architecture/decisions/ADR-0002-relational-authoring-and-immutable-releases.md).

## Ownership and Identity

MySQL stores EMS authoring and workflow state. Package DTOs remain the validation
and release serialization boundary. ORM entities must not duplicate electoral
rules already implemented by the packages.

Use opaque application IDs for relational keys; preserve election IDs, precinct
IDs, candidate codes and external source identifiers separately. Keep identifiers
as strings, including leading zeros. Election-scoped records carry election and
working-revision identities. Enforce same-election/same-revision relationships
through constraints where practical and explicit application validation.

Natural-key comparison must follow package contracts, not the database's default
case-insensitive collation. Store Unicode text without silently normalizing away
source evidence. Explicit order columns govern candidate and contest display.

## Logical Tables

Names below are proposed, not a mandate to scaffold every table immediately.

| Group | Proposed records | Important fields and constraints |
|---|---|---|
| Election | `elections`, `election_revisions` | External election ID, title, date, languages, revision number, parent revision, state, optimistic lock version; unique revision number per election. |
| Access | `users`, `roles`, `permissions`, scoped assignments | Named identity, account state, permission grants/revocations and election scope. Separate EMS accounts from election officers. |
| Sources | `source_imports`, `source_records`, `validation_runs`, `validation_issues` | Original artifact URI/hash, source reference/version, format/profile/parser version, row/key provenance, raw-value reference, validation result and reviewer evidence. |
| Topology | `geographic_units`, `polling_places`, `clusters`, `precincts`, `cluster_memberships`, `operational_groups` | Revision-scoped hierarchy and source IDs; distinguish official and derived polling-place identifiers; do not assume an established precinct ID is nationally unique. |
| Applicability | `electoral_jurisdictions`, `jurisdiction_assignments` | Jurisdiction type/code, cluster membership, source evidence and version. Never infer electoral boundaries from geographic parentage alone. |
| Rules | `offices`, `contests`, `contest_applicability` | Distinguish office from jurisdiction-specific contest instance; selection limits, seats, explicit order and applicable jurisdiction. |
| Candidates | `candidates`, `contest_candidates`, `party_affiliations` | Stable code, names, status, office/jurisdiction, affiliation, ballot order, provenance; unique membership per contest and registry-defined code uniqueness. |
| Styles | `ballot_styles`, `style_contests`, `cluster_style_assignments` | Resolved content hash, language/layout/document profile, exact dependency versions; reviewed assignment scope, not just shared style identity. |
| Artifacts | `artifacts`, `artifact_dependencies`, `generation_runs` | Kind, content hash, size, controlled relative URI, producer/profile version, generation state, inputs and failure details. File existence alone is not approval. |
| Review | `review_requests`, `review_decisions` | Exact revision/artifact-set fingerprint, named actor, reason/reference, outcome and time. Immutable decision history; corrections are new decisions. |
| Releases | `releases`, `release_artifacts`, `release_events`, `publication_jobs` | Release ID, approved fingerprint, manifest hash, stage, idempotency key, supersession/revocation evidence and recovery status. |
| Provisioning (later) | `devices`, `device_assignments`, `election_officers`, `officer_assignments`, `certificate_references` | Stable device/officer identity, scope and credential/certificate references. Secret key bytes are not ordinary model fields. |
| Production (later) | `production_runs`, `serial_allocations`, `replacement_records`, `media_programming_events` | Authorized range/count, FTS versus election purpose, replacement linkage, programmed-count identifier and accountable operator. |
| Reporting (later) | `report_templates`, `destination_profiles` | Versioned content, scope, recipient/context definitions and approved status. Geography is not routing authority. |
| Operations | `audit_events`, `outbox_events`, `backup_runs` | Actor, workstation, event/action, time, reason, revision, result and correlation ID; protected evidence/export references and recovery checks. |

Cluster voter totals must not be copied into each constituent precinct and summed.
Unknown established-precinct counts stay explicitly unknown. Source corrections
preserve the original value and record an authorized amendment with provenance.

Do not add voter identity or voter selections to EMS configuration tables.
Cryptographic key references point to a governed key provider/custody mechanism.

## Revision and Review Rules

Content workflow: `draft -> validated -> reviewed -> approved`.
Publication workflow: `staged -> publishing -> published` or `failed/recovery_required`.
Effective released state can later be `superseded` or `revoked` through an
append-only release event. A published prepared artifact is not necessarily
commissioned: commissioning additionally requires the applicable signature,
encryption, device/trust context and acceptance gates.

- A validation result binds the exact content fingerprint and validator version.
- Editing content invalidates dependent validation/review, not historical evidence.
- Approval binds immutable content, dependencies and intended scope.
- Approved content cannot be edited in place; create a successor revision.
- No deletion of records referenced by approvals or releases. Draft deletion and
  retirement follow explicit permissions and retained audit evidence.
- Demo provenance persists through review and release; it cannot become a
  production approval merely by changing a status column.
- Concurrent editors use optimistic version checks; approvals recheck the
  fingerprint under a transaction. Lost updates fail visibly.

## Package Hydration

1. Read a consistent revision with all required source/dependency versions.
2. Hydrate POP, election-rules and candidate-registry objects through adapters.
3. Execute existing package validators and cross-package compatibility checks.
4. Resolve the selected cluster through the existing jurisdiction contract.
5. Render through `ObtRenderer`; preserve PDF, style and candidate mapping.
6. Submit the resulting exact artifact set for review; do not treat persistence
   as approval or bypass the existing reviewed-OBT binding behavior.

Any package factory/rehydration gaps must be resolved explicitly with tests,
not by duplicating domain validation in Eloquent callbacks.

## Publication and Recovery

Inside a database transaction, reserve an idempotent publication job for the
approved fingerprint and record its outbox event. Write artifacts to a staging
location, verify complete hashes, then publish without overwriting a prior release.
Finally, record verified publication and artifact references in the database.

If the database commit after publication fails, recovery reconciles the reserved
job, approval, manifest and exact files before recording completion. Unknown
orphaned bundles are quarantined, not promoted. If storage is incomplete or
unavailable, consumers fail closed even if a database row says published.

Database indexes may be rebuilt from verified release evidence; that does not
recreate draft authoring or user/permission history. Backup and restore must
cover those records as well as artifacts, keys/certificates and audit evidence
under their separate custody policies.

## Portability and Tests

Use repository/application contracts and portable relational types. JSON columns
may hold supporting metadata, not replace all searchable records. Canonical hashes
come from package serialization, never SQL JSON formatting or unordered queries.
Pin schema, parser, canonicalization and renderer versions in release evidence.

Required tests before enabling the database path:

- MySQL migration/rollback and real-MySQL integration tests, not SQLite-only tests.
- DTO round trips and deterministic content hashes across persistence round trips.
- Cross-election isolation, natural-key case/leading-zero behavior and Unicode.
- Permission checks, stale edit/approval rejection and immutable approved revisions.
- Failure between each database/artifact publication step and idempotent recovery.
- Restore consistency and audit tamper detection outside ordinary SQL permissions.
- Existing source-to-OBT-to-package regressions with unchanged domain semantics.

PostgreSQL or Oracle support requires these same tests on that backend, plus
driver, collation, transaction/locking, migration and operational qualification.
