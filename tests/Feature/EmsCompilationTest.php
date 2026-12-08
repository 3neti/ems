<?php

use App\Ems\Authoring\AuthoringStore;
use App\Ems\Authoring\ElectionAuthoring;
use App\Ems\Compilation\BatchCompilationResult;
use App\Ems\Compilation\CompilePrecinctPackage;
use App\Ems\Compilation\CompilePrecinctPackageBatch;
use App\Ems\Compilation\PersistCompilationArtifact;
use App\Ems\Contracts\BatchCompiler;
use App\Ems\Contracts\ElectionInputVerifier;
use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Contracts\JurisdictionLookup;
use App\Ems\Contracts\JurisdictionStyleResolver;
use App\Ems\Contracts\MountedBallotStyleResolver;
use App\Ems\Contracts\PrecinctCompiler;
use App\Ems\Inputs\VerifiedElectionInputs;
use App\Ems\Inputs\VerifyElectionInputs;
use App\Ems\Obt\GenerateJurisdictionObt;
use App\Ems\Obt\ReviewObtWorkflow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use LBHurtado\CandidateRegistry\Domain\Candidate;
use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Application\LoadJurisdictionConfiguration;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\ElectionRules\Domain\Jurisdiction\JurisdictionConfiguration;
use LBHurtado\ProjectOfPrecincts\Data\BallotStyleResolutionDto;
use LBHurtado\ProjectOfPrecincts\Data\BarangayDto;
use LBHurtado\ProjectOfPrecincts\Data\ClusteredPrecinctDto;
use LBHurtado\ProjectOfPrecincts\Data\LocalityDto;
use LBHurtado\ProjectOfPrecincts\Data\OperationalGroupDto;
use LBHurtado\ProjectOfPrecincts\Data\PollingPlaceDto;
use LBHurtado\ProjectOfPrecincts\Data\PopDocumentMetadataDto;
use LBHurtado\ProjectOfPrecincts\Data\PrecinctDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;
use LBHurtado\ProjectOfPrecincts\Data\ProvinceDto;
use LBHurtado\ProjectOfPrecincts\Data\RegionDto;
use LBHurtado\ProjectOfPrecincts\Data\SourceRowReferenceDto;
use LBHurtado\ProjectOfPrecincts\Infrastructure\Storage\FilesystemProjectOfPrecinctsSnapshotRepository;

uses(RefreshDatabase::class);

function emsFixture(?array $clusters = null, string $status = 'approved'): array
{
    $root = sys_get_temp_dir().'/ems-fixture-'.bin2hex(random_bytes(5));
    $popRoot = $root.'/pop';
    $rulesRoot = $root.'/rules';
    $candidateRoot = $root.'/candidates';
    $obtRoot = $root.'/obt';
    $referenceRoot = $root.'/reference';
    $outputRoot = $root.'/output';
    foreach ([$rulesRoot, $candidateRoot, $obtRoot] as $path) {
        File::makeDirectory($path.'/TEST', 0770, true);
    }
    File::makeDirectory($referenceRoot.'/philippine-geography/2026.3', 0770, true);

    $source = new SourceRowReferenceDto('TEST', 2);
    $cluster = new ClusteredPrecinctDto('CP-001', [new PrecinctDto('P-001', 'CP-001', $source)], 100, PollingPlaceDto::derived('School A', 'TEST', 'P-001'), $source);
    $document = new ProjectOfPrecinctsDto(new PopDocumentMetadataDto('TEST', 'synthetic', '1', '2025-01-01', '2026-01-01T00:00:00+08:00', 'test', 'test', str_repeat('1', 64)), [new RegionDto('NCR', [new ProvinceDto('METRO MANILA', [new LocalityDto('MANILA', 'city', [new BarangayDto('Tondo', $clusters ?? [$cluster])])])])], [new OperationalGroupDto('overseas', 'OV', 'OV', [])]);
    $snapshot = new ProjectOfPrecinctsSnapshotDto($document, str_repeat('1', 64), str_repeat('2', 64), $status, []);
    (new FilesystemProjectOfPrecinctsSnapshotRepository($popRoot))->persist($snapshot);

    $rules = ['package_type' => 'election-rules', 'schema_version' => 'election-rules.v1', 'election_id' => 'TEST', 'scope' => 'national', 'contests' => [['contest_code' => 'MAYOR', 'title' => 'Mayor', 'maximum_selections' => 1, 'candidate_codes' => ['MAY-001'], 'scope' => 'local', 'display_order' => 1]]];
    $candidates = ['package_type' => 'candidate-registry', 'schema_version' => 'candidate-registry.v1', 'election_id' => 'TEST', 'source_reference' => 'CLC-TEST', 'candidates' => [['candidate_code' => 'MAY-001', 'ballot_name' => 'Mayor One', 'legal_name' => 'Mayor One', 'office_code' => 'MAYOR', 'party_code' => null, 'district_code' => null, 'locality_code' => 'MANILA', 'source_reference' => 'CLC-TEST', 'status' => 'active']]];
    $obt = ['package_type' => 'obt-manifest', 'schema_version' => 'obt-manifest.v1', 'election_id' => 'TEST', 'ballot_style_id' => 'STYLE-001', 'obt_sha256' => str_repeat('a', 64)];
    File::put($rulesRoot.'/TEST/rules.json', json_encode($rules, JSON_THROW_ON_ERROR));
    File::put($candidateRoot.'/TEST/candidates.json', json_encode($candidates, JSON_THROW_ON_ERROR));
    File::put($obtRoot.'/TEST/obt.json', json_encode($obt, JSON_THROW_ON_ERROR));
    File::put($referenceRoot.'/philippine-geography/2026.3/dataset.json', json_encode(['package_type' => 'philippine-reference-dataset', 'schema_version' => 'reference-dataset.v1', 'metadata' => ['dataset' => 'philippine-geography', 'version' => '2026.3', 'authority' => 'PSA', 'status' => 'official_derived', 'sourceReference' => 'synthetic', 'sourceSha256' => str_repeat('3', 64), 'retrievedAt' => '2026-01-01T00:00:00+08:00', 'license' => 'test'], 'records' => []], JSON_THROW_ON_ERROR));
    config(['ems.election_id' => 'TEST', 'ems.pop_root' => $popRoot, 'ems.rules_root' => $rulesRoot, 'ems.candidate_root' => $candidateRoot, 'ems.reference_root' => $referenceRoot, 'ems.reference_dataset' => 'philippine-geography', 'ems.reference_version' => '2026.3', 'ems.obt_root' => $obtRoot, 'ems.output_root' => $outputRoot]);

    return compact('root', 'snapshot', 'outputRoot');
}

it('allows verified input previews to be refreshed without losing the result', function (): void {
    emsFixture();
    $this->withSession(['ems.operator_authenticated' => true]);

    foreach (['post', 'get'] as $method) {
        $this->{$method}('/ems/compile/preview')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Ems/Compile', false)
                ->where('inputs.election_id', 'TEST')
                ->where('inputs.ballot_style_id', 'STYLE-001')
                ->missing('error'));
    }
});

