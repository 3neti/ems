# Named EMS Authoring Setup

For the historical Sinipian workflow, mount only demonstration fixture
`rules/2025NLE/rules.json` and `candidates/2025NLE/candidates.json` under
`storage/app/ems-inputs/sinipian-historical`. Keep the default mounts unchanged.
Create a demonstration revision with **Sinipian historical demonstration**
selected, import the hash-pinned jurisdiction JSON for cluster 10270021,
validate it, then select the full-face demo BDT. The resulting OBT follows
the named reviewer approval and prepared-package flow.

Implemented 2026-11-15. This is a bounded local workflow, not commissioned election infrastructure.

## Activation

Keep the current installation in legacy mode until a separate MySQL database is
created and its credentials are configured. Do not reuse a test database.

1. Create an empty `ems_authoring` database using the local database administrator.
2. Configure `.env`: `DB_CONNECTION=mysql`, the database host/port/name and a
   dedicated database user's credentials. Set `EMS_ACCESS_MODE=named`.
3. Run `php artisan config:clear` and `php artisan migrate`.
4. Create the first account; the command prompts privately for its password:

```bash
php artisan ems:operator:create lester@3neti.com "Lester Hurtado" --role=administrator
```

5. Open `http://ems.test/ems/operator/login`, then `/ems/workspace`.

The command refuses existing users rather than silently resetting passwords or
elevating privileges. Election membership defaults to `EMS_ELECTION_ID`. Passwords
must contain at least 12 characters. Never place a password in command arguments.

## Bounded Workflow

Create an English-language working revision, upload jurisdiction JSON (UTF-8,
maximum 2 MiB) with its exact SHA-256 and source references, validate and freeze,
generate an OBT, review its actual PDF and mapping, approve its fingerprint, and
prepare the approved-OBT-bound package. Existing package validators remain authoritative.
POP, rules, candidates and geographic reference inputs remain filesystem-mounted;
this slice does not introduce their SQL editing interfaces.

Each import appends original source bytes and advances an optimistic revision
version. A successful validation freezes the revision; corrections require a new
revision. Dependencies and revision/source metadata are bound into generated
review evidence. Changes fail validation rather than silently substituting data.

## Recovery and Limits

SQL generation reservation precedes filesystem publication. Completion is recorded
after publication. Failures remain `recovery_required`; interrupted reservations
remain `generating`. Both block further generation on that revision. An operator
must inspect SQL and filesystem evidence; there is no automatic orphan promotion
or recovery command yet. SQL and filesystem writes are not one atomic transaction.
Likewise, immutable filesystem approval and its SQL audit event are not atomic;
inspect the approval artifact if audit persistence fails.

Audit events are append-only through application operations, not protected from a
database administrator. Account administration, dual control, signed releases,
backup/restore qualification, full recovery tooling and national-scale editing
remain future slices. Local approval is not COMELEC authorization. Existing
synthetic inputs do not become official electoral data through this workflow.

Local activation completed on 2026-11-15: `.env` now selects `ems_authoring`
on MySQL, with a dedicated database-scoped account and `EMS_ACCESS_MODE=named`.
All migrations ran successfully. Existing SQLite data and filesystem artifacts
were preserved. `APP_URL` is `http://ems.test`; the named email/password login
was verified in the browser. Credentials remain in ignored local configuration.

The first administrator has completed private provisioning and sign-in.
Browser validation reached a frozen source revision. The first OBT attempt exposed
a Herd PATH issue: `node` was unavailable to PHP's process launcher. Local
`EMS_OBT_NODE` now names the absolute Herd Node executable. Keep this setting
aligned with the installed Node version; a terminal PATH is not a PHP-FPM PATH.
The failed revision/run is retained as `recovery_required`, not silently reset.
The browser retry uses a new demonstration revision.

The national-snapshot compilation also exceeded PHP's default 30-second CPU
execution allowance. The local installation now opts into
`EMS_EXECUTION_TIME_LIMIT=180`. The application accepts only positive integer
overrides up to 300 seconds; unset/invalid values preserve PHP's existing limit.
This is a bounded deployment workaround, not a performance optimization. Full
POP hydration and repeated hashing still require optimization before rollout.
The retry produced all three packages but still returned nginx HTTP 504 to the
browser. Raising PHP's allowance does not change the web server timeout and is
not sufficient for end-to-end acceptance. Do not keep raising limits as a
substitute for request-path optimization or durable background job handling.
The synthetic import fixture for the browser walkthrough is
`storage/app/ems-inputs/electoral-sources/browser-demo-20261115/source.json`,
SHA-256 `bf64dd991a59e880549f64e22dd0b10c7239b688b827f5602ebd9fb0dc0e492c`.
It uses cluster `10270021` and one development candidate; it is not an official
or complete electoral source. Do not approve it as production data.

The isolated `ems_authoring_test_20261115` database is disposable test data only.
