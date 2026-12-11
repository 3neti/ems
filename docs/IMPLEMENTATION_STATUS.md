# EMS Implementation Status

## Sinipian Demo Retention Preview

After successful reconciliation, the named workspace shows a read-only offer
for future disposable demo runs: keep all (default), remove temporary files
after a verified export, or retain only summary evidence after a verified
export. Summary-only retention precludes a full ballot rescan and retally.
The 565-ballot storage figures are measured reference values, not estimates
for the current one-ballot run. There is no cleanup endpoint or deletion
behavior. No full-turnout run was launched and the verified replay is unchanged.

## Manila First District Full-Face Demo

ADR-0008 is accepted and implemented. Named demo revision
`b14539f5-d125-4f21-b4c2-1abaa24af93f` generated and approved bundle
`b318a51a54bdeaaaafd25753059e368519045265e5edd1fd3d3ecbe077cf08d5` using
the same full-face BDT v1.0.0. The pinned Manila style has six contests and
269 controls, with no provincial contests. Both generated preview images
matched their pinned hashes. The named authoring and compilation services
verified all five stored packages for 39010001 against the PDF, mapping, and
demo approval. This run used the named application services rather than a
browser walkthrough.

The local mounts under `storage/app/ems-inputs` are
`manila-first-district-full-face` (shared BDT and pinned Manila style and
mapping), `manila-first-district-historical` (demo jurisdiction source,
rules, registry), and `ballot-faces/manila-39010001-*` (reference PDF and
two pages from the BDT scenario). Candidate and rule inputs are derived
from the reference ballot for demonstration only, not an independent review.

The BDT scenario passed nine checks, qpdf passed, and 77 mapping and
compilation tests passed (465 assertions). Existing Sinipian and Antipolo
approval artifacts matched their recorded hashes; the replay stayed untouched.

## Antipolo Full-Face Demo

ADR-0007 is accepted and implemented. Named demo revision
`7cbca092-9c64-4961-8af8-930ec9133396` used the existing full-face BDT v1.0.0,
an Antipolo-only input set, and a synthetic review record. Both pages rendered
in Chrome. EMS recorded demo approval for bundle
`239d1c9688cdf30c9034072bcae8d9438247ad4f6f0c56ecc8810574cb2cae0e`.
Saved packages 0007A, 0008A and 0009A bind to cluster 10270003 and to the actual
Antipolo PDF, mapping and approval hashes.

The local mount uses separate `antipolo-full-face` and `antipolo-historical`
directories under `storage/app/ems-inputs`. The renderer bundle uses the same
pinned BDT, style and artifact manifest as Sinipian, with the Antipolo case
mapping. The historical mount uses the same demo-only contest rules and
registry. The Antipolo source uses the demonstrated case's POP cluster;
the shared contest applicability is a synthetic assumption, not independent
electoral review. The reference PDF and two pinned previews come from running
the installed BDT scenario for `SANTA-TERESITA-ANTIPOLO-10270003`.

The scenario passed its nine checks, qpdf found no syntax or stream errors,
and 76 mapping and compilation tests passed (461 assertions). The approved
Sinipian OBT and verified replay were left untouched.

## Sinipian Portable Evidence Bundle

After post-handoff reconciliation, the operator can download the demonstration
ZIP. Export rechecks the evidence and includes the close certificate, sanitized
scan summary, Return JSON and attested PDF, CCS receipt, reconciliation report,
and a SHA-256 manifest. The officer journal and individual scan records are not
exported. The manifest checks integrity, not ZIP issuer identity.

The actual demonstration bundle was extracted outside EMS: all seven hashes
matched, and both QR parts were readable from the extracted PDF. The build
and all 11 rehearsal tests passed (449 assertions), including rejection of
changed PDF bytes. The verified replay was left untouched.

## Sinipian Post-Handoff Reconciliation

The operator can check the completed handoff and open a read-only JSON report.
The report checks the frozen ledger commitment, close certificate, scan
tally, attested Return and received PDF against the saved CCS read-back.
Missing or conflicting evidence blocks the report. It includes exclusions and
evidence references, but omits private officer details. Neither physical paper
read-back nor live CCS transmission is part of this check.

Chrome showed two issued, one spoiled and one verified, with one unreadable
scan and one duplicate excluded. The build and all 11 rehearsal tests passed
(433 assertions), including rejection of a changed CCS tally. The verified
replay was left untouched.