it('requires operator authentication when refreshing a preview', function (): void {
    $this->get('/ems/compile/preview')->assertRedirect('/ems/operator/login');
});

it('verifies mounted inputs and compiles one immutable precinct package', function (): void {
    $fixture = emsFixture();
    $inputs = (new VerifyElectionInputs)->execute('TEST');
    $artifact = (new CompilePrecinctPackage(new VerifyElectionInputs, new PersistCompilationArtifact))->execute('P-001');

    expect($inputs->toArray()['election_id'])->toBe('TEST')
        ->and($artifact->package['precinct_id'])->toBe('P-001')
        ->and($artifact->package['rule_set_sha256'])->toHaveLength(64)
        ->and(File::exists($artifact->directory.'/precinct-packages/P-001.json'))->toBeTrue();
});

it('compiles a sorted batch and reports independent failures', function (): void {
    emsFixture();
    $batch = new CompilePrecinctPackageBatch(new CompilePrecinctPackage(new VerifyElectionInputs, new PersistCompilationArtifact));
    $result = $batch->execute(['P-002', 'P-001']);
    expect($result['successful'])->toBe(1)->and($result['failed'])->toBe(1)->and($result['results'][0]['precinct_id'])->toBe('P-001');
});

it('shows precinct location, cluster totals and candidates with the compilation', function (): void {
    emsFixture();
    $this->withSession(['ems.operator_authenticated' => true])
        ->post('/ems/compile', ['precinct_id' => 'P-001'])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Ems/Compile', false)
            ->where('result.summary.location.Barangay', 'Tondo')
            ->where('result.summary.polling_place', 'School A')
            ->where('result.summary.registered_voters', 100)
            ->where('result.summary.constituent_precincts', ['P-001'])
            ->where('result.summary.matching_clusters', 1)
            ->where('result.summary.contests.0.candidates.0.name', 'Mayor One')
            ->where('result.summary.source.row_number', 2));
});

it('compiles a unique cluster while preserving established precinct identity', function (): void {
    emsFixture();
    $this->withSession(['ems.operator_authenticated' => true])
        ->post('/ems/compile', ['clustered_precinct_id' => 'CP-001'])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Ems/Compile', false)
            ->where('result.summary.selection', 'cluster')
            ->where('result.summary.clustered_precinct_id', 'CP-001')
            ->has('result.packages', 1)
            ->where('result.packages.0.package.precinct_id', 'P-001')
            ->where('result.packages.0.package.clustered_precinct_id', 'CP-001'));
});

it('rejects an established precinct ID in the cluster field', function (): void {
    emsFixture();
    $this->withSession(['ems.operator_authenticated' => true])
        ->post('/ems/compile', ['clustered_precinct_id' => 'P-001'])
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Ems/Compile', false)
            ->missing('result')
            ->where('error', 'Clustered precinct ID must match exactly one cluster in the approved POP.'));
});

it('rejects an election identity mismatch before compilation', function (): void {
    emsFixture();
    $rulesPath = config('ems.rules_root').'/TEST/rules.json';
    $rules = json_decode(File::get($rulesPath), true, 512, JSON_THROW_ON_ERROR);
    $rules['election_id'] = 'OTHER';
    File::put($rulesPath, json_encode($rules, JSON_THROW_ON_ERROR));
    expect(fn () => (new VerifyElectionInputs)->execute('TEST'))->toThrow(RuntimeException::class, 'Input election identity mismatch.');
});

it('refuses unapproved and duplicate-cluster lookups', function (): void {
    $unapproved = emsFixture(status: 'validated_with_warnings');
    $lookup = app(JurisdictionLookup::class);
    expect(fn () => $lookup->cluster($unapproved['snapshot'], 'CP-001'))->toThrow(RuntimeException::class, 'approved POP');
    expect(fn () => $lookup->precinct($unapproved['snapshot'], 'P-001'))->toThrow(RuntimeException::class, 'approved POP');
    $duplicate = emsFixture([emsTestCluster('CP-001', ['P-001']), emsTestCluster('CP-001', ['P-002'])]);
    expect(fn () => $lookup->cluster($duplicate['snapshot'], 'CP-001'))->toThrow(RuntimeException::class, 'exactly one');
});

it('fails when the reference dataset is missing', function (): void {
    emsFixture();
    File::deleteDirectory(config('ems.reference_root'));
    expect(fn () => app(ElectionInputVerifier::class)->execute())->toThrow(RuntimeException::class, 'reference dataset is missing');
});

it('rejects an invalid mounted OBT hash or missing style', function (string $key, string $value, string $message): void {
    emsFixture();
    updateEmsJson(config('ems.obt_root').'/TEST/obt.json', function ($data) use ($key, $value) {
        $data[$key] = $value;

        return $data;
    });
    expect(fn () => app(PrecinctCompiler::class)->execute('P-001'))->toThrow(RuntimeException::class, $message);
    expect(File::exists(config('ems.output_root')))->toBeFalse();
})->with([['obt_sha256', 'not-a-hash', 'valid obt_sha256'], ['ballot_style_id', '', 'ballot_style_id']]);

it('captures every verified input identity in the prepared manifest', function (): void {
    emsFixture();
    $artifact = app(PrecinctCompiler::class)->execute('P-001');
    $inputs = app(ElectionInputVerifier::class)->execute();
    expect($artifact->manifest['inputs'])->toBe($inputs->toArray());
    expect($artifact->manifest)->toHaveKeys(['schema_version', 'precinct_id', 'inputs', 'package_sha256', 'status']);
    expect($artifact->manifest['package_sha256'])->toBe(hash('sha256', File::get($artifact->directory.'/precinct-packages/P-001.json')));
});

it('reports batch CLI failures while preserving successful artifacts', function (): void {
    $fixture = emsFixture();
    $path = $fixture['root'].'/precincts.txt';
    File::put($path, "P-999\nP-001\nP-001\n");
    $this->artisan('ems:precinct:compile-batch', ['precinct-list' => $path])->assertFailed();
    expect(File::directories(config('ems.output_root').'/TEST/compilations'))->toHaveCount(1);
});

it('preserves operational voting mode when binding a mounted style', function (): void {
    $fixture = emsFixture();
    $base = $fixture['snapshot'];
    $cluster = emsTestCluster('OV-1', ['OV-P1']);
    $document = new ProjectOfPrecinctsDto($base->document->metadata, [], [new OperationalGroupDto('overseas', 'OV', 'POST', [$cluster])]);
    $snapshot = new ProjectOfPrecinctsSnapshotDto($document, $base->sourceSha256, $base->mappingProfileHash, 'approved', []);
    $mounted = app(ElectionInputVerifier::class)->execute();
    $inputs = new VerifiedElectionInputs($mounted->electionId, $snapshot, $mounted->rules, $mounted->candidates, $mounted->obtHash, $mounted->ballotStyleId, $mounted->referenceData);
    $resolution = app(MountedBallotStyleResolver::class)->resolve($inputs, 'OV-P1', clusterId: 'OV-1');
    expect($resolution->mode)->toBe('overseas');
});

