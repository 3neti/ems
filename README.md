# WAES EMS

Laravel/Inertia/Vue composition application for the WAES election-management
system. This application consumes the domain packages; it does not replace
their domain models.

## Named Authoring Workspace

The first MySQL-backed revision/source-import workflow is implemented alongside
the legacy prototype. See [setup](docs/EMS_AUTHORING_SETUP.md),
[permissions](docs/EMS_OPERATOR_WORKSPACE.md), and
[implementation status](docs/IMPLEMENTATION_STATUS.md). Activation and private
administrator password setup are explicit; existing environments are not silently switched.

## First Slice

The first workflow verifies mounted election inputs and compiles deterministic
precinct-package JSON artifacts:

```text
approved POP snapshot
  + election-rules JSON
  + candidate-registry JSON
  + OBT manifest
  -> verified compilation context
  -> one or more ACM precinct packages
```

The first slice does not sign or distribute production packages, assign
devices, or operate voter ceremonies.

## Local Setup

Set the `EMS_*` paths in `.env` and provide an operator token. The expected
input layout is:

```text
{EMS_POP_ROOT}/{election-id}/{snapshot-hash}/snapshot.json
{EMS_RULES_ROOT}/{election-id}/rules.json
{EMS_CANDIDATE_ROOT}/{election-id}/candidates.json
{EMS_REFERENCE_ROOT}/philippine-geography/{version}/dataset.json
{EMS_OBT_ROOT}/{election-id}/obt.json
```

The POP snapshot must have status `approved`. Rules and candidate files must
use their package `toArray()` shapes. The OBT manifest must include
`election_id`, `ballot_style_id`, and a 64-character `obt_sha256`.

Verify inputs:

```bash
php artisan ems:inputs:verify TEST
```

Compile one precinct:

```bash
php artisan ems:precinct:compile P-001
```

Compile a batch from a text file containing one precinct ID per line:

```bash
php artisan ems:precinct:compile-batch precincts.txt
```

Artifacts are written under the configured output root, addressed by a
deterministic compilation hash. Existing compilation identities are immutable.

## Operator Page

Run the Laravel application and visit `/ems/operator/login`. After the local
operator token is accepted, `/ems/compile` provides input verification, single
precinct compilation, and batch compilation.

Successful single-precinct compilation also displays a Precinct Summary with
the resolved cluster's location, polling place, constituent precincts, cluster
voter total, and mounted contests/candidates. Source row evidence and hashes are
available under technical details. The single-compilation form accepts a unique
clustered precinct ID (for example `7080003`). It compiles one existing v1
precinct package per established member, preserving both identifier fields.
Missing or duplicate cluster IDs are rejected. Legacy established-precinct
compilation, including the existing CLI/batch path, rejects IDs that occur in
multiple clusters. The summary does not change
the compiled artifact or its hash. Known demonstration inputs are labeled.

### National POP memory allowance

The current POP repository hydrates the complete national snapshot in memory.
Set `EMS_MEMORY_LIMIT=2G` in the local `.env` when using the full 2025 fixture,
then run `php artisan config:clear`. This applies to both Herd web requests and
CLI commands. Without sufficient memory, Verify inputs can terminate PHP and
display an empty Inertia error modal. The setting is optional; when unset, the
PHP runtime limit remains unchanged. Streaming or indexed snapshot reads remain
a follow-up improvement before concurrent production use.

## Package Inputs

- `3neti/project-of-precincts`: approved precinct topology and POP provenance
- `3neti/election-rules`: contest limits and candidate-code membership
- `3neti/candidate-registry`: candidate identity and eligibility status
- `3neti/philippine-reference-data`: reusable geographic reference data

The compilation context records all relevant package hashes plus the OBT hash.
This makes generated precinct packages independently reproducible.

The Precinct Summary also displays domestic geographic context from cluster to
barangay, locality, province, region, and country. Missing POP labels remain
explicitly unavailable; overseas and absentee groups do not acquire an inferred
domestic chain. This display is not a transmission or canvassing instruction.
Approved delivery and canvassing routes remain unconfigured and are not added
to compiled artifacts by this display change.