## Sinipian Simulated CCS Handoff

The local exercise hands off only the attested Return. The receiving worker
copies the hash-checked PDF to a separate intake directory, scans the received
bytes, reassembles the Truth QR, and verifies the signature against the demo
sender public key from the local proof. It verifies election, cluster, mapping,
Return hash and tally before recording a CCS receipt. The officer journal
is not copied. This is not a network transfer or a commissioned CCS trust
roster; physical print and paper read-back are not prerequisites here.

Chrome verified both QR parts for cluster 10270021 and one accepted ballot,
with one vote for RND-2025-NATIONAL-SENATOR-001 in the receiver evidence.
The frontend build and all 11 rehearsal tests passed (421 assertions).
The verified replay was left untouched.

## Sinipian Election Return Attestation

The named operator can record a demo BEI attestation only for the current
verified Return. Its encrypted journal binds the declared officer and separate
EMS operator to the close, scan, Return and PDF hashes. The UI shows only the
receipt. The demo PIN confirms the last four mobile digits; it is not stored
and does not verify officer identity. The attestation does not alter the PDF.
Rescanning or regeneration is blocked after attestation in the exercise.

Chrome rejected the wrong PIN and recorded the attestation with the correct PIN.
Print preview showed three pages: the readable one-ballot tally for cluster
10270021 and both Truth QR pages. No print job was submitted. The frontend
build and 11 rehearsal tests passed (389 assertions). Verified replay unchanged.

## Sinipian Election Return Exercise

After Scan and Tally reconciles, the named operator can generate a demonstration
Election Return. The worker reads the hash-pinned scan report and checks the
frozen close certificate and active election context. It writes the canonical
Return JSON and its PDF derivative in private per-run storage. The PDF contains
an Ed25519-signed Truth QR, using fragments when needed. Poppler and ZBar read
the QR from the saved PDF; the worker checks the signature against the key it
generated for this return, then compares the election, cluster, mapping, accepted
ballot count, totals and hashes before the PDF is made available. A rescan clears
the displayed Return, and the download refuses a changed PDF.

This is a single-ballot demonstration with an ephemeral demo signing key,
not official certification or a commissioned trust roster. The verified replay
and its artifacts are unchanged. The rehearsal feature suite passed (11 tests,
352 assertions), and the production frontend build passed. Signed-in Chrome acceptance passed: the saved PDF opened, and both QR parts
reassembled and verified for cluster 10270021, with one accepted ballot and
one vote for RND-2025-NATIONAL-SENATOR-001.

## Sinipian Scan and Tally Exercise

After the interactive close, the named workspace invokes ballot-pdf's
strict scanner on the saved accepted PDF. The demo also tries the spoiled
copy and a duplicate of the accepted PDF. Only the verified serial in
the frozen ledger contributes candidate totals. Missing or conflicting
evidence withholds the tally and a distinct private scan report is
retained for each attempt. This slice does not issue an Election Return.

The strict verifier loads through EMS Composer dependencies. Fresh checkouts
need the locked ballot-pdf revision `d526e29` in the standard sibling
package layout, the mounted Sinipian inputs, and Poppler (`pdftoppm`) and
ZBar (`zbarimg`) on the worker path. Signed-in Chrome verified one counted
ballot, an unreadable spoiled copy, and a duplicate without a second count.
The verified replay is unchanged.

## Sinipian Close Polls Exercise

The isolated voting exercise now accepts a fresh, self-declared BEI close
attestation after ballot acceptance. It checks the issued, spoiled and
accepted counts, the spoil attestation when a replacement was issued, and
the accepted PDF and manifest hashes. The encrypted journal retains
officer details but not the PIN. The demo close certificate binds the
frozen accepted set, opening-linked attestation, mapping, rules and demo
key. Issuance and acceptance are blocked after closure; candidate totals
are not shown. Scanning from this interactive close is a separate slice.
The verified historical replay is unchanged.

## Sinipian Voting Exercise

The named workspace runs an isolated one-voter exercise after a verified
demo opening. A control number can be redeemed once to download a
serial-bound PDF. A self-declared BEI can attest spoilage with the same
PIN confirmation, after which the first serial is ineligible and a
replacement gets a new number and serial. The saved, marked replacement
is finalized through ballot-pdf and returns a receipt without a tally.
The acceptance-only worker does not close polls or generate a return.