function updateEmsJson(string $path, Closure $change): void
{
    $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
    File::put($path, json_encode($change($data), JSON_THROW_ON_ERROR));
}

function emsTestCluster(string $id, array $precinctIds): ClusteredPrecinctDto
{
    $source = new SourceRowReferenceDto('TEST', 3);

    return new ClusteredPrecinctDto($id, array_map(fn ($precinct) => new PrecinctDto($precinct, $id, $source), $precinctIds), 200, PollingPlaceDto::derived('School B', 'TEST', $id), $source);
}

it('resolves real package models through the EMS interfaces', function (): void {
    emsFixture();
    $inputs = app(ElectionInputVerifier::class)->execute();
    expect($inputs->rules)->toBeInstanceOf(ElectionRules::class);
    expect($inputs->candidates->find('MAY-001')->isEligible())->toBeTrue();
    expect($inputs->pop->status)->toBe('approved');
    $cluster = app(JurisdictionLookup::class)->cluster($inputs->pop, 'CP-001');
    expect($cluster->registeredVoters)->toBe(100);
    $resolution = app(MountedBallotStyleResolver::class)->resolve($inputs, 'P-001');
    expect($resolution)->toBeInstanceOf(BallotStyleResolutionDto::class);
    $artifact = app(PrecinctCompiler::class)->execute('P-001');
    expect($artifact->manifest['status'])->toBe('prepared');
    expect(json_decode(File::get($artifact->directory.'/compilation-report.json'), true))->toBe($artifact->manifest);
});

it('rejects missing mounted inputs without producing output', function (string $root, string $file): void {
    emsFixture();
    File::delete(config('ems.'.$root).'/TEST/'.$file);
    expect(fn () => app(PrecinctCompiler::class)->execute('P-001'))->toThrow(RuntimeException::class, 'Required EMS input is missing');
    expect(File::exists(config('ems.output_root')))->toBeFalse();
})->with([['rules_root', 'rules.json'], ['candidate_root', 'candidates.json'], ['obt_root', 'obt.json']]);

it('rejects unapproved snapshots before producing artifacts', function (): void {
    emsFixture(status: 'validated');
    expect(fn () => app(ElectionInputVerifier::class)->execute())->toThrow(RuntimeException::class, 'No approved POP');
    expect(File::exists(config('ems.output_root')))->toBeFalse();
});

it('rejects unsafe election identities before filesystem lookup', function (string $id): void {
    emsFixture();
    expect(fn () => app(ElectionInputVerifier::class)->execute($id))->toThrow(RuntimeException::class, 'safe identifier');
})->with(['', '../TEST', '/TEST', "TEST\n"]);

it('rejects ineligible candidates through the real compatibility service', function (string $status): void {
    emsFixture();
    updateEmsJson(config('ems.candidate_root').'/TEST/candidates.json', function ($data) use ($status) {
        $data['candidates'][0]['status'] = $status;

        return $data;
    });
    expect(fn () => app(PrecinctCompiler::class)->execute('P-001'))->toThrow(RuntimeException::class, 'ineligible_candidate');
    expect(File::exists(config('ems.output_root')))->toBeFalse();
})->with(['inactive', 'withdrawn', 'tentative']);

it('rejects wrong-office and missing candidate codes', function (string $field, string $value, string $issue): void {
    emsFixture();
    updateEmsJson(config('ems.candidate_root').'/TEST/candidates.json', function ($data) use ($field, $value) {
        $data['candidates'][0][$field] = $value;

        return $data;
    });
    expect(fn () => app(ElectionInputVerifier::class)->execute())->toThrow(RuntimeException::class, $issue);
})->with([['office_code', 'SENATOR', 'office_mismatch'], ['candidate_code', 'OTHER', 'unknown_candidate_code']]);

it('rejects duplicate candidate codes using the package registry', function (): void {
    emsFixture();
    updateEmsJson(config('ems.candidate_root').'/TEST/candidates.json', function ($data) {
        $data['candidates'][] = $data['candidates'][0];

        return $data;
    });
    expect(fn () => app(ElectionInputVerifier::class)->execute())->toThrow(InvalidArgumentException::class);
});

it('rejects malformed contest limits using the package rules', function (): void {
    emsFixture();
    updateEmsJson(config('ems.rules_root').'/TEST/rules.json', function ($data) {
        $data['contests'][0]['maximum_selections'] = -1;

        return $data;
    });
    expect(fn () => app(ElectionInputVerifier::class)->execute())->toThrow(InvalidArgumentException::class);
});

it('keeps hashes stable across JSON key ordering and changes them for changed content', function (): void {
    emsFixture();
    $verifier = app(ElectionInputVerifier::class);
    $before = $verifier->execute()->toArray();
    foreach (['rules_root' => 'rules.json', 'candidate_root' => 'candidates.json'] as $root => $file) {
        updateEmsJson(config('ems.'.$root).'/TEST/'.$file, fn ($data) => array_reverse($data, true));
    }
    expect($verifier->execute()->toArray())->toBe($before);
    updateEmsJson(config('ems.rules_root').'/TEST/rules.json', function ($data) {
        $data['contests'][0]['title'] = 'Updated mayor title';

        return $data;
    });
    updateEmsJson(config('ems.candidate_root').'/TEST/candidates.json', function ($data) {
        $data['candidates'][0]['ballot_name'] = 'Updated ballot name';

        return $data;
    });
    $after = $verifier->execute()->toArray();
    expect($after['rule_set_sha256'])->not->toBe($before['rule_set_sha256']);
    expect($after['candidate_registry_sha256'])->not->toBe($before['candidate_registry_sha256']);
});

it('reuses identical artifacts and refuses conflicting stored content', function (): void {
    emsFixture();
    $compiler = app(PrecinctCompiler::class);
    $first = $compiler->execute('P-001');
    $second = $compiler->execute('P-001');
    expect($second->compilationHash)->toBe($first->compilationHash);
    expect($second->manifest)->toBe($first->manifest);
    $path = $first->directory.'/precinct-packages/P-001.json';
    File::put($path, '{"tampered":true}');
    expect(fn () => $compiler->execute('P-001'))->toThrow(RuntimeException::class, 'different content');
    expect(File::get($path))->toBe('{"tampered":true}');
});

it('rejects ambiguous precincts but compiles every member of an exact cluster in order', function (): void {
    emsFixture([emsTestCluster('CP-001', ['P-002', 'P-001']), emsTestCluster('CP-002', ['P-001'])]);
    $compiler = app(PrecinctCompiler::class);
    expect(fn () => $compiler->execute('P-001'))->toThrow(RuntimeException::class, 'ambiguous');
    expect(File::exists(config('ems.output_root')))->toBeFalse();
    $artifacts = $compiler->executeCluster('CP-001');
    expect(array_column(array_column($artifacts, 'package'), 'precinct_id'))->toBe(['P-001', 'P-002']);
    foreach ($artifacts as $artifact) {
        expect($artifact->package['clustered_precinct_id'])->toBe('CP-001');
        expect(File::exists($artifact->directory.'/precinct-packages/'.$artifact->package['precinct_id'].'.json'))->toBeTrue();
    }
});

