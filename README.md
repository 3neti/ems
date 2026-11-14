# WAES EMS

Laravel/Inertia/Vue composition application for the WAES election-management
system. This application consumes the domain packages; it does not replace
their domain models.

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

## Package Inputs

- `3neti/project-of-precincts`: approved precinct topology and POP provenance
- `3neti/election-rules`: contest limits and candidate-code membership
- `3neti/candidate-registry`: candidate identity and eligibility status
- `3neti/philippine-reference-data`: reusable geographic reference data

The compilation context records all relevant package hashes plus the OBT hash.
This makes generated precinct packages independently reproducible.