Mount the scoped Sinipian verification report at
`storage/app/ems/rehearsals/sinipian/voting-inputs.json` or use
`EMS_SINIPIAN_VOTING_INPUTS`. The acceptance-only worker uses the installed
ballot-pdf package and its renderer dependencies. Override its path with
`EMS_SINIPIAN_VOTING_WORKER` or CLI PHP with `EMS_SINIPIAN_VOTING_PHP`.
The mount is trusted demo
input. The viewer must save the fillable PDF without flattening it.
This is not production voter authentication or a live polling ledger.

Signed-in Chrome and Acrobat verified redemption, spoil and reissue,
marking and saving the replacement, and a receipt with no candidate
totals. The browser blocked direct download in that run; Acrobat opened
the exact issued PDF from local storage. The mounted HTTP test covers
the committed acceptance-only worker and the PDF download response.

## Sinipian Election-Day Opening Exercise

The opening exercise verifies the pinned FTS seal and opening evidence, and
requires the mounted election-day ledger to contain no files. It records a
separate encrypted, self-declared officer attestation using the same PIN
confirmation as FTS. Its printable demo zero report shows zero accepted
ballots, zero votes, the separate FTS test-ballot count, and a receipt
reference without officer details. The exercise does not open a live
polling device or change the verified replay.

## Sinipian FTS Seal Attestation Exercise

A separate named-workspace exercise records a self-declared full name,
mobile number, and role after the mounted ten-ballot FTS evidence verifies. The last four
digits act as a confirmation PIN, not identity or appointment verification.
The application encrypts the private journal entry; the PIN is not stored
and the workspace displays only a receipt reference. The exercise does not
modify the verified replay, seal a device, or open polls.

## Sinipian Ceremony Replay

The named Election Workspace presents the verified 565-voter historical
rehearsal as a read-only seven-step replay. Voting displays attendance and
issuance events, not candidate totals. After Close Polls, operators can play,
pause, step, or fast-forward through the verified scan records. The verified
Election Return opens only at the last step and is checked against its
recorded PDF hash. Playback does not repeat any real ceremony or rescan PDFs.

The local mount `storage/app/ems/rehearsals/sinipian` contains `fts` and
`full` links to the verified runs. No approved OBT, package, or source
evidence is modified. The mounted HTTP walkthrough and frontend build
passed. Signed-in Chrome acceptance confirmed no candidate totals during
Voting, working Play/Pause/Next event after Close Polls, all 566 scan events
and 251 tally rows, and successful opening of the verified return PDF.

For another checkout, copy or symlink the original FTS and full-run evidence
directories into that mount as `fts` and `full`, respectively. EMS checks
the pinned evidence hashes and does not substitute fixtures if they are
absent or changed. These local evidence directories are not Git content.

## Precinct Rehearsal: Strict Scan Reconciliation

ADR-0006 adds a separate ballot-pdf scan path. It verifies the signed close
certificate against the ledger's committed closure, then verifies the QR
read from each saved PDF against the authenticated acceptance manifest.
Manifest text cannot stand in for a missing scan. Real Ed25519 ballot QR
read-back passed with a synthetic PDF, including duplicate, missing QR,
unaccepted scan, and conflicting artifact checks. The existing generic
verifier is unchanged. The full-face voter/return PDF round trip and full
turnout run subsequently passed; EMS replays their verified evidence.

## Revision-Scoped Historical Inputs

Named revisions can choose the registered Sinipian historical demonstration
set. The input-set identity and hashes are pinned at creation and resolved
again at validation, generation, approval, and compilation. Default
revisions keep their original dependency shape. An unavailable or changed
historical mount never falls back to default.

The demo set is mounted locally at
`storage/app/ems-inputs/sinipian-historical`. The isolated scoped run
`fafa3968-3115-494b-adf2-2a8ac9437e7d` produced full-face demo approval
and three packages bound to the exact PDF. The original live approved
bundle re-verified against the default set with its prior hash.
The test suite passed (99 tests, 550 assertions), as did the frontend build.
Browser acceptance of the new revision flow remains pending.

## Sinipian Full-Face Approval and Package Binding

The isolated named historical run generated the full-face OBT for cluster
10270021 after matching all nine validated contests against the pinned
reference dataset. The scenario verified both pages, 254 unchecked controls,
and deterministic rendering. EMS checked widget identities, limits, and
page assignments, recorded `approved_demo`, and compiled 0066A, 0067A and
0068A. Each persisted package binds the full-face PDF hash
`6f852149f41feec9c0c98896eb935761e1e60b5dd85eea89e82efa7f37da43e0`.
Original approved bundle hashes were unchanged. The live workspace demo
remains preview-only. EMS tests: 98 passed; qpdf structural check passed.