it('rejects wrong cluster membership and mismatched mounted styles', function (): void {
    emsFixture();
    $inputs = app(ElectionInputVerifier::class)->execute();
    $resolver = app(MountedBallotStyleResolver::class);
    expect(fn () => $resolver->resolve($inputs, 'P-999', clusterId: 'CP-001'))->toThrow(RuntimeException::class, 'not a member');
    expect(fn () => $resolver->resolve($inputs, 'P-001', 'OTHER'))->toThrow(RuntimeException::class, 'does not match');
});

it('does not leak snapshot state between lookup operations', function (): void {
    $first = emsFixture();
    $lookup = app(JurisdictionLookup::class);
    $second = emsFixture([emsTestCluster('CP-002', ['P-002'])]);
    expect($lookup->precinct($first['snapshot'], 'P-001')->clusteredPrecinctId)->toBe('CP-001');
    expect(fn () => $lookup->precinct($second['snapshot'], 'P-001'))->toThrow(RuntimeException::class, 'does not exist');
});

it('returns typed deterministic batch results and preserves the legacy array API', function (): void {
    emsFixture();
    $batch = app(BatchCompiler::class);
    $typed = $batch->compile(['P-999', 'P-001', 'P-001']);
    expect($typed)->toBeInstanceOf(BatchCompilationResult::class);
    expect($typed->toArray()['successful'])->toBe(1);
    expect($typed->toArray()['failed'])->toBe(1);
    expect($batch->execute(['P-001', 'P-999']))->toBe($typed->toArray());
});

it('runs existing CLI commands through bound interfaces', function (): void {
    emsFixture();
    $this->artisan('ems:inputs:verify', ['election' => 'TEST'])->expectsOutput('EMS inputs verified.')->assertSuccessful();
    $this->artisan('ems:precinct:compile', ['precinct' => 'P-001'])->assertSuccessful();
    $this->artisan('ems:precinct:compile', ['precinct' => 'UNKNOWN'])->assertFailed();
});

it('shows independent batch failures in the authenticated UI', function (): void {
    emsFixture();
    $this->withSession(['ems.operator_authenticated' => true])
        ->post('/ems/compile/batch', ['precinct_ids' => "P-999\nP-001"])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Ems/Compile', false)
            ->where('batch.successful', 1)->where('batch.failed', 1));
});

function emsJurisdictionSource(array $fixture): array
{
    return ['schema_version' => 'electoral-jurisdictions.v1', 'election_id' => 'TEST', 'pop_snapshot_sha256' => $fixture['snapshot']->hash(),
        'assignments' => [['cluster_id' => 'CP-001', 'mode' => 'domestic', 'jurisdictions' => ['locality' => 'MANILA']]],
        'contests' => [['contest_id' => 'MAYOR-MANILA', 'jurisdiction_type' => 'locality', 'jurisdiction_id' => 'MANILA',
            'rule' => ['office_code' => 'MAYOR', 'title' => 'Mayor - synthetic demonstration', 'maximum_selections' => 1, 'candidate_codes' => ['MAY-001'], 'display_order' => 0]]]];
}

function emsLoadJurisdiction(array $data, string $version = '1'): JurisdictionConfiguration
{
    $bytes = json_encode($data, JSON_THROW_ON_ERROR);

    return (new LoadJurisdictionConfiguration)->fromJson($bytes, hash('sha256', $bytes), 'synthetic-regression-source', $version, 'reviewed_demo');
}

function emsReviewFixture(?array $clusters = null): array
{
    $fixture = emsFixture($clusters);
    config(['ems.electoral_source_root' => $fixture['root'].'/electoral-sources', 'ems.obt_review_root' => $fixture['root'].'/reviews']);
    $directory = config('ems.electoral_source_root').'/synthetic';
    File::makeDirectory($directory, 0770, true);
    $bytes = json_encode(emsJurisdictionSource($fixture), JSON_THROW_ON_ERROR);
    File::put($directory.'/source.json', $bytes);
    File::put($directory.'/review.json', json_encode(['reference' => 'Synthetic fixture only', 'version' => '1', 'sha256' => hash('sha256', $bytes), 'status' => 'reviewed_demo', 'reviewer' => 'Test reviewer', 'review_reference' => 'TEST-REVIEW-1'], JSON_THROW_ON_ERROR));

    return $fixture;
}

function emsNamedUser(string $role = 'administrator', string $election = 'TEST'): User
{
    $user = User::factory()->create(['password' => 'testing-password-123']);
    $user->forceFill(['ems_active' => true])->save();
    DB::table('ems_memberships')->insert(['user_id' => $user->id, 'election_code' => $election, 'election_hash' => hash('sha256', $election), 'role' => $role]);

    return $user;
}

function emsDatabaseRevision(User $user): array
{
    $fixture = emsReviewFixture();
    config(['ems.access_mode' => 'named']);
    $service = app(ElectionAuthoring::class);
    $id = $service->create($user, ['title' => 'Synthetic election', 'election_date' => '2028-05-08', 'languages' => ['en'], 'demonstration' => true]);
    $bytes = json_encode(emsJurisdictionSource($fixture), JSON_THROW_ON_ERROR);
    $metadata = ['sha256' => hash('sha256', $bytes), 'reference' => 'Synthetic source', 'source_version' => '1', 'cluster_id' => 'CP-001', 'label' => 'Synthetic ballot'];

    return compact('fixture', 'service', 'id', 'bytes', 'metadata');
}

