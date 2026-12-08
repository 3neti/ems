# Jurisdiction and OBT Prerequisite

Implemented 2026-11-15 following ADR-0001 authorization.

## Flow

```text
Source bytes + independently supplied expected hash and review metadata
  -> LoadJurisdictionConfiguration (election-rules)
  -> exact approved POP cluster / mode validation (EMS + POP)
  -> explicit applicable contests (election-rules)
  -> candidate membership, office, status and jurisdiction checks (EMS + registry)
  -> immutable resolved OBT definition
  -> ObtRenderer (ballot-pdf)
  -> generated_review_required bundle
```

ElectionSourceVerifier::sources() reads existing package registries without
requiring an OBT. The old ElectionInputVerifier::execute() still requires its
mounted OBT manifest for backwards compatibility. That old workflow is not
automatically switched to the newly generated bundle.

JurisdictionStyleResolver accepts real package objects and returns ResolvedObtStyle.
Style identity binds resolved content, label, rendering profile, POP/registry and
jurisdiction-configuration hashes. Identical content under the same input authorities
can share a style across clusters. An applicability source/version change invalidates
the identity. A generated style never silently replaces a mounted style.

The jurisdiction configuration contains the scoped contest rules used for generation.
Legacy rules.json remains loaded and compatibility-checked for current mounted
workflows; the new instance-specific configuration is the explicit additional rule
input, with its own hash. Office codes and contest instance IDs remain distinct.

## CLI

```sh
php artisan ems:obt:generate CLUSTER-ID /path/jurisdictions.json /path/new-review-bundle \
  --sha256=EXPECTED_SOURCE_SHA256 \
  --reference=SOURCE_REFERENCE \
  --source-version=SOURCE_VERSION \
  --label='Review ballot' \
  --source-status=reviewed_demo --demo
```

Use independently reviewed source metadata. The example uses demonstration mode;
--source-status=approved is an asserted input status, not authenticated official
approval. No command here signs or approves the output.

The command uses existing configured POP, candidate, rule and geographic mounts.
EMS_OBT_NODE may specify an absolute Node binary for Herd or constrained environments.
Run npm ci --ignore-scripts in vendor/3neti/ballot-pdf/renderer after Composer install
if its local node_modules is absent. The core PHP package remains vendor-independent.

## Bundle

- obt.pdf: real blank fillable PDF, with review/demonstration labeling.
- mapping.json: exact contest/candidate/field correspondence and page bounds.
- style.json: resolved definition and explicit candidate order.
- manifest.json: source identities and actual PDF/mapping SHA-256 values.

Generation verifies expected mapping membership before publication. A sibling
staging directory and local publication lock prevent a concurrent overwrite through
this implementation. Existing destinations are refused, not reused or replaced.
This is review-bundle publication, not WORM or signed deployment commissioning.

## Boundary and Limitations

No real COMELEC district-assignment dataset was inferred or created. Regression
fixtures are synthetic. Hashes prove byte identity, not legal source authenticity.
Coverage checks apply only to declared jurisdictions and cannot prove omitted
offices or candidates were legally unnecessary.

The first profile requires one jurisdiction ID per type per cluster; mixed
clusters need finer-grained assignments in a reviewed later profile. Province
contest membership uses explicit source lists; the current registry has no
province-code field for an additional independent cross-check.

The CLI prerequisite is complete. The parent operator-facing OBT slice is not:
preview/review/approval UI, actual source provisioning, approved-bundle-to-package
binding, signing and deployment remain next work. Existing compilation still
documents its placeholder OBT behavior.

## Tests and Results

- election-rules: 20 tests, 30 assertions.
- ballot-pdf: 20 tests, 104 assertions (including three new renderer-port tests).
- EMS: 66 tests, 302 assertions.
- Node renderer: four tests.
- EMS frontend regression suite: four passed; production build passed.
- Generated synthetic PDF: visually inspected and qpdf --check passed.
- Acrobat/Reader/Nutrient live interaction and printing: not tested here.

New package sources are local uncommitted changes. Composer path repositories
copy files and may retain the previous commit reference; a reinstall was required
to refresh them. Commit/release the package changes and refresh lock references
before treating another checkout's build as reproducible.