## Sinipian Full-Face Demo Generation

ADR-0004 registers BDT-2025-NATIONAL-ELECTIONS v1.0.0 in the named workspace
for the validated 2025NLE Sinipian demonstration cluster 10270021 only.
This path produces a new reference-comparison run, not an approvable OBT or
precinct package. The structured production-intended path is unchanged.

The local EMS service generated run `d57a5467-46c4-4882-87a9-78ad87749fca`.
The scenario verified nine contests, 254 unchecked controls, mapping
integrity, and deterministic output. Both independently rasterized pages
matched the mounted demo reference. The original approved PDF and its
inspection and approval records were unchanged. Safari failed on a PDF.js
runtime primitive, so the comparison now serves independently rendered,
hash-checked PNG pages with a synchronized page selector. Both pages were
verified side by side in Safari. The original PDFs are still linked.

Local inputs are mounted in `storage/app/ems-inputs/sinipian-full-face`:
the pinned artifact manifest, BDT JSON and template PDF, Santa Teresita
style JSON, and Sinipian mapping JSON. The ballot-pdf renderer directory
must contain the reference Python scripts, activation-control script,
and installed Node dependencies. Set `EMS_REFERENCE_DEMO_PYTHON` to an
interpreter with the renderer dependencies, and optionally set
`EMS_REFERENCE_DEMO_PATH` to locate Node, qpdf, and pdftoppm.
Render the mounted reference with `pdftoppm -scale-to 1800 -png` and place its
two matching pages beside the reference PDF as `sinipian-page-1.png` and
`sinipian-page-2.png`. EMS verifies both images against the configured hashes.

## Sinipian Reference Ballot Face

The named workspace displays a mounted, hash-pinned two-page demonstration
reference for 2025NLE cluster 10270021. The PDF lives under
`storage/app/ems-inputs/ballot-faces/sinipian-10270021-demo.pdf`. It is not
an electoral source or generated review bundle and cannot be approved or
compiled from this view. Browser acceptance rendered both pages; the feature
test verifies exact served bytes and rejection after tampering. The frontend
build passed.

## Bounded BDT Versioning

Live browser acceptance confirmed Generate is disabled until a design is
selected. ADR-0003 adds administrator-only, election-scoped design versions
with an allowlisted contest-heading background and an audit event. Operators
can select the new version for a new review bundle. Saving a design never
updates prior PDFs, mappings, or approvals. Local MySQL migration applied.

Administrator browser acceptance: saved blue v1.0.1 on the synthetic Santa
Teresita revision, rendered the blue heading, and reopened the legacy approved
OBT with matching PDF and mapping hashes and unchanged approval. The new
preview was not approved. Mounted candidate and jurisdiction inputs are still
synthetic; an independently reviewed electoral source bundle is required for
the next non-demo run.

## Explicit BDT Selection

The named workspace requires the operator to select a registered BDT version.
Missing or unknown design hashes are rejected before reserving a generation run.
The chosen ID, version, and hash are recorded in the generation event and linked
to the review request, style, mapping, and manifest. Existing bundles and the
legacy demo/CLI paths remain compatible.

The bundled Santa Teresita design is the only available choice. Design editing,
additional versions, and live browser acceptance remain pending. The compilation
feature suite passed (74 tests, 388 assertions).

## BDT Extraction: 2026-11-17

Completed the first structured BDT extraction from the synthetic Santa Teresita
layout: `santa-teresita-a4` version `1.0.0`. The package owns the versioned JSON
definition, readonly BDT model and renderer. EMS composes the new container-bound
`BallotDesignApplier` / `ApplyBallotDesign` with existing generation/review actions.
No parallel generator or domain redesign was introduced.

The design defines election/ballot title slots, repeating contests/candidate rows,
pagination and reserved precinct/serial/QR regions on every page. Names become
fixed page text; selection checkboxes remain interactive. New bundles embed the
design definition and bind its ID/version/hash in mapping and manifest. Inspection
rejects changed or missing BDT identity before approval/binding. Existing reviewed
bundles are not rewritten. Named workspace generation uses the election revision
title; standalone CLI generation defaults to the election ID.

