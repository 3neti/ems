# ADR-0002: Relational Authoring and Immutable Election Releases

Date: 2026-11-15.
Status: Architectural direction accepted by user instruction; detailed schema
and workspace designs are proposed for review. No database migration authorized
or executed by this documentation pass.

## Problem

The filesystem-mounted prototype does not provide the integrated editing,
account management, concurrent operations and DBMS interoperability described by
the TOR. Adding editable SQL records without defining release authority would
create competing sources of election configuration truth.

## Context

Reference: `TOR_FASTrAC_2028_NLE_v34 2.pdf`, Component 1, EMS clauses 2-4,
8.3, 13-20.9, printed pages 44-56, and OpScan election management, pages 113-114.
Local source: `/Users/rli/Downloads/TOR_FASTrAC_2028_NLE_v34 2.pdf`.

Clause 3 names compatible DBMS examples including Oracle, MySQL and MS SQL
Server. Clause 20.9 requires published interfaces or approved import formats
and does not require a particular product unless COMELEC makes it a mandatory
interoperability constraint. MySQL is our initial implementation choice, not
the only product explicitly mandated by the supplied draft. Final acceptance
depends on the controlling procurement documents and demonstrated interoperability.

Clauses 2-2.2 require a unified application. Package composition remains valid,
but normal operator workflows must not depend on manually editing JSON or
invoking scripts outside EMS. Internal renderer subprocesses must be packaged,
controlled and invoked by EMS, with their acceptance demonstrated; they are not
an operator-side workaround.

## Current Architecture

- Framework-neutral packages own topology, rules, candidates, references and PDF
  generation. EMS composes their DTOs, validation and canonical hashes.
- Filesystem snapshots and mounted inputs supply the current election context.
- Real PDF review bundles, local operator approval and verified package binding
  exist. Approvals are unsigned local attestations, not official certification.
- Compiled packages are prepared artifacts, not commissioned deployment releases.

## Proposed Change

Adopt a two-stage authority boundary, not two competing copies of one authority:

1. MySQL is authoritative for editable EMS working revisions, named users,
   permissions, workflow decisions, assignments and operational job records.
2. Approved configuration is frozen into package-owned DTOs and canonical
   snapshots. Exact input versions/hashes and output artifacts form a release.
3. Published release bytes and manifests are authoritative for what was released
   and what downstream consumers may import. The database stores searchable
   release identities and workflow state, not mutable substitutes for those bytes.
4. Changes after approval fork a new working revision. Released content is never
   overwritten. Supersession/revocation is additional evidence, not an edit to
   the old release or deletion of its history.
5. EMS owns database adapters. No Eloquent models or SQL types enter the domain
   packages. Preserve existing OBT resolver/renderer contracts and tests.
6. Add a utilitarian, SCADA-inspired workspace: dense tables, explicit states,
   actionable exceptions, contextual commands and election/revision visibility.
   Do not imply live telemetry or physical process control that does not exist.

The detailed proposals are in [Data Model](../../EMS_DATA_MODEL.md) and
[Operator Workspace](../../EMS_OPERATOR_WORKSPACE.md).

## Database Portability

- MySQL is the first backend to implement and qualify; select a supported exact
  deployment version before implementation/operations acceptance.
- PostgreSQL is a future backend candidate. Laravel supports it directly, but
  migration, collation, locking, concurrency and restore tests are still required.
- Oracle is also architecturally possible, but is not a first-party Laravel
  database driver. It requires a separately evaluated adapter/driver, compatible
  migrations and queries, operational provisioning and integration tests.
- No current claim of interchangeable production support for these engines.
- Keep relational queries portable where practical; avoid vendor-specific enums,
  triggers, stored procedures and JSON query dependencies in domain behavior.
- Never hash a database's JSON serialization. Hydrate package DTOs and use their
  versioned canonicalization contracts. SQL row order, IDs, timestamps, collation
  and driver formatting must not accidentally change election-content hashes.
- A COMELEC interoperability adapter and the internal database backend are
  separate choices. Supporting a MySQL source import does not require all
  internal storage to use that source system's schema.

Technical reference checked 2026-11-15:
[Laravel database support](https://laravel.com/framework/docs/database).

## Alternatives Considered

- Keep filesystem-only authoring: preserves the prototype but leaves integrated
  CRUD, account management and DBMS requirements unresolved. Not selected.
- Put all release content solely in mutable SQL rows: simplifies storage but
  weakens independent offline inspection and exact released-byte evidence.
- Introduce ORM dependencies in every package: couples reusable election domains
  to one application/framework. Rejected.
- Qualify multiple database engines immediately: adds substantial test and
  operational scope before the first complete workflow. Deferred.
- MySQL authoring plus immutable releases: selected; explicit authority boundary
  and recovery protocol are essential.

## Consequences

SQL and filesystem writes are not one transaction. Release publication must use
a durable job/outbox and a staged publication/recovery protocol. Do not mark a
release available until all required artifacts are present and verified.
Orphaned files are not automatically approved or published.

SQL audit tables alone are not tamper-proof. Independent protected evidence,
access separation and integrity checks remain necessary. Backups must cover
both database and artifact storage with tested cross-store reconciliation.

The prototype continues unchanged until migration slices are implemented and
tested. Existing source evidence and local approvals are not automatically
upgraded to official or cryptographically authenticated status.

This decision changes only EMS persistence and operator orchestration. It does
not alter the ACM, CCS, ballot legal-authority model or package-domain ownership.

## Recommendation

Implement MySQL first through a bounded vertical slice: named operator access,
one editable election revision, a provenance-preserving source import and
validation, then hydrate the existing packages and generate/review an OBT.
Retain legacy filesystem operation only as an explicitly selected prototype mode;
never silently fall back to it after a database error.

Before claiming parity, demonstrate the TOR's data management, role controls,
configuration, reporting, audit and commissioning capabilities. Database choice
and a new visual shell alone do not satisfy those requirements.
