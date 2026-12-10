# ADR-0007: Antipolo Full-Face Demo Scope

Status: Accepted

## Problem

The named EMS workspace cannot use the approved full-face demonstration path
for Antipolo cluster 10270003. Substituting that cluster in a Sinipian bundle
would bypass explicit scope and artifact checks.

## Context

The existing BDT scenario generated an Antipolo PDF and mapping from
BDT-2025-NATIONAL-ELECTIONS v1.0.0. Its mapping identifies Antipolo, Santa
Teresita, cluster 10270003, precincts 0007A, 0008A and 0009A, and 254 controls.
These are demo artifacts, not independently reviewed electoral data.

## Current Architecture

ADR-0004 limits the full-face approval implementation to Sinipian. ADR-0005
pins the historical demo inputs to the revision. The renderer, workspace,
and approval verifier explicitly check the Sinipian scope and reference.

## Proposed Change

Register Antipolo as a second explicitly scoped 2025NLE demo case. Reuse the
same immutable BDT and contest design, but bind an Antipolo source assignment,
POP cluster, reference PDF and mapping to a separate demonstration revision.
Require the renderer, approval, and package compilation to agree on the
selected registered case. Reject cross-cluster PDF, mapping or approval swaps.
Preserve the existing Sinipian profile, approvals, artifacts and replay.

## Alternatives Considered

- Keep Antipolo preview-only outside EMS. Useful visually, but it cannot prove
  the named approval and package-binding workflow.
- Enable arbitrary clusters. Rejected: it broadens scope before each cluster
  has a pinned reference, explicit assignment and negative tests.

## Consequences

The extension can prove reuse of one ballot design across two cluster
assignments. It does not approve electoral sources or commission ACM devices.
Tests must cover both existing Sinipian behavior and rejected cross-cluster
bindings. Browser acceptance must preview both pages and verify the three
Antipolo packages reference the new approved PDF and mapping hashes.

## Recommendation

Use the two-case demonstration scope. Do not
rewrite older approvals or route Antipolo through the Sinipian exception.
