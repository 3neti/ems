# ADR-0005: Revision-Scoped Electoral Inputs

Status: Accepted; bounded implementation verified

## Problem

The live Sinipian preview and the historical full-face approval exercise use
different rules and candidate inputs under the same election ID. The live
workspace cannot currently retain both and independently re-verify their
approved OBTs.

## Context

The isolated ADR-0004 exercise passed with nine contests, 254 controls,
demonstration approval, and precinct packages for 0066A, 0067A and 0068A.
The earlier live approved demonstration bundle must remain usable.

## Current Architecture

EMS pins dependency hashes in each authoring revision, but
`VerifyElectionInputs` resolves rules, candidate registry, POP, and geography
through a single election-level set of mounts. Approval and compilation
re-resolve those files and reject stale hashes. ADR-0002 retains immutable
released artifacts and SQL working revision state.

## Proposed Change

Give each new revision a server-registered input set, persist its identity
with the existing dependency commitments, and resolve the same set during
validation, generation, review, approval, and package compilation. For the
first slice, register only the existing default set and one local historical
Sinipian set. Enforce demonstration scope for the latter. Do not accept
operator-supplied filesystem paths or silently retry against the default.
Existing revisions keep the default resolution path and their original hashes.

## Alternatives Considered

- Replace the current mounted rules and candidate registry: old bundles
  fail re-verification without changing their bytes.
- Run a second EMS instance: preserves the original but does not demonstrate
  coexistence in a single workspace.
- Disable the pinned dependency check: undermines review and package binding.

## Consequences

Input identity becomes part of revision selection and must be preserved in
review and export evidence. The fixture remains separate from source-backed
eligibility and cannot be used for production approval.

## Recommendation

Implement the bounded source-selection slice first. Demonstrate both
revisions side by side: generate, preview, record demo approval, and bind all
three packages for the historical full-face revision, then re-verify the old
approved OBT against its original inputs and compare its artifact hashes.
