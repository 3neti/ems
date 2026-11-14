# EMS Scaffold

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
- Immutable compilation artifacts
- CLI commands and a thin authenticated Inertia/Vue operator page

## Deferred

Production signing, device assignment, ACM import, custody, OBT generation,
voter ceremonies, and transmission are intentionally outside this scaffold.
