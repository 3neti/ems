# Reviewed Sources and OBT Approval

Implemented 2026-11-15. This is a local operator review workflow, not official
COMELEC certification, PKI approval, or commissioned ACM distribution.

## Operator Flow

Open `/ems/obt` after local operator login:

1. Select a mounted, reviewed electoral source, cluster ID and ballot title.
2. Generate a real fillable PDF, resolved style, candidate mapping and manifest.
3. Inspect the PDF and contest/candidate list. Review evidence includes exact
   source bytes, source reviewer/reference, mapping fields and artifact hashes.
4. Supply a reviewer name and review-record reference, and confirm review.
5. Compile the cluster using that approved bundle. The approved scope is exactly
   the selected cluster; sharing a style does not authorize another cluster.

Preview and approval are bound by a fingerprint of all six bundle artifacts.
Approval publication is atomic and refuses replacement. Every subsequent read
revalidates the source hash, current POP/candidates/rules, resolved style, mapping,
PDF hash and approval fingerprint. Stale or altered bundles fail closed.

## Source Mount Contract

`EMS_ELECTORAL_SOURCE_ROOT` defaults to `storage/app/ems-inputs/electoral-sources`.
Each selectable source occupies a safe identifier directory:

```text
electoral-sources/{source-id}/
  source.json
  review.json
```

`source.json` uses the package's `electoral-jurisdictions.v1` contract documented
in `JURISDICTION_OBT_PREREQUISITE.md`. It must contain explicit assignments and
contest applicability, not inferred district membership from place names.

`review.json` requires:

```json
{
  "reference": "Identifier or URI of the reviewed electoral authority",
  "version": "Source edition",
  "sha256": "64-character SHA-256 of the exact source.json bytes",
  "status": "reviewed_demo",
  "reviewer": "Person responsible for source review",
  "review_reference": "Record identifying the review and its supporting evidence"
}
```

Use `reviewed_demo` for synthetic sources. `approved` is accepted only as an
externally supplied source-review assertion; EMS does not authenticate the
asserted authority or independently establish electoral correctness. Do not
mark real inputs approved without an actual source-review process and evidence.
No official electoral source was provisioned or certified in this iteration.
The current mounted candidate/rule fixtures remain demonstrations.

## Artifacts and Binding

`EMS_OBT_REVIEW_ROOT` defaults to `storage/app/ems/obt-reviews`:

```text
{review-id}/
  obt.pdf
  mapping.json
  style.json
  manifest.json
  source.json
  review-request.json
  approval.json
```

Review IDs identify distinct review runs, not semantic ballot content. PDF,
mapping and style content hashes retain the renderer's deterministic contract.
Repeated compilation of the same approved bundle reuses its compilation identity.
Distinct approvals need not yield the same compilation identity.

Approval statuses are `approved_demo` and `approved_local_review`. Reviewer names
are self-declared within the token-authenticated operator session, not verified
individual identities. The approval is unsigned. Filesystem access is trusted:
hash checks detect drift but do not resist an attacker rewriting all evidence.

The existing `precinct-package.v1` schema is unchanged. Its OBT hash references
the actual approved PDF. The EMS input/compilation manifest additionally binds
the mapping hash, complete review-bundle fingerprint, approval-file hash, status,
review ID and authorized cluster. Do not distribute the bare v1 JSON as a fully
commissioned package; the review artifacts and binding manifest are required
evidence and signed export remains a later slice.

For existing CLI/compiler entry points, explicitly mount this `obt.json`:

```json
{"election_id":"YOUR-ELECTION","approved_bundle_id":"64-character-review-id"}
```

An `approved_bundle_id` never falls back to a placeholder if approval fails.
Legacy `obt_sha256`/`ballot_style_id` manifests remain supported for the earlier
prototype only; they are not an approved-bundle path. Legacy CLI-generated review
folders do not automatically enter this workflow: regenerate through the source
mount flow to capture the required source and review request.

## Verification and Limits

- PHP feature/integration tests exercise generation, PDF response, approval,
  binding, deterministic repeat compilation, wrong-cluster rejection, missing
  approval, source drift, modified artifacts, stale rules, stale preview,
  duplicate approval, authentication and request validation.
- UI compiles in the production build. Existing frontend tests remain unchanged.
- Herd browser access reached the operator login gate; the authenticated browser
  review/approval interaction was not manually exercised. HTTP/Inertia tests
  cover the full authenticated workflow with synthetic data.
- No new real electoral dataset, official signature, independent legal review,
  device provisioning, revocation/supersession workflow or ACM export is included.
- No architectural issues discovered during this iteration.

Next: mount one genuinely reviewed bounded-jurisdiction source with its real
candidate registry and rules, complete operator visual acceptance, then implement
signed commissioning/export and independent offline verification.