it('runs named login and database authoring through the actual PDF approval and compilation path', function (): void {
    $user = emsNamedUser();
    $fixture = emsReviewFixture();
    config(['ems.access_mode' => 'named']);
    $this->post('/ems/operator/login', ['email' => $user->email, 'password' => 'testing-password-123'])->assertRedirect('/ems/workspace');
    $this->get('/ems/workspace')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Ems/Workspace', false)->where('operator.role', 'administrator'));
    $response = $this->post('/ems/workspace/revisions', ['title' => 'Synthetic election', 'election_date' => '2028-05-08', 'languages' => ['en'], 'demonstration' => true]);
    $response->assertRedirect();
    $id = DB::table('ems_revisions')->value('id');
    $bytes = json_encode(emsJurisdictionSource($fixture), JSON_THROW_ON_ERROR);
    $this->post('/ems/workspace/revisions/'.$id.'/import', ['version' => 1, 'source' => UploadedFile::fake()->createWithContent('source.json', $bytes), 'sha256' => hash('sha256', $bytes), 'reference' => 'Synthetic', 'source_version' => '1', 'cluster_id' => 'CP-001', 'label' => 'Synthetic ballot'])->assertRedirect();
    expect(DB::table('ems_source_imports')->value('source_bytes'))->toBe($bytes);
    $this->post('/ems/workspace/revisions/'.$id.'/validate', ['version' => 2, 'reference' => 'TEST-REVIEW', 'confirmed' => true])->assertRedirect();
    $this->assertDatabaseHas('ems_revisions', ['id' => $id, 'state' => 'validated']);
    $route = '/ems/workspace/revisions/'.$id.'/generate';
    $design = \LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate::santaTeresita()->identity();
    $this->post($route)->assertSessionHasErrors('design_sha256');
    $this->post($route, ['design_sha256' => str_repeat('0', 64)])->assertSessionHasErrors('design_sha256');
    $this->post($route, ['design_sha256' => \App\Ems\Obt\GenerateReferenceBallotDemo::DESIGN_SHA256])->assertNotFound();
    $this->assertDatabaseCount('ems_generation_runs', 0);
    $response = $this->post($route, ['design_sha256' => $design['sha256']])->assertRedirect();
    $bundleId = basename($response->headers->get('Location'));
    $workflow = app(ReviewObtWorkflow::class);
    $bundle = $workflow->inspect($bundleId);
    expect($bundle['request']['bdt'])->toEqual($design);
    expect($bundle['manifest']['bdt'])->toEqual($design);
    expect($bundle['style']['election_title'])->toBe('Synthetic election');
    expect($bundle['style']['label'])->toBe('Synthetic ballot');
    expect($bundle['manifest']['bdt']['version'])->toBe('1.0.0');
    expect($bundle['request']['authoring']['revision_id'])->toBe($id);
    $this->get('/ems/obt/'.$bundleId)->assertOk();
    $this->post('/ems/obt/'.$bundleId.'/approve', ['fingerprint' => $bundle['fingerprint'], 'reviewer' => 'Forged name', 'reference' => 'TEST', 'confirmed' => true])->assertRedirect();
    expect($workflow->inspect($bundleId)['approval']['reviewer'])->toBe($user->name);
    expect($workflow->inspect($bundleId)['approval']['authenticated_user_id'])->toBe($user->id);
    $this->post('/ems/obt/'.$bundleId.'/compile')->assertOk();
    $this->assertDatabaseHas('ems_authoring_events', ['actor_id' => $user->id, 'action' => 'obt.approved']);
    $originalPdf = $workflow->pdf($bundleId);
    $referencePath = $fixture['root'].'/reference-face.pdf';
    file_put_contents($referencePath, $originalPdf);
    $pagePath = $fixture['root'].'/sinipian-page-1.png';
    $pageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aK1sAAAAASUVORK5CYII=');
    file_put_contents($pagePath, $pageBytes);
    config(['ems.reference_ballot_faces.TEST.CP-001' => ['label' => 'Reference demonstration', 'path' => $referencePath, 'sha256' => hash('sha256', $originalPdf), 'page_sha256' => [1 => hash('sha256', $pageBytes)]]]);
    $referenceRoute = '/ems/workspace/revisions/'.$id.'/reference-ballot';
    $this->get('/ems/workspace?revision='.$id)->assertInertia(fn (AssertableInertia $page) => $page->where('referenceBallot.url', $referenceRoute));
    expect($this->get($referenceRoute)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toBe($originalPdf);
    expect($this->get($referenceRoute.'?page=1')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent())->toBe($pageBytes);
    $this->get($referenceRoute.'?page=3')->assertNotFound();
    file_put_contents($pagePath, 'changed');
    $this->get($referenceRoute.'?page=1')->assertUnprocessable();
    file_put_contents($referencePath, 'changed');
    $this->get($referenceRoute)->assertUnprocessable();
    $originalReview = $workflow->inspect($bundleId);
    $editRoute = '/ems/workspace/revisions/'.$id.'/designs';
    $this->actingAs(emsNamedUser('operator'))->post($editRoute, ['parent' => $design['sha256'], 'color' => 'blue'])->assertForbidden();
    $this->actingAs($user);
    $this->post($editRoute, ['parent' => $design['sha256'], 'color' => 'red'])->assertSessionHasErrors('color');
    $this->assertDatabaseCount('ems_ballot_design_versions', 0);
    $this->post($editRoute, ['parent' => $design['sha256'], 'color' => 'blue'])->assertRedirect();
    $newHash = DB::table('ems_ballot_design_versions')->value('sha256');
    $this->assertDatabaseHas('ems_ballot_design_versions', ['parent_sha256' => $design['sha256'], 'created_by' => $user->id]);
    $this->get('/ems/workspace?revision='.$id)->assertInertia(fn (AssertableInertia $page) => $page->has('designs', 2)->where('designs.1.sha256', $newHash));
    $newResponse = $this->post($route, ['design_sha256' => $newHash])->assertRedirect();
    $newId = basename($newResponse->headers->get('Location'));
    $newReview = $workflow->inspect($newId);
    expect($newReview['manifest']['bdt']['version'])->toBe('1.0.1')
        ->and($newReview['style']['bdt']['contest']['background'])->toBe('blue')
        ->and($newReview['approval'])->toBeNull()
        ->and($workflow->pdf($newId))->not->toBe($originalPdf)
        ->and($workflow->pdf($bundleId))->toBe($originalPdf)
        ->and($workflow->inspect($bundleId))->toEqual($originalReview);
    $this->post('/ems/operator/logout')->assertRedirect('/ems/operator/login');
    $this->get('/ems/workspace')->assertRedirect('/ems/operator/login');
});

it('pins a registered input set without invalidating an approved default bundle', function (): void {
    $operator = emsNamedUser();
    ['fixture' => $fixture, 'service' => $service, 'id' => $defaultId, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($operator);
    $service->import($operator, $defaultId, 1, $bytes, $metadata);
    expect($service->validateSource($operator, $defaultId, 2, 'DEFAULT-REVIEW'))->toBeTrue();
    $workflow = app(ReviewObtWorkflow::class);
    $defaultBundle = $service->generate($operator, $defaultId);
    $workflow->approve($defaultBundle, $workflow->inspect($defaultBundle)['fingerprint'], 'Test reviewer', 'DEFAULT-APPROVAL', $operator->id);
    $original = $workflow->inspect($defaultBundle);

    $root = $fixture['root'].'/historical';
    foreach (['rules' => 'rules.json', 'candidate' => 'candidates.json'] as $kind => $name) {
        $directory = $root.'/'.($kind === 'candidate' ? 'candidates' : 'rules').'/TEST';
        File::ensureDirectoryExists($directory);
        File::copy(config('ems.'.$kind.'_root').'/TEST/'.$name, $directory.'/'.$name);
    }
    updateEmsJson($root.'/candidates/TEST/candidates.json', function (array $data): array {
        $data['candidates'][0]['ballot_name'] = 'Scoped Candidate';

        return $data;
    });
    config(['ems.input_sets.historical' => ['election_id' => 'TEST', 'cluster_id' => 'CP-001', 'label' => 'Historical demo', 'root' => $root]]);
    $create = ['title' => 'Scoped', 'election_date' => '2025-05-12', 'languages' => ['en'], 'demonstration' => true, 'input_set' => 'historical'];
    expect(fn () => $service->create($operator, ['demonstration' => false] + $create))->toThrow(RuntimeException::class, 'requires a demonstration');
    expect(fn () => $service->create($operator, ['input_set' => '../historical'] + $create))->toThrow(RuntimeException::class, 'unavailable');
    $scoped = $service->create($operator, $create);
    $service->import($operator, $scoped, 1, $bytes, $metadata);
    expect($service->validateSource($operator, $scoped, 2, 'SCOPED-REVIEW'))->toBeTrue();
    $bundle = $service->generate($operator, $scoped);
    $inspected = $workflow->inspect($bundle);
    expect($inspected['request']['authoring']['dependencies']['input_set'])->toBe('historical')
        ->and(json_encode($inspected['style']))->toContain('Scoped Candidate');
    $workflow->approve($bundle, $inspected['fingerprint'], 'Test reviewer', 'SCOPED-APPROVAL', $operator->id);
    $inputs = $workflow->inputs($bundle);
    expect($inputs->obtApproval['approval_status'])->toBe('approved_demo')
        ->and($inputs->obtApproval['input_set'])->toBe('historical')
        ->and($workflow->inspect($defaultBundle))->toEqual($original);
    $packages = app(\App\Ems\Compilation\CompilePrecinctPackage::class)->compileVerifiedCluster($inputs, 'CP-001');
    expect($packages[0]->package['obt_hash'])->toBe($inspected['manifest']['obt_sha256'])
        ->and($packages[0]->manifest['inputs']['approved_obt']['input_set'])->toBe('historical');
    File::delete($root.'/rules/TEST/rules.json');
    expect(fn () => $workflow->inspect($bundle))->toThrow(RuntimeException::class, 'missing')
        ->and($workflow->inspect($defaultBundle))->toEqual($original);
});

it('rejects stale imports and preserves prior source bytes while freezing validated revisions', function (): void {
    $user = emsNamedUser();
    ['service' => $service, 'id' => $id, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($user);
    $service->import($user, $id, 1, $bytes, $metadata);
    expect(fn () => $service->import($user, $id, 1, $bytes, $metadata))->toThrow(RuntimeException::class, 'has changed');
    $service->import($user, $id, 2, $bytes, $metadata);
    expect(DB::table('ems_source_imports')->count())->toBe(2);
    expect($service->validateSource($user, $id, 3, 'TEST'))->toBeTrue();
    expect(fn () => $service->import($user, $id, 3, $bytes, $metadata))->toThrow(RuntimeException::class, 'frozen');
});

it('retains rejected imports and reports package validation errors without generating a ballot', function (): void {
    $user = emsNamedUser();
    ['service' => $service, 'id' => $id, 'metadata' => $metadata] = emsDatabaseRevision($user);
    $bytes = '{"schema_version":"wrong"}';
    $metadata['sha256'] = hash('sha256', $bytes);
    $service->import($user, $id, 1, $bytes, $metadata);
    expect($service->validateSource($user, $id, 2, 'TEST'))->toBeFalse();
    $this->assertDatabaseHas('ems_validation_runs', ['status' => 'rejected']);
    expect(DB::table('ems_source_imports')->value('source_bytes'))->toBe($bytes);
    expect(fn () => $service->generate($user, $id))->toThrow(RuntimeException::class, 'Validate');
    expect(DB::table('ems_generation_runs')->count())->toBe(0);
});

it('enforces election scoped roles and refuses token bypass in named mode', function (): void {
    $admin = emsNamedUser();
    ['service' => $service, 'id' => $id, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($admin);
    $operator = emsNamedUser('operator');
    $reviewer = emsNamedUser('reviewer');
    $other = emsNamedUser('administrator', 'OTHER');
    $this->withSession(['ems.operator_authenticated' => true])->get('/ems/workspace')->assertRedirect('/ems/operator/login');
    $this->actingAs($operator)->post('/ems/workspace/revisions', ['title' => 'No'])->assertForbidden();
    $this->post('/ems/workspace/revisions/'.$id.'/validate', ['version' => 1, 'reference' => 'TEST', 'confirmed' => true])->assertForbidden();
    $this->actingAs($other)->get('/ems/workspace')->assertForbidden();
    $service->import($admin, $id, 1, $bytes, $metadata);
    expect($service->validateSource($reviewer, $id, 2, 'TEST'))->toBeTrue();
    $bundleId = $service->generate($operator, $id);
    $this->actingAs($operator)->post('/ems/obt/'.$bundleId.'/approve', [])->assertForbidden();
    $this->post('/ems/obt', [])->assertForbidden();
    $this->post('/ems/compile', [])->assertForbidden();
    $this->post('/ems/compile/batch', [])->assertForbidden();
    $operator->forceFill(['ems_active' => false])->save();
    $this->get('/ems/workspace')->assertForbidden();
});

it('fails closed when database-bound package inputs or stored source evidence change', function (string $change): void {
    $user = emsNamedUser();
    ['service' => $service, 'id' => $id, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($user);
    $service->import($user, $id, 1, $bytes, $metadata);
    $service->validateSource($user, $id, 2, 'TEST');
    $bundleId = $service->generate($user, $id);
    if ($change === 'source') {
        DB::table('ems_source_imports')->update(['source_bytes' => $bytes."\n"]);
    } else {
        updateEmsJson(config('ems.rules_root').'/TEST/rules.json', function ($data) {
            $data['contests'][0]['title'] = 'Changed';

            return $data;
        });
    }
    expect(fn () => app(ReviewObtWorkflow::class)->inspect($bundleId))->toThrow(RuntimeException::class);
})->with(['source', 'dependencies']);

it('records renderer failures for recovery without claiming a generated or approved bundle', function (): void {
    $user = emsNamedUser();
    ['service' => $service, 'id' => $id, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($user);
    $service->import($user, $id, 1, $bytes, $metadata);
    $service->validateSource($user, $id, 2, 'TEST');
    config(['ems.obt_node' => '/missing-node-executable']);
    expect(fn () => $service->generate($user, $id))->toThrow(RuntimeException::class);
    $this->assertDatabaseHas('ems_generation_runs', ['status' => 'recovery_required']);
    expect(fn () => $service->generate($user, $id))->toThrow(RuntimeException::class, 'recovery inspection');
    expect(DB::table('ems_generation_runs')->count())->toBe(1);
});

it('rejects unsupported revision languages without creating a revision', function (): void {
    $user = emsNamedUser();
    emsReviewFixture();
    expect(fn () => app(ElectionAuthoring::class)->create($user, [
        'title' => 'Unsupported language', 'election_date' => '2025-05-12',
        'languages' => ['fil'], 'demonstration' => true,
    ]))->toThrow(RuntimeException::class, 'English only');
    expect(DB::table('ems_revisions')->count())->toBe(0);
});

it('provisions a named account privately and refuses to overwrite it', function (): void {
    config(['ems.election_id' => 'TEST']);
    $this->artisan('ems:operator:create', ['email' => 'fixture@example.test', 'name' => 'Fixture Operator'])
        ->expectsQuestion('New password (at least 12 characters)', 'synthetic-password-123')
        ->expectsQuestion('Confirm password', 'synthetic-password-123')
        ->assertSuccessful();
    $user = User::where('email', 'fixture@example.test')->firstOrFail();
    expect($user->ems_active)->toBeTrue();
    expect(Hash::check('synthetic-password-123', $user->password))->toBeTrue();
    expect(app(AuthoringStore::class)->role($user, 'TEST'))->toBe('administrator');
    $this->artisan('ems:operator:create', ['email' => 'fixture@example.test', 'name' => 'Replacement'])->assertFailed();
    expect($user->fresh()->name)->toBe('Fixture Operator');
});

it('rejects source hash mismatches before changing a database revision', function (): void {
    $user = emsNamedUser();
    ['service' => $service, 'id' => $id, 'bytes' => $bytes, 'metadata' => $metadata] = emsDatabaseRevision($user);
    $metadata['sha256'] = str_repeat('0', 64);
    expect(fn () => $service->import($user, $id, 1, $bytes, $metadata))->toThrow(RuntimeException::class, 'SHA-256');
    $this->assertDatabaseHas('ems_revisions', ['id' => $id, 'version' => 1]);
    expect(DB::table('ems_source_imports')->count())->toBe(0);
});

it('previews approves and binds real OBT bytes through the operator workflow', function (): void {
    emsReviewFixture();
    $this->withSession(['ems.operator_authenticated' => true]);
    $response = $this->post('/ems/obt', ['source' => 'synthetic', 'cluster' => 'CP-001', 'label' => 'Synthetic Manila ballot']);
    $response->assertRedirect();
    $id = basename($response->headers->get('Location'));
    $workflow = app(ReviewObtWorkflow::class);
    $bundle = $workflow->inspect($id);
    $design = BallotDesignTemplate::santaTeresita();
    expect($bundle['manifest']['bdt'])->toBe($bundle['mapping']['bdt']);
    expect($bundle['manifest']['bdt']['sha256'])->toBe($design->hash());
    expect($bundle['style']['bdt'])->toEqual($design->toArray());
    expect(fn () => $workflow->inputs($id))->toThrow(RuntimeException::class, 'must be approved');
    $this->get('/ems/obt/'.$id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Ems/ObtReview', false)->where('bundle.manifest.demonstration', true));
    $this->get('/ems/obt/'.$id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->post('/ems/obt/'.$id.'/approve', ['fingerprint' => $bundle['fingerprint'], 'reviewer' => 'Test operator', 'reference' => 'REVIEW-1', 'confirmed' => true])->assertRedirect('/ems/obt/'.$id);
    $inputs = $workflow->inputs($id);
    expect($inputs->obtApproval['approval_status'])->toBe('approved_demo');
    $compiler = app(CompilePrecinctPackage::class);
    $artifact = $compiler->compileVerifiedCluster($inputs, 'CP-001')[0];
    expect($artifact->package['obt_hash'])->toBe($bundle['manifest']['obt_sha256']);
    expect($artifact->manifest['inputs']['approved_obt']['mapping_sha256'])->toBe($bundle['manifest']['mapping_sha256']);
    expect($compiler->compileVerifiedCluster($workflow->inputs($id), 'CP-001')[0]->compilationHash)->toBe($artifact->compilationHash);
    expect($artifact->summary['contests'][0]['code'])->toBe('MAYOR-MANILA');
    $this->post('/ems/obt/'.$id.'/compile')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Ems/Compile', false)->where('result.approved_obt.approval_status', 'approved_demo'));
    expect(fn () => $workflow->approve($id, $bundle['fingerprint'], 'Other', 'OTHER'))->toThrow(RuntimeException::class, 'already exists');
});

it('rejects changed OBT evidence after approval', function (string $file): void {
    emsReviewFixture();
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic');
    $workflow->approve($id, $workflow->inspect($id)['fingerprint'], 'Test', 'TEST-1');
    File::append(config('ems.obt_review_root').'/'.$id.'/'.$file, "\n");
    expect(fn () => $workflow->inputs($id))->toThrow(Exception::class);
})->with(['obt.pdf', 'mapping.json', 'style.json', 'manifest.json', 'source.json', 'review-request.json']);

it('rejects an altered design even before OBT approval', function (): void {
    emsReviewFixture();
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic BDT test');
    updateEmsJson(config('ems.obt_review_root').'/'.$id.'/style.json', function ($data) {
        $data['bdt']['page']['margin'] = 1;

        return $data;
    });
    expect(fn () => $workflow->inspect($id))->toThrow(InvalidArgumentException::class, 'altered BDT');
    expect(file_exists(config('ems.obt_review_root').'/'.$id.'/approval.json'))->toBeFalse();
});

it('rejects stale preview approval and changed mounted rules', function (): void {
    emsReviewFixture();
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic');
    expect(fn () => $workflow->approve($id, str_repeat('0', 64), 'Test', 'TEST'))->toThrow(RuntimeException::class, 'fingerprint');
    updateEmsJson(config('ems.rules_root').'/TEST/rules.json', function ($data) {
        $data['contests'][0]['title'] = 'Changed';

        return $data;
    });
    expect(fn () => $workflow->inspect($id))->toThrow(RuntimeException::class, 'rules changed');
});

it('enforces approved cluster coverage and supports mounted approved binding without placeholder fallback', function (): void {
    emsReviewFixture([emsTestCluster('CP-001', ['P-001']), emsTestCluster('CP-002', ['P-002'])]);
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic');
    $workflow->approve($id, $workflow->inspect($id)['fingerprint'], 'Test', 'TEST');
    File::put(config('ems.obt_root').'/TEST/obt.json', json_encode(['election_id' => 'TEST', 'approved_bundle_id' => $id]));
    $compiler = app(CompilePrecinctPackage::class);
    expect($compiler->executeCluster('CP-001')[0]->manifest['inputs']['approved_obt']['bundle_id'])->toBe($id);
    expect(fn () => $compiler->executeCluster('CP-002'))->toThrow(RuntimeException::class, 'does not cover');
    File::delete(config('ems.obt_review_root').'/'.$id.'/approval.json');
    expect(fn () => $compiler->executeCluster('CP-001'))->toThrow(RuntimeException::class, 'must be approved');
});

it('requires explicit source review and matching source bytes before generation', function (string $change): void {
    emsReviewFixture();
    $root = config('ems.electoral_source_root').'/synthetic';
    if ($change === 'hash') {
        File::append($root.'/source.json', "\n");
    } else {
        updateEmsJson($root.'/review.json', function ($data) {
            unset($data['reviewer']);

            return $data;
        });
    }
    expect(fn () => app(ReviewObtWorkflow::class)->generate('synthetic', 'CP-001', 'Synthetic'))->toThrow(Exception::class);
    expect(File::exists(config('ems.obt_review_root')))->toBeFalse();
})->with(['hash', 'reviewer']);

it('protects OBT routes and refuses missing confirmation and unsafe source paths', function (): void {
    emsReviewFixture();
    $id = str_repeat('a', 64);
    foreach (['/ems/obt', '/ems/obt/'.$id, '/ems/obt/'.$id.'/pdf'] as $url) {
        $this->get($url)->assertRedirect('/ems/operator/login');
    }
    foreach (['/ems/obt', '/ems/obt/'.$id.'/approve', '/ems/obt/'.$id.'/compile'] as $url) {
        $this->post($url)->assertRedirect('/ems/operator/login');
    }
    $this->withSession(['ems.operator_authenticated' => true])->post('/ems/obt/'.$id.'/approve', [])->assertSessionHasErrors(['fingerprint', 'reviewer', 'reference', 'confirmed']);
    $this->post('/ems/obt', ['source' => '../synthetic', 'cluster' => 'CP-001', 'label' => 'Synthetic'])->assertSessionHasErrors('review');
});

it('does not allow a demonstration approval to be relabeled as a non-demo approval', function (): void {
    emsReviewFixture();
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic');
    $workflow->approve($id, $workflow->inspect($id)['fingerprint'], 'Test', 'TEST');
    updateEmsJson(config('ems.obt_review_root').'/'.$id.'/approval.json', function ($data) {
        $data['status'] = 'approved_local_review';

        return $data;
    });
    expect(fn () => $workflow->inputs($id))->toThrow(RuntimeException::class, 'Approval does not match');
});

it('records a non-demo source assertion only as local review and refuses unapproved HTTP compilation', function (): void {
    emsReviewFixture();
    updateEmsJson(config('ems.electoral_source_root').'/synthetic/review.json', function ($data) {
        $data['status'] = 'approved';

        return $data;
    });
    $workflow = app(ReviewObtWorkflow::class);
    $id = $workflow->generate('synthetic', 'CP-001', 'Synthetic non-demo-status regression');
    $this->withSession(['ems.operator_authenticated' => true])->post('/ems/obt/'.$id.'/compile')->assertSessionHasErrors('review');
    $workflow->approve($id, $workflow->inspect($id)['fingerprint'], 'Test', 'TEST');
    expect($workflow->inspect($id)['approval']['status'])->toBe('approved_local_review');
    expect($workflow->inspect($id)['approval']['authority'])->toBe('local_operator_attestation');
    $this->get('/ems/obt/'.$id.'/compile')->assertRedirect('/ems/obt/'.$id);
});

it('generates an actual deterministic review OBT without an existing OBT manifest', function (): void {
    $fixture = emsFixture();
    File::delete(config('ems.obt_root').'/TEST/obt.json');
    $inputs = app(ElectionSourceVerifier::class)->sources();
    $configuration = emsLoadJurisdiction(emsJurisdictionSource($fixture));
    $resolver = app(JurisdictionStyleResolver::class);
    $style = $resolver->resolve($inputs->pop, $inputs->candidates, $configuration, 'CP-001', 'Synthetic Manila ballot', true);
    $generator = app(GenerateJurisdictionObt::class);
    $directory = $fixture['root'].'/generated-review';
    $manifest = $generator->execute($style, $directory);
    $second = $generator->execute($style, $fixture['root'].'/generated-repeat');
    expect($manifest)->toBe($second);
    expect($manifest['status'])->toBe('generated_review_required');
    expect($manifest['demonstration'])->toBeTrue();
    expect(hash_file('sha256', $directory.'/obt.pdf'))->toBe($manifest['obt_sha256']);
    expect(hash_file('sha256', $directory.'/mapping.json'))->toBe($manifest['mapping_sha256']);
    expect(File::get($directory.'/obt.pdf'))->toStartWith('%PDF-');
    $mapping = json_decode(File::get($directory.'/mapping.json'), true);
    expect($mapping['fields'][0]['candidate_code'])->toBe('MAY-001');
    expect(fn () => $generator->execute($style, $directory))->toThrow(RuntimeException::class, 'already exists');
});

it('runs the OBT CLI with explicit source evidence and refuses an altered source', function (): void {
    $fixture = emsFixture();
    File::delete(config('ems.obt_root').'/TEST/obt.json');
    $path = $fixture['root'].'/jurisdictions.json';
    $bytes = json_encode(emsJurisdictionSource($fixture), JSON_THROW_ON_ERROR);
    File::put($path, $bytes);
    $arguments = ['cluster' => 'CP-001', 'source' => $path, 'output' => $fixture['root'].'/cli-review', '--sha256' => hash('sha256', $bytes), '--reference' => 'synthetic', '--source-version' => '1', '--label' => 'Synthetic Manila ballot', '--demo' => true];
    $this->artisan('ems:obt:generate', $arguments)->assertSuccessful()->run();
    expect(File::exists($arguments['output'].'/obt.pdf'))->toBeTrue();
    File::append($path, "\n");
    $arguments['output'] = $fixture['root'].'/must-not-exist';
    $this->artisan('ems:obt:generate', $arguments)->assertFailed()->run();
    expect(File::exists($arguments['output']))->toBeFalse();
});

it('rejects incompatible candidate data for a jurisdiction-specific contest', function (string $field, string $value): void {
    $fixture = emsFixture();
    updateEmsJson(config('ems.candidate_root').'/TEST/candidates.json', function ($data) use ($field, $value) {
        $data['candidates'][0][$field] = $value;

        return $data;
    });
    // Construct through the real registry; the new resolver must enforce its own boundary.
    $raw = json_decode(File::get(config('ems.candidate_root').'/TEST/candidates.json'), true)['candidates'][0];
    $registry = new CandidateRegistry('TEST', [
        new Candidate($raw['candidate_code'], $raw['ballot_name'], $raw['legal_name'], $raw['office_code'], localityCode: $raw['locality_code'], status: $raw['status']),
    ], 'synthetic');
    expect(fn () => app(JurisdictionStyleResolver::class)->resolve($fixture['snapshot'], $registry, emsLoadJurisdiction(emsJurisdictionSource($fixture)), 'CP-001', 'Synthetic', true))->toThrow(InvalidArgumentException::class);
})->with([['candidate_code', 'UNKNOWN'], ['status', 'withdrawn'], ['status', 'inactive'], ['office_code', 'SENATOR'], ['locality_code', 'OTHER']]);

it('rejects unknown assignments and voting-mode mismatches', function (string $change): void {
    $fixture = emsFixture();
    $inputs = app(ElectionSourceVerifier::class)->sources();
    $data = emsJurisdictionSource($fixture);
    if ($change === 'unknown') {
        $data['assignments'][0]['cluster_id'] = 'UNKNOWN';
    } else {
        $data['assignments'][0]['mode'] = 'overseas';
        $data['assignments'][0]['jurisdictions'] = ['national' => 'PH'];
    }
    expect(fn () => app(JurisdictionStyleResolver::class)->resolve($inputs->pop, $inputs->candidates, emsLoadJurisdiction($data), 'CP-001', 'Synthetic', true))->toThrow(InvalidArgumentException::class);
})->with(['unknown', 'mode']);

it('changes the resolved style identity when source version changes', function (): void {
    $fixture = emsFixture();
    $inputs = app(ElectionSourceVerifier::class)->sources();
    $resolver = app(JurisdictionStyleResolver::class);
    $data = emsJurisdictionSource($fixture);
    $first = $resolver->resolve($inputs->pop, $inputs->candidates, emsLoadJurisdiction($data), 'CP-001', 'Synthetic', true);
    $second = $resolver->resolve($inputs->pop, $inputs->candidates, emsLoadJurisdiction($data, '2'), 'CP-001', 'Synthetic', true);
    expect($first->definition->styleId)->not->toBe($second->definition->styleId);
});
