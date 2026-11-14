<?php

use App\Ems\Compilation\CompilePrecinctPackage;
use App\Ems\Compilation\CompilePrecinctPackageBatch;
use App\Ems\Inputs\VerifyElectionInputs;
use Illuminate\Support\Facades\File;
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

function emsFixture(): array
{
    $root = sys_get_temp_dir() . '/ems-fixture-' . bin2hex(random_bytes(5));
    $popRoot = $root . '/pop';
    $rulesRoot = $root . '/rules';
    $candidateRoot = $root . '/candidates';
    $obtRoot = $root . '/obt';
    $referenceRoot = $root . '/reference';
    $outputRoot = $root . '/output';
    foreach ([$rulesRoot, $candidateRoot, $obtRoot] as $path) File::makeDirectory($path . '/TEST', 0770, true);
    File::makeDirectory($referenceRoot . '/philippine-geography/2026.3', 0770, true);

    $source = new SourceRowReferenceDto('TEST', 2);
    $cluster = new ClusteredPrecinctDto('CP-001', [new PrecinctDto('P-001', 'CP-001', $source)], 100, PollingPlaceDto::derived('School A', 'TEST', 'P-001'), $source);
    $document = new ProjectOfPrecinctsDto(new PopDocumentMetadataDto('TEST', 'synthetic', '1', '2025-01-01', '2026-01-01T00:00:00+08:00', 'test', 'test', str_repeat('1', 64)), [new RegionDto('NCR', [new ProvinceDto('METRO MANILA', [new LocalityDto('MANILA', 'city', [new BarangayDto('Tondo', [$cluster])])])])], [new OperationalGroupDto('overseas', 'OV', 'OV', [])]);
    $snapshot = new ProjectOfPrecinctsSnapshotDto($document, str_repeat('1', 64), str_repeat('2', 64), 'approved', []);
    (new FilesystemProjectOfPrecinctsSnapshotRepository($popRoot))->persist($snapshot);

    $rules = ['package_type' => 'election-rules', 'schema_version' => 'election-rules.v1', 'election_id' => 'TEST', 'scope' => 'national', 'contests' => [['contest_code' => 'MAYOR', 'title' => 'Mayor', 'maximum_selections' => 1, 'candidate_codes' => ['MAY-001'], 'scope' => 'local', 'display_order' => 1]]];
    $candidates = ['package_type' => 'candidate-registry', 'schema_version' => 'candidate-registry.v1', 'election_id' => 'TEST', 'source_reference' => 'CLC-TEST', 'candidates' => [['candidate_code' => 'MAY-001', 'ballot_name' => 'Mayor One', 'legal_name' => 'Mayor One', 'office_code' => 'MAYOR', 'party_code' => null, 'district_code' => null, 'locality_code' => 'MANILA', 'source_reference' => 'CLC-TEST', 'status' => 'active']]];
    $obt = ['package_type' => 'obt-manifest', 'schema_version' => 'obt-manifest.v1', 'election_id' => 'TEST', 'ballot_style_id' => 'STYLE-001', 'obt_sha256' => str_repeat('a', 64)];
    File::put($rulesRoot . '/TEST/rules.json', json_encode($rules, JSON_THROW_ON_ERROR));
    File::put($candidateRoot . '/TEST/candidates.json', json_encode($candidates, JSON_THROW_ON_ERROR));
    File::put($obtRoot . '/TEST/obt.json', json_encode($obt, JSON_THROW_ON_ERROR));
    File::put($referenceRoot . '/philippine-geography/2026.3/dataset.json', json_encode(['package_type' => 'philippine-reference-dataset', 'schema_version' => 'reference-dataset.v1', 'metadata' => ['dataset' => 'philippine-geography', 'version' => '2026.3', 'authority' => 'PSA', 'status' => 'official_derived', 'sourceReference' => 'synthetic', 'sourceSha256' => str_repeat('3', 64), 'retrievedAt' => '2026-01-01T00:00:00+08:00', 'license' => 'test'], 'records' => []], JSON_THROW_ON_ERROR));
    config(['ems.election_id' => 'TEST', 'ems.pop_root' => $popRoot, 'ems.rules_root' => $rulesRoot, 'ems.candidate_root' => $candidateRoot, 'ems.reference_root' => $referenceRoot, 'ems.reference_dataset' => 'philippine-geography', 'ems.reference_version' => '2026.3', 'ems.obt_root' => $obtRoot, 'ems.output_root' => $outputRoot]);

    return compact('root', 'snapshot', 'outputRoot');
}

it('verifies mounted inputs and compiles one immutable precinct package', function (): void {
    $fixture = emsFixture();
    $inputs = (new VerifyElectionInputs())->execute('TEST');
    $artifact = (new CompilePrecinctPackage(new VerifyElectionInputs(), new \App\Ems\Compilation\PersistCompilationArtifact()))->execute('P-001');

    expect($inputs->toArray()['election_id'])->toBe('TEST')
        ->and($artifact->package['precinct_id'])->toBe('P-001')
        ->and($artifact->package['rule_set_sha256'])->toHaveLength(64)
        ->and(File::exists($artifact->directory . '/precinct-packages/P-001.json'))->toBeTrue();
});

it('compiles a sorted batch and reports independent failures', function (): void {
    emsFixture();
    $batch = new CompilePrecinctPackageBatch(new CompilePrecinctPackage(new VerifyElectionInputs(), new \App\Ems\Compilation\PersistCompilationArtifact()));
    $result = $batch->execute(['P-002', 'P-001']);
    expect($result['successful'])->toBe(1)->and($result['failed'])->toBe(1)->and($result['results'][0]['precinct_id'])->toBe('P-001');
});

it('rejects an election identity mismatch before compilation', function (): void {
    emsFixture();
    $rulesPath = config('ems.rules_root') . '/TEST/rules.json';
    $rules = json_decode(File::get($rulesPath), true, 512, JSON_THROW_ON_ERROR);
    $rules['election_id'] = 'OTHER';
    File::put($rulesPath, json_encode($rules, JSON_THROW_ON_ERROR));
    expect(fn () => (new VerifyElectionInputs())->execute('TEST'))->toThrow(RuntimeException::class, 'Input election identity mismatch.');
});