Validation: package PHP suite 21 tests / 109 assertions; renderer 7 Node tests;
EMS PHP suite 97 tests / 476 assertions; EMS frontend 9 tests; production build
passed (existing optional fontaine warning). Renderer tests cover multiple
contests, 70-candidate pagination, fixed labels versus interactive checkbox fields,
reserved regions, deterministic bytes, shared PHP/JS hashes and altered-version
rejection. Generated a new unapproved demonstration through `ems:obt:generate` in
`storage/app/ems/bdt-demonstrations/santa-teresita-v1-20261117`. qpdf passed and
Poppler visual inspection confirmed legible labels and non-overlapping reserved
regions. No live Acrobat/Nutrient interaction or physical print certification.

Commands: `composer reinstall 3neti/ballot-pdf --no-interaction --no-scripts`,
package `vendor/bin/pest --compact`, renderer `npm test`, EMS `php artisan test
--compact`, `npm test`, `npm run build`, Pint, `qpdf --check`, `pdftoppm`, and
`ems:obt:generate` with the existing synthetic source hash and `--demo`.

Next: operator design selection/version review and structured editing. Uploaded
PDF/raster backgrounds, a design approval registry and generalized layout editing
are not implemented. BDT status remains prototype, not official approval.
No architectural issues discovered during this iteration. No commit or push.

## Local PDF Preview Acceptance: 2026-11-15

Installed the approved `pdfjs-dist` 6.5.438 dependency. The OBT review now renders
the authenticated PDF endpoint in a read-only canvas with a locally bundled Vite
worker, page selection, loading/error states, retry and an original-PDF link.
No CDN or external document service is used. The original PDF and its hashes are
unchanged; preview does not execute ballot JavaScript or edit form fields.

Browser acceptance passed for the existing synthetic Santa Teresita bundle:
the demonstration label, senator contest and candidate checkbox rendered visibly;
compilation from that review completed and displayed cluster 10270021 with all
three constituent precincts, without a 504. This is a demonstration workflow
check, not official-data certification or physical printing acceptance.

Verification: `npm test` passed 9 tests (5 new PDF-response cases); `npm run build`
passed; `php artisan test --compact` passed 96 tests / 466 assertions. New tests
cover original bytes, authenticated request options, HTTP 504, expired-session
HTML, invalid PDF bytes and cancellation. Existing optional fontaine build warning
remains. No commit or push. No architectural issues discovered during this iteration.

## National POP Performance Follow-Up: 2026-11-15

Supersedes the compilation timeout result below. Fixed quadratic array copying
in the POP hierarchy's cluster traversal and refreshed the EMS mirrored package.
Cluster ordering, object identity and snapshot hashes are preserved. OBT review
and approved-input binding now reuse verified sources within each operation;
subsequent requests still verify inputs afresh. No persistent authority cache.

Approved OBT inspection measured 5.352 seconds locally. Browser compilation of
cluster 10270021 completed without a 504 and displayed all three constituent
precincts bound to the approved OBT. Embedded PDF preview remains blank in the
in-app browser, so complete visual acceptance is still pending. A locally bundled
PDF.js viewer is proposed, pending permission to add the dependency.

Verification: EMS suite 96 passed / 466 assertions; POP default suite 11 passed /
50 assertions (one opt-in test skipped); national workbook test 1 passed / seven
assertions under 256 MB, 6.91 seconds. Added traversal regression coverage for
ordering, mode filtering, object identity and unchanged snapshot identity.

Commands: `composer reinstall 3neti/project-of-precincts --no-interaction --no-scripts`,
`php artisan test --compact`, `vendor/bin/pest --compact`, and
`RUN_LARGE_POP_TEST=1 php -d memory_limit=256M vendor/bin/pest tests/Feature/PopImporterTest.php --group=large-fixture --compact`.

No architectural issues discovered during this iteration. No commit or push.

## Browser Acceptance: 2026-11-15

Final outcome: PARTIAL PASS, not complete operator acceptance. Login, revision
creation, source import, validation/freeze, OBT generation and demonstration
approval were exercised in the browser. Compilation first exceeded PHP's default
30-second limit. After a bounded local 180-second override, all three constituent
precinct artifacts were produced, but nginx returned HTTP 504 before the browser
received the completed response. Do not represent artifact existence as browser
workflow success. Prepared outputs reference PDF hash
`ac87a37e5bbee2b44f1d36d2f8f67301fbbe0ac1232e91fdf6c0e63d820b3a50`.

