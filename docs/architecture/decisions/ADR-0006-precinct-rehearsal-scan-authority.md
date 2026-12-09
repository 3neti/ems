# ADR-0006: Precinct Rehearsal Scan Authority

Status: Accepted. Strict reconciliation and signed Election Return read-back
passed the Sinipian demonstration; EMS provides a verified read-only replay.

## Problem

The rehearsal must derive its Election Return from signed Truth QR read from
the finalized PDF. The existing generic verifier can accept a manifest-backed
ballot without requiring that read-back, and its PDF-only branch can mark a
context-matching record eligible without checking the acceptance ledger.

## Context

Sinipian cluster 10270021 has a verified full-face approved-demo OBT,
254 mapped choices, and prepared packages for 0066A, 0067A, and 0068A.
Their saved hashes were rechecked. The first gate requires one manually
marked ballot, not a mock scan. No rehearsal records have been created.

## Current Architecture

The accepted set is frozen by the acceptance ledger and close certificate.
`ballot-pdf` owns verification and the Election Return calculation.
`VerifyDirectory` reads manifest QR text, skips scanned PDF payloads for
manifest-covered serials, and allows a PDF-only path. `BuildElectionReturn`
can use manifest QR text for a manifest-backed result. These generic
behaviors cannot establish PDF scan provenance for rehearsal.

## Proposed Change

Add an explicit strict scan path in ballot-pdf, retaining compatibility for
existing generic verification. Authenticate the close certificate and ledger
commitment. Count only when actual PDF read-back, signed QR, PDF hash,
manifest, and frozen acceptance agree; validate candidate membership and
limits. Emit one verified scan record per eligible serial. Deduplicate exact
replays; block return generation for missing or conflicting accepted ballots.
Generate the rehearsal return only from reconciled scan records and verify
its separately signed QR by PDF read-back. EMS orchestrates this path but
does not implement tally authority.

## Alternatives Considered

- Use the manifest fallback: can show a successful tally even when the PDF QR
  is absent or unreadable.
- Tally every signed PDF scan: treats signed but unaccepted ballots as votes.
- Change every existing verification caller to strict mode: needlessly alters
  existing prototype and recovery behavior before their contracts are reviewed.

## Consequences

Real scanner and PDF round-trip fixtures are required. Retain explicit demo
labelling for signing adapters and distinguish them from a commissioned
certificate or hardware scanner. FTS and the 565-voter run follow only after
the one-ballot scan gate passes. Approved EMS artifacts remain read-only.

## Recommendation

Implement strict scan reconciliation first. Test a valid PDF plus negative
cases with an unreadable or absent QR despite a valid manifest, a signed
unaccepted PDF, and duplicate or conflicting evidence. Do not connect the
current generic tally path to the rehearsal UI.
