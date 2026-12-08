# EMS Scaffold

This document records the initial scaffold. See [Implementation Compass](COMPASS.md)
for the agreed next-scaffold direction and high-level EMS actions.

The next persistence/workspace design is recorded in
[ADR-0002](architecture/decisions/ADR-0002-relational-authoring-and-immutable-releases.md).
It supersedes filesystem-only authoring. A bounded SQL authoring workspace is now
implemented; the legacy workflow described below remains available only through
explicit legacy access mode. Live activation has not been performed. See
[Named Authoring Setup](EMS_AUTHORING_SETUP.md).

The [action foundations](EMS_ACTION_FOUNDATIONS.md) document the implemented
interfaces and twelve-action support matrix. See
[implementation status](IMPLEMENTATION_STATUS.md) for verification and limits.

## Boundary

The EMS application composes four packages:

```text
project-of-precincts
election-rules
candidate-registry
philippine-reference-data
```

The application owns input mounting, verification orchestration, operator
access, compilation runs, and artifact distribution. The packages own their
immutable domain values and canonical hashes.

## Implemented First Slice

- Mounted filesystem input verification
- Approved POP snapshot requirement
- Rules/candidate compatibility validation
- OBT manifest validation
- Hash-bound ballot-style compilation context
- Single precinct compilation
- Deterministic batch compilation with independent failure reporting
- Hash-addressed compilation artifacts with matching-content reuse and
  conflicting-content refusal (not physical WORM or transactional commissioning)
- CLI commands and a thin authenticated Inertia/Vue operator page

## Deferred

Production signing, device assignment, ACM import, custody, OBT generation,
voter ceremonies, and transmission are intentionally outside this scaffold.