Next blocking work: remove repeated national-snapshot hydration/hashing from the
synchronous request path, or design a durable background compilation/status flow.
Do not merely extend server timeouts indefinitely. The embedded PDF viewer also
requires a verified viewing/fallback path. These remain operational acceptance gaps.

Final regression result after the execution-limit configuration addition:
96 tests / 466 assertions passed; Pint and whitespace checks passed. Six new cases
cover bounded, absent and invalid execution-time configuration. No commit/push.

Authenticated as the locally provisioned administrator. Browser-created revision
1 imported the synthetic source and froze successfully. Generation exposed a
Herd PHP-FPM PATH mismatch (`proc_open` could not launch Node). Configured
`EMS_OBT_NODE` with the absolute installed executable; preserved revision 1's
`recovery_required` record. Revision 2 repeated import/validation and generated
bundle `a5c0ee741b8d174a60f7f83009bfd1da15d211eb4aa213f6292b54ed673cb630`.

PDF structural validation passed with qpdf; independent Poppler rendering showed
the expected demonstration heading, one synthetic senator choice, and reserved
QR area. Mapping is one-to-one to `SEN-001`. The embedded PDF viewer remained blank
in the Codex in-app browser, with no console errors. Embedded-viewer visual
acceptance is therefore NOT passed. The demonstration approval reference records
independent rendering rather than implying browser PDF inspection succeeded.

Observed limitation: repeated national POP hydration creates long waits during
validation/generation/review. Keep caching request-scoped and hash-aware when
optimizing; do not introduce process-wide stale input authority.

Pre-timeout-change regression suite: 90 tests / 460 assertions passed. Dedicated renderer-failure
test: 1 test / 5 assertions passed. No application code changed in this check;
local executable configuration and documentation were updated at that point.
The subsequent bounded execution-limit change is described above. No commit/push.

## Local Activation: 2026-11-15

Activated MySQL `ems_authoring` with a dedicated database-scoped account and
named access mode; all four migrations passed. Existing SQLite data and release
artifacts were preserved. Mounted input verification passed. Herd browser check
confirmed the email/password login replaces the token gate. First administrator
password setup and authenticated browser walkthrough remain pending user sign-in.
No credentials were committed. Synthetic cluster 10270021 import fixture prepared
for visual testing; no official source approval or complete browser-pass claim.
See [activation setup](EMS_AUTHORING_SETUP.md). No commit or push performed.

Earlier activation-state descriptions below are historical.

## Current: Named MySQL Authoring Slice

2026-11-15: implemented scoped named accounts, private CLI provisioning, working
revisions, append-only source imports, package validation, frozen revisions,
generation reservation/recovery status, and the existing OBT preview/approval/
prepared-package path. The utilitarian workspace is `/ems/workspace`.

Administrator: create/import and reviewer capabilities. Reviewer: validate/approve
and operator capabilities. Operator: view/generate/prepare. Current configured
election membership and active account checks apply server-side. Named mode does
not accept legacy token access or bypasses through legacy write endpoints.
Self-approval by administrators is permitted in this bounded slice; dual control
is not claimed. English is the only implemented rendering language.

MySQL 8.0.33 was tested using isolated `ems_authoring_test_20261115`, not the live
database. Live configuration and accounts are unchanged. Lester Hurtado's account
must be created with a private password after explicit activation. See
[setup](EMS_AUTHORING_SETUP.md) for commands, recovery boundaries and limitations.

No package-domain or AES changes. No production commissioning or TOR parity claim.
Verification: 90 PHP tests / 460 assertions passed on both SQLite and MySQL 8.0.33;
four existing frontend tests passed; production build and whitespace checks passed.
Commands: `php artisan test --compact` (default and isolated MySQL configuration),
`npm test`, `npm run build`, `vendor/bin/pint --dirty --format agent`,
`git diff --check`. Build retains the optional fontaine warning.
HTTP/Inertia integration tests cover the named login-to-approved-package workflow;
authenticated browser layout/viewer testing and concurrent-process crash injection
have not been performed. No production migration or password provisioning occurred.
No architectural issues discovered during this iteration. Changes are not committed.

Next: activate named mode, perform authenticated visual acceptance with a reviewed
bounded source, then implement operator recovery tooling before wider rollout.

Earlier entries below describe historical iterations, not the latest activation state.

## Design Update: Database and Unified Workspace

