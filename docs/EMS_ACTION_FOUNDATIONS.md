# EMS Action Foundations

Updated 2026-11-15: jurisdiction-specific resolution and real OBT review generation
are now available through the [prerequisite contracts and CLI](JURISDICTION_OBT_PREREQUISITE.md).
The original mounted compilation path still has its documented OBT limitations.

## Capability Boundary

2026-11-17: `generate-obts` now exposes `apply-versioned-bdt`. The EMS-owned
`BallotDesignApplier` interface binds to `ApplyBallotDesign`; the existing
`GenerateJurisdictionObt` action composes it with the package `ObtRenderer`.
The design definition and PDF layout remain owned by `3neti/ballot-pdf`.
New review bundles bind `santa-teresita-a4` version `1.0.0` and its canonical hash.
Review validates this binding before approval or compilation; existing legacy
bundles are preserved and explicitly identified as lacking a BDT binding.
Named authoring supplies the revision title to the election-title merge slot.
The CLI defaults that slot to election ID. Candidate content and limits are not
editable template parameters. A visual designer and PDF/raster upload modes remain
deferred; this is one version-pinned structured prototype design.

Run `php artisan ems:capabilities` or `php artisan ems:capabilities --json`.
The latter emits `ems-capabilities.v1`. This is a static implementation inventory,
not a runtime health check, authorization decision, or compliance certificate.
Use input verification separately to check mounted data.

| Action ID | Supported operations | Limitations |
|---|---|---|
| `define-election` | `read-configured-identity` | Election editing, dates and language commissioning are unavailable. |
| `organize-jurisdictions` | `read-approved-snapshot`, `lookup-cluster`, `lookup-precinct` | Imports and approval ceremonies are not exposed by this EMS scaffold. |
| `register-contests-candidates` | `read-registries`, `validate-compatibility` | Editing and source candidate ingestion are unavailable. |
| `resolve-ballot-styles` | `bind-mounted-style`, `resolve-jurisdiction-content` | Explicit reviewed assignments required; mounted OBT checks remain unchanged. |
| `generate-obts` | `apply-versioned-bdt`, `generate-review-bundle`, `preview-obt` | One structured prototype BDT; no uploaded backgrounds, visual editor or commissioned distribution. |
| `review-approve` | `read-pop-approval`, `approve-obt-local`, `bind-approved-obt` | Local attestation, not official commissioning authority. |
| `manage-ballot-production` | None | Serial allocation, FTS production, replacement and reprint accounting are unavailable. |
| `configure-devices-operators` | None | No device or election-role provisioning; local login is not election-role authorization. |
| `configure-reports-destinations` | None | Existing geographic/reference display is not an approved routing or report configuration service. |
| `commission-export` | `compile-precinct`, `compile-cluster`, `compile-batch` | Prepared JSON artifacts only; no signing, encryption, or commissioning. |
| `manage-changes` | None | Dependency-driven amendment, regeneration and supersession are unavailable. |
| `account-audit` | `record-compilation-manifest` | Compilation reports only; no comprehensive audit, custody, backup or media accounting. |

All actions are partial or unavailable. `ActionCapabilities::requireOperation`
returns a descriptor only for a listed operation; all other requests throw
`CapabilityUnavailable` without I/O. It is a guard, not a generic action dispatcher.
No execute endpoints or fabricated business DTOs exist for future capabilities.

## Executable Contracts

Interfaces live in `App\Ems\Contracts`; implementations are container-bound
in `AppServiceProvider`.

| Interface | Implementation and result |
|---|---|
| ElectionInputVerifier | VerifyElectionInputs returns VerifiedElectionInputs containing real package models. |
| JurisdictionLookup | ApprovedJurisdictionLookup returns ClusteredPrecinctDto from the supplied approved snapshot. |
| MountedBallotStyleResolver | ResolveMountedBallotStyle returns BallotStyleResolutionDto; validates style and exact precinct/cluster membership. |
| PrecinctCompiler | CompilePrecinctPackage returns CompilationArtifact, or a sorted list for a cluster. |
| BatchCompiler | compile returns readonly BatchCompilationResult; execute preserves the legacy array response. |
| CompilationStore | PersistCompilationArtifact returns prepared artifacts and records input/package hashes. |
| ActionCapabilities | EmsActionCapabilities returns twelve readonly ActionCapability descriptors. |

Existing concrete service constructors remain usable for compatibility. Normal
HTTP/CLI dependency injection uses the interfaces. Optional constructor defaults
preserve existing direct callers; they are not alternate domain implementations.

Snapshot and reference repositories use the packages' own interfaces. The package
PrecinctPackageBuilder is bound to BuildPrecinctPackage. CandidateRegistry,
ElectionRules and CheckRuleSetCompatibility enforce candidate/contest rules.
No package checkouts were modified; no Laravel types were added to package domains.

Jurisdiction lookup receives its snapshot per call. It is never a singleton
holding election state. Repeated established precinct IDs fail unless a unique
cluster is explicitly selected. Cluster compilation creates one existing v1
package per established member, preserving deterministic lexical order.
The mounted-style resolver is not a nationwide ballot-style composition engine.

## Integration Example

```php
$inputs = app(\App\Ems\Contracts\ElectionInputVerifier::class)->execute();
$cluster = app(\App\Ems\Contracts\JurisdictionLookup::class)
    ->cluster($inputs->pop, '10270021');
$artifacts = app(\App\Ems\Contracts\PrecinctCompiler::class)
    ->executeCluster($cluster->clusteredPrecinctId);
```

Use IDs belonging to the mounted snapshot. Existing commands and authenticated
operator routes remain unchanged. Batch/legacy CLI compilation still accepts
established precinct IDs and rejects ambiguous values.

## Dependencies and Reproducibility

Installed package references inspected for this iteration:

- project-of-precincts: 9f21d1b
- election-rules: bc27297
- candidate-registry: 86f20c6
- philippine-reference-data: 0a2082e

Composer path repositories use copies (`symlink: false`). A checkout change is
not automatically installed; deliberately update dependencies and rerun tests.
The composer lock remains the installed dependency authority.

Package canonical hashes are reused. JSON object-key order does not change
input identity; candidate/contest arrays retain their package-defined ordering.
Prepared package hash and legacy manifest serialization are preserved.
Repeated identical compilations reuse artifacts; conflicting stored package
bytes are refused. This does not guarantee crash recovery, atomic bundles,
concurrent writer safety, signature authenticity, or immutable storage hardware.

## Next Slice

Provision genuinely reviewed electoral sources for one bounded jurisdiction and
complete operator visual acceptance. OBT generation, local preview/approval and
verified PDF/mapping binding now exist; see [workflow](OBT_REVIEW_WORKFLOW.md).
The legacy placeholder path remains explicitly separate.