2026-11-15: documented ADR-0002, proposed relational data model and operator
workspace. MySQL is the first selected backend, not a TOR-exclusive vendor
mandate. Future PostgreSQL/Oracle adapters require backend qualification.
The ADR defines mutable authoring versus immutable release authority and
cross-store publication/recovery. Package ownership and OBT workflow are retained.

No code, dependencies, database configuration, migrations or UI changed in this
documentation pass. No database installed or switched. Prior test results below
are historical; only documentation whitespace/link checks apply to this update.
Next: review the proposed schema and role model, then the bounded MySQL authoring
slice described in ADR-0002. The documented architecture change is explicit,
not an implementation workaround.

## Current Iteration: OBT Review and Approved Binding

2026-11-15: implemented the source-mount, operator PDF preview, local approval and
approved-OBT compilation workflow. See [Workflow](OBT_REVIEW_WORKFLOW.md).

New files: ReviewObtWorkflow, EmsObtController, Ems/ObtReview.vue and workflow
documentation. Updated generator, verified inputs, compiler/resolver/summary,
input verifier, routes/config, capability catalog, compilation page and tests.

The approval fingerprint covers source, review request, PDF, mapping, resolved
style and manifest. Compilation records exact PDF/mapping/approval hashes and
rejects cross-cluster reuse. Demo approval cannot be presented as official
commissioning. No real reviewed source was mounted; the live page shows an empty
source list until operators supply one. Existing placeholder compilation remains
a separate legacy prototype path, not evidence of approved OBT production.

Validation: 80 PHP tests / 386 assertions passed; four existing frontend tests
passed; production build passed (existing optional fontaine warning). Pint applied.
Commands: php artisan test --compact; npm test; npm run build;
vendor/bin/pint --dirty --format agent; git diff --check.
Boost documentation lookup failed due DNS. Herd browser check reached login;
authenticated UI/viewer interaction remains untested manually. HTTP/Inertia tests
cover the new workflow using synthetic data. No package repositories changed.

Next: provision one genuinely reviewed electoral source and real candidate/rule
inputs, perform visual operator acceptance, then signed export/offline validation.
No architectural issues discovered during this iteration. Changes uncommitted.

## Previous Iteration: Jurisdiction and Renderer Prerequisite

2026-11-15: implemented the accepted ADR prerequisite across election-rules,
ballot-pdf and EMS. Source bytes are hash-verified; explicit assignments bind to
an approved POP snapshot; scoped contest instances remain separate from offices.
EMS validates candidate membership/status/office/jurisdiction and renders real
fillable OBT review bundles through a reusable package port.

Source verification no longer requires a placeholder OBT. Existing compilation
routes remain unchanged. The new ems:obt:generate CLI writes PDF, mapping, resolved
style and manifest, refuses overwrites and labels output generated_review_required.

See [Prerequisite implementation](JURISDICTION_OBT_PREREQUISITE.md) for commands,
contracts, tests and limitations. Official jurisdiction data, operator-facing
review/approval and approved-bundle package binding remain next. No additional
architectural deviation was introduced. Changes remain uncommitted.

Latest verification (2026-11-15): EMS 66 tests / 302 assertions; election-rules
20 tests / 30 assertions; ballot-pdf 20 tests / 104 assertions; renderer four
Node tests; frontend four tests; production build passed. Generated PDF visual
inspection and qpdf --check passed. Real Acrobat/Nutrient interaction was not
tested. Formatting and git diff --check passed in all three repositories.

Commands: package vendor/bin/pest --compact; php artisan test --compact;
renderer npm test; EMS npm test and npm run build; qpdf --check; Pint;
Composer dependency update/reinstall and renderer npm install --ignore-scripts.
Boost SearchDocs was attempted but unavailable due DNS resolution.

## Previous Iteration: OBT Prerequisite Review

2026-11-14: jurisdiction-specific ballot-style/OBT implementation paused at the
architecture decision gate. No executable application or package code changed
in this iteration; no OBT was generated.

Inspection confirmed that POP lacks electoral district assignments, election-
rules lacks jurisdiction applicability relations, and the existing ballot-PDF
Manila overlay is not a reusable OBT generator. Candidate locality/district
metadata cannot safely substitute for precinct jurisdiction authority.

Created
[ADR-0001](architecture/decisions/ADR-0001-jurisdiction-applicability-before-obt-generation.md)
with the problem, context, current architecture, proposed change, alternatives,
consequences and recommendation. Status: proposed, not accepted.

Next: agree on explicit source-backed jurisdiction/applicability contracts and
the reusable renderer boundary; implement and test those prerequisites, then
resume the intended bounded OBT slice.

Validation: documentation whitespace check only. No implementation tests were
rerun for this documentation-only iteration. The results below belong to the
previous completed foundations slice, not to OBT production.

## Completed Slice

2026-11-14: EMS action foundations and real-package integration.

- Seven EMS contracts cover verification, approved jurisdiction lookup, mounted
  style binding, precinct compilation, typed batch compilation, storage, and
  the twelve-action capability catalog.
- Laravel binds actual package repositories and the precinct-package builder.
  Candidate/rule validation uses the installed package domain models and
  compatibility service.
- Controllers and commands depend on contracts. Existing concrete entry points
  and batch array responses remain compatible.
- Exact cluster selection, ambiguous precinct rejection, lexical member order,
  source provenance, prepared manifests, repeat reuse and conflict refusal remain.
- Unavailable operations throw CapabilityUnavailable. No fake OBT, commissioning,
  production, or audit success is returned.
- Readable and JSON capability reports are available through ems:capabilities.
- No package-domain changes or AES application changes were made.

See [Action Foundations](EMS_ACTION_FOUNDATIONS.md) for operation ownership,
the twelve-action matrix, installed package references, and integration examples.

## Verification

| Check | Result |
|---|---|
| Full EMS PHP suite | 56 passed, 279 assertions |
| Frontend reference-display regression suite | 4 passed |
| Vite production build | Passed |
| PHP formatting | Applied |
| Git whitespace check | Passed |
| Capability CLI, including JSON mode | Passed |

Tests cover real package model construction, candidate membership and office
compatibility, inactive/withdrawn/tentative rejection, duplicate codes, invalid
contest limits, approved snapshot requirements, source absence, election identity,
stable hashes, content sensitivity, unknown/ambiguous identifiers, exact cluster
membership, operational mode, repeated/conflicting artifacts, batch results,
manifest completeness, CLI, and authenticated Inertia flows.

Default tests use small synthetic filesystem fixtures. The national workbook
import was not rerun: it belongs to project-of-precincts and remains opt-in via
RUN_LARGE_POP_TEST=1 with --group=large-fixture. National snapshot hydration in
EMS still uses its configured increased memory allowance.

No real-browser manual workflow, PDF viewer, physical printer, or production
dataset certification was performed in this slice. Frontend tests exercise the
existing bounded reference display; they do not certify its legal authority.

## Commands Executed

From the EMS application root:

- php -v; composer -V; composer show --direct (separate commands)
- composer require laravel/boost --dev --no-interaction
- php artisan boost:install --no-interaction
- Boost SearchDocs through boost:execute-tool (network lookup failed)
- php artisan test --compact tests/Feature/EmsCompilationTest.php
- php artisan test --compact
- php artisan ems:capabilities --json
- npm test
- npm run build
- vendor/bin/pint --dirty --format agent (with intended source paths)
- git diff --check

The original repository instructions required Boost installation. Its installer
updated agent guidelines and generated development-tool configuration. Codex skill
and MCP configuration writes were blocked by sandbox permissions. Boost's remote
documentation lookup failed DNS resolution; installed framework source was
inspected instead. This does not prevent the EMS tests or commands from running.
Vite retains a non-fatal optional fontaine warning.

## Known Limitations

- The catalog is an implementation inventory, not an executable generic bus,
  operator authorization mechanism, or live input-readiness check.
- Mounted OBT hashes are syntax-checked, not checked against actual PDF bytes.
- Ballot styles are supplied and context-bound, not derived nationwide.
- Current mounted demonstration rules/candidates and OBT remain synthetic.
- Output is prepared JSON, not signed/encrypted commissioned deployment media.
- Existing filesystem persistence is not a transactional bundle store or
  concurrent-writer/crash-recovery guarantee.
- Compilation reports are not a comprehensive audit trail.
- Device assignment, production accounting, broader approvals, routing,
  supersession and document generation remain explicitly unavailable.
- Existing human-readable geographic/reference displays do not authorize routes.

## Next Slice

Bounded jurisdiction ballot-style resolution followed by actual OBT generation,
preview, approval and verified PDF/mapping binding. Integrate ballot-pdf only
through an appropriate reusable generation contract.

No architectural issues discovered during this iteration.

Changes are not committed or pushed by this iteration.
