<?php

use App\Ems\Authoring\SinipianRetentionOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemAcceptanceLedger;
use LBHurtado\BallotPdf\Infrastructure\Verification\ZbarPdfQrScanner;
use LBHurtado\TruthQr\Election\ElectionReturnPayloadEnvelope;

uses(RefreshDatabase::class);

it('offers retention only as a preview for reconciled Sinipian demos', function (): void {
    $policy = new SinipianRetentionOffer;
    $report = ['mode' => 'demonstration', 'status' => 'reconciled', 'cluster_id' => '10270021',
        'references' => ['ccs_receipt' => 'demo-receipt']];

    expect($policy->forReconciliation(['mode' => 'production'] + $report))->toBeNull()
        ->and($policy->forReconciliation(['status' => 'failed'] + $report))->toBeNull()
        ->and($policy->forReconciliation(['cluster_id' => 'another-cluster'] + $report))->toBeNull()
        ->and($policy->forReconciliation(['references' => []] + $report))->toBeNull();

    $offer = $policy->forReconciliation($report);
    expect($offer)->toMatchArray(['mode' => 'preview_only', 'default' => 'keep_all'])
        ->and($offer['full_turnout_benchmark'])->toMatchArray(['ballots' => 565, 'recommended_free_gib' => 3])
        ->and(array_column($offer['options'], 'can_rescan_all_ballots', 'id'))
        ->toBe(['keep_all' => true, 'temporary_only' => true, 'summary_only' => false]);
});

function sinipianReplayOperator(): User
{
    config(['ems.access_mode' => 'named', 'ems.election_id' => '2025NLE']);
    $operator = User::factory()->create(['ems_active' => true]);
    DB::table('ems_memberships')->insert(['user_id' => $operator->id, 'election_code' => '2025NLE', 'election_hash' => hash('sha256', '2025NLE'), 'role' => 'operator']);

    return $operator;
}

it('protects the rehearsal and rejects out-of-order advancement before exposing the return', function (): void {
    $operator = sinipianReplayOperator();
    $url = '/ems/workspace/rehearsal';
    $this->get($url)->assertRedirect('/ems/operator/login');
    $this->actingAs($operator)->get($url.'/return')->assertNotFound();
    $this->post($url, ['step' => 5])->assertConflict();
    config(['ems.sinipian_rehearsal_root' => storage_path('unmounted-rehearsal')]);
    $this->get($url)->assertServiceUnavailable();
});

it('walks the mounted verified replay without disclosing totals before close', function (): void {
    if (! is_file(config('ems.sinipian_rehearsal_root').'/full/proof.json')) {
        $this->markTestSkipped('Local Sinipian evidence is not mounted.');
    }
    $this->actingAs(sinipianReplayOperator());
    $url = '/ems/workspace/rehearsal';
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Ems/Rehearsal', false)->where('step', 0)->missing('evidence.scans'));
    foreach (range(0, 4) as $step) {
        $response = $this->post($url, ['step' => $step]);
        expect($response->getStatusCode())->toBe(303, "Advancing from step {$step}");
        $response->assertRedirect($url);
        if ($step === 2) {
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('step', 3)->where('evidence.voters', 565)->missing('evidence.scans')
                ->missing('evidence.tally')->where('returnUrl', null));
        }
    }
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('step', 5)->has('evidence.scans', 566)->where('evidence.scans.565.classification', 'duplicate_exact')
        ->where('evidence.scans.565.codes', [])->where('returnUrl', null));
    $this->get($url.'/return')->assertNotFound();
    $this->post($url, ['step' => 5])->assertRedirect($url);
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('step', 6)->where('evidence.accepted', 565)->where('evidence.parts', 17));
    $this->get($url.'/return')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->post($url, ['restart' => true])->assertRedirect($url);
    $this->get($url.'/return')->assertNotFound();
});

it('rejects an incorrect PIN without storing or flashing the submitted fields', function (): void {
    Storage::fake('local');
    $this->actingAs(sinipianReplayOperator());
    $this->post('/ems/workspace/fts-seal', ['full_name' => 'Maria Demo', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '9999'])
        ->assertRedirect('/ems/workspace/fts-seal')->assertSessionHasErrors('pin')->assertSessionMissing('_old_input');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('requires a declared name without flashing the submitted fields', function (): void {
    Storage::fake('local');
    $this->actingAs(sinipianReplayOperator());
    $this->post('/ems/workspace/fts-seal', ['full_name' => '   ', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'])
        ->assertSessionHasErrors('full_name')->assertSessionMissing('_old_input');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('blocks a demo attestation when verified FTS reconciliation is unavailable', function (): void {
    Storage::fake('local');
    $operator = sinipianReplayOperator();
    $url = '/ems/workspace/fts-seal';
    $this->get($url)->assertRedirect('/ems/operator/login');
    $this->actingAs($operator);
    config(['ems.sinipian_rehearsal_root' => storage_path('unmounted-rehearsal')]);
    $this->post($url, ['full_name' => 'Maria Demo', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'])->assertServiceUnavailable();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('blocks a correct PIN when the mounted FTS scan report has changed', function (): void {
    $source = config('ems.sinipian_rehearsal_root');
    if (! is_file($source.'/fts/simulated-seal.json')) {
        $this->markTestSkipped('Local Sinipian evidence is not mounted.');
    }
    Storage::fake('local');
    $disk = Storage::disk('local');
    $disk->put('evidence/full/proof.json', file_get_contents($source.'/full/proof.json'));
    $disk->put('evidence/fts/simulated-seal.json', file_get_contents($source.'/fts/simulated-seal.json'));
    $disk->put('evidence/fts/scan-report.json', '{"reconciled":false,"accepted_count":10}');
    $this->actingAs(sinipianReplayOperator());
    config(['ems.sinipian_rehearsal_root' => $disk->path('evidence')]);
    $this->post('/ems/workspace/fts-seal', ['full_name' => 'Maria Demo', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'])
        ->assertServiceUnavailable();
    expect($disk->allFiles('ems/restricted-ceremony-journal'))->toBe([]);
});

it('stores an encrypted self-declared officer attestation without the PIN', function (): void {
    if (! is_file(config('ems.sinipian_rehearsal_root').'/fts/simulated-seal.json')) {
        $this->markTestSkipped('Local Sinipian evidence is not mounted.');
    }
    Storage::fake('local');
    $operator = sinipianReplayOperator();
    $this->actingAs($operator);
    $url = '/ems/workspace/fts-seal';
    $this->post($url, ['full_name' => 'Maria Demo', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'])
        ->assertRedirect($url)->assertSessionMissing('_old_input');
    $files = Storage::disk('local')->allFiles('ems/restricted-ceremony-journal');
    expect($files)->toHaveCount(1);
    $encrypted = Storage::disk('local')->get($files[0]);
    expect($encrypted)->not->toContain('+639123450042', 'Maria Demo');
    $entry = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
    expect($entry)->toMatchArray([
        'declared_full_name' => 'Maria Demo', 'mobile_number' => '+639123450042',
        'declared_role' => 'member', 'ems_operator_id' => (string) $operator->id,
        'identity_status' => 'self_declared_unverified', 'verified_fts_ballots' => 10,
    ])->not->toHaveKey('pin');
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Ems/FtsSeal', false)->where('receipt', $entry['id'])->missing('full_name')->missing('mobile')->missing('pin'));
    $this->get('/ems/workspace/rehearsal')->assertInertia(fn (AssertableInertia $page) => $page->where('step', 0));
});

it('blocks opening on a wrong PIN and on a ledger with remnant data', function (): void {
    Storage::fake('local');
    $this->actingAs(sinipianReplayOperator());
    $url = '/ems/workspace/precinct-opening';
    $values = ['full_name' => 'Demo Officer', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'];
    $this->post($url, ['pin' => '9999'] + $values)->assertSessionHasErrors('pin')->assertSessionMissing('_old_input');
    $source = config('ems.sinipian_rehearsal_root');
    if (! is_file($source.'/fts/simulated-seal.json')) {
        $this->markTestSkipped('Local Sinipian evidence is not mounted.');
    }
    $disk = Storage::disk('local');
    foreach (['full/proof.json', 'full/opening-reference.json', 'fts/simulated-seal.json', 'fts/scan-report.json', 'fts/election-day/opening-report.json'] as $file) {
        $disk->put('evidence/'.$file, file_get_contents($source.'/'.$file));
    }
    config(['ems.sinipian_rehearsal_root' => $disk->path('evidence')]);
    $disk->put('evidence/fts/election-day/ledger/acceptance-remnant.json', '{}');
    $this->post($url, $values)->assertConflict();
    $disk->put('evidence/fts/simulated-seal.json', '{"status":"unverified"}');
    $this->post($url, $values)->assertServiceUnavailable();
    expect($disk->allFiles('ems/restricted-ceremony-journal'))->toBe([]);
});

it('records an encrypted opening attestation and exposes only printable zero evidence', function (): void {
    if (! is_dir(config('ems.sinipian_rehearsal_root').'/fts/election-day/ledger')) {
        $this->markTestSkipped('Local Sinipian opening ledger is not mounted.');
    }
    Storage::fake('local');
    $this->actingAs(sinipianReplayOperator())->withSession(['ems.sinipian_replay' => 3]);
    $url = '/ems/workspace/precinct-opening';
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('evidence.accepted', 0)->where('zeroReport', null));
    $this->post($url, ['full_name' => 'Demo Officer', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'])
        ->assertRedirect($url)->assertSessionMissing('_old_input');
    $disk = Storage::disk('local');
    $files = $disk->allFiles('ems/restricted-ceremony-journal');
    expect($files)->toHaveCount(1);
    $entry = json_decode(Crypt::decryptString($disk->get($files[0])), true, flags: JSON_THROW_ON_ERROR);
    expect($entry)->toMatchArray([
        'action' => 'polls.open', 'declared_full_name' => 'Demo Officer', 'declared_role' => 'member',
        'mobile_number' => '+639123450042', 'identity_status' => 'self_declared_unverified',
    ])->not->toHaveKey('pin');
    $this->get($url)->assertOk()->assertDontSee('Demo Officer')->assertDontSee('+639123450042')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('zeroReport.id', $entry['id'])->where('zeroReport.accepted', 0)->where('zeroReport.votes', 0)
        ->missing('zeroReport.mobile_number')->missing('zeroReport.declared_full_name'))
        ->assertSessionHas('ems.sinipian_replay', 3);
});

it('requires an opening attestation before issuing a voter control number', function (): void {
    Storage::fake('local');
    $this->actingAs(sinipianReplayOperator());
    $this->post('/ems/workspace/precinct-voting/issue')->assertConflict();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('attests spoilage, accepts one replacement, and freezes the reconciled ledger without exposing a tally', function (): void {
    $worker = config('ems.sinipian_voting_worker');
    $inputs = config('ems.sinipian_voting_inputs');
    if (! is_file($worker) || ! is_file($inputs) || ! is_dir(config('ems.sinipian_rehearsal_root').'/fts/election-day/ledger')) {
        $this->markTestSkipped('The local Sinipian voting worker and approved input evidence are required.');
    }
    Storage::fake('local');
    $disk = Storage::disk('local');
    $this->actingAs(sinipianReplayOperator())->withSession(['ems.sinipian_replay' => 3]);
    $officer = ['full_name' => 'Demo Officer', 'mobile' => '09123450042', 'role' => 'member', 'pin' => '0042'];
    $this->post('/ems/workspace/precinct-opening', $officer)->assertRedirect();
    $url = '/ems/workspace/precinct-voting';
    $this->post($url.'/issue')->assertRedirect($url);
    $first = Crypt::decryptString(session('ems.voting_control'));
    $this->get($url.'/ballot')->assertNotFound();
    $this->post($url.'/redeem', ['control' => $first])->assertRedirect($url);
    $this->post($url.'/close', $officer)->assertConflict();
    $this->post($url.'/scan')->assertConflict();
    $this->post($url.'/redeem', ['control' => $first])->assertConflict();
    $this->get($url.'/ballot')->assertDownload('sinipian-demo-ballot.pdf');
    $this->post($url.'/spoil', ['pin' => '9999'] + $officer)->assertSessionHasErrors('pin');
    $this->post($url.'/spoil', $officer)->assertRedirect($url);
    $this->get($url.'/ballot')->assertNotFound();
    $this->post($url.'/issue')->assertRedirect($url);
    $replacement = Crypt::decryptString(session('ems.voting_control'));
    expect($replacement)->not->toBe($first);
    $this->post($url.'/redeem', ['control' => $first])->assertSessionHasErrors('control');
    $this->post($url.'/redeem', ['control' => $replacement])->assertRedirect($url);
    $state = session('ems.voting_state');
    $directory = 'ems/sinipian-voting/'.$state['id'];
    $approved = json_decode(file_get_contents($inputs), true, flags: JSON_THROW_ON_ERROR);
    $mapping = dirname($approved['obt_pdf']).'/mapping.json';
    $candidate = json_decode(file_get_contents($mapping), true, flags: JSON_THROW_ON_ERROR)['fields'][0]['candidate_code'];
    $stale = $disk->path($directory.'/stale.pdf');
    $render = Process::run([config('ems.obt_node'), resource_path('ems/sinipian-voting.mjs'), 'mark',
        $disk->path($directory.'/1/blank-ballot.pdf'), $mapping, $stale, $candidate]);
    expect($render->successful())->toBeTrue($render->errorOutput());
    $this->post($url.'/accept', ['pdf' => new UploadedFile($stale, 'stale.pdf', 'application/pdf', null, true)])
        ->assertRedirect($url)->assertSessionHasErrors('pdf');
    $marked = $disk->path($directory.'/marked.pdf');
    $render = Process::run([config('ems.obt_node'), resource_path('ems/sinipian-voting.mjs'), 'mark',
        $disk->path($directory.'/2/blank-ballot.pdf'), $mapping, $marked, $candidate]);
    expect($render->successful())->toBeTrue($render->errorOutput());
    $this->post($url.'/accept', ['pdf' => new UploadedFile($marked, 'marked.pdf', 'application/pdf', null, true)])->assertRedirect($url);
    $receipt = session('ems.voting_state.receipt');
    expect($receipt['ballot_serial'])->toEndWith('-002');
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('status', 'accepted')->where('receipt', $receipt)->where('control', null)->missing('tally')->missing('selections'));
    expect($disk->allFiles($directory.'/1/ledger'))->toBe([])
        ->and($disk->allFiles($directory.'/2/ledger'))->toHaveCount(2)
        ->and(hash_file('sha256', $disk->path($directory.'/2/worm/pdf/'.$receipt['ballot_serial'].'.pdf')))->toBe($receipt['pdf_sha256']);
    $manifest = json_decode($disk->get($directory.'/2/worm/manifest/'.$receipt['ballot_serial'].'.json'), true, flags: JSON_THROW_ON_ERROR);
    $scans = (new ZbarPdfQrScanner)->scans($disk->path($directory.'/2/worm/pdf/'.$receipt['ballot_serial'].'.pdf'));
    expect($scans)->toHaveCount(1)->toBe($manifest['truth_qr_scans']);
    $entries = array_map(fn (string $file) => json_decode(Crypt::decryptString($disk->get($file)), true, flags: JSON_THROW_ON_ERROR),
        $disk->allFiles('ems/restricted-ceremony-journal'));
    $spoil = collect($entries)->firstWhere('action', 'ballot.spoil_reissue');
    expect($spoil)->toMatchArray([
        'replacement_serial' => $receipt['ballot_serial'], 'declared_full_name' => 'Demo Officer',
        'identity_status' => 'self_declared_unverified',
    ])->not->toHaveKey('pin');
    expect($spoil['spoiled_serial'])->toEndWith('-001');
    $this->post($url.'/close', ['pin' => '9999'] + $officer)
        ->assertSessionHasErrors('pin')->assertSessionMissing('_old_input');
    $ledgerPath = $disk->path($directory.'/2/ledger');
    $ledger = new FilesystemAcceptanceLedger($ledgerPath);
    expect($ledger->isClosed())->toBeFalse();
    $pdfPath = $directory.'/2/worm/pdf/'.$receipt['ballot_serial'].'.pdf';
    $pdfBytes = $disk->get($pdfPath);
    $disk->put($pdfPath, 'Changed ballot');
    $this->post($url.'/close', $officer)->assertConflict();
    expect($ledger->isClosed())->toBeFalse();
    $disk->put($pdfPath, $pdfBytes);
    $spoilPath = "ems/restricted-ceremony-journal/{$spoil['id']}.enc";
    $encryptedSpoil = $disk->get($spoilPath);
    $disk->delete($spoilPath);
    $this->post($url.'/close', $officer)->assertConflict();
    expect($ledger->isClosed())->toBeFalse();
    $disk->put($spoilPath, $encryptedSpoil);
    $this->post($url.'/close', $officer)->assertRedirect($url);
    $closure = session('ems.voting_state.closure');
    expect($closure)->toMatchArray(['issued' => 2, 'spoiled' => 1, 'accepted' => 1]);
    expect($ledger->isClosed())->toBeTrue();
    expect(fn () => $ledger->allocateSequence())->toThrow(RuntimeException::class);
    $certificate = $disk->get($directory.'/2/worm/closure/election-close.json');
    expect(hash('sha256', $certificate))->toBe($closure['certificate_sha256']);
    expect(json_decode($certificate, true, flags: JSON_THROW_ON_ERROR)['accepted_serials'])->toBe([$receipt['ballot_serial']]);
    $closeEntry = json_decode(Crypt::decryptString($disk->get("ems/restricted-ceremony-journal/{$state['id']}.enc")), true, flags: JSON_THROW_ON_ERROR);
    expect($closeEntry)->toMatchArray(['action' => 'polls.close', 'declared_full_name' => 'Demo Officer',
        'spoil_attestation_id' => $spoil['id'], 'identity_status' => 'self_declared_unverified'])->not->toHaveKey('pin');
    $this->post($url.'/close', $officer)->assertRedirect($url);
    expect(session('ems.voting_state.closure'))->toBe($closure);
    $this->post($url.'/close', ['full_name' => 'Other Demo Officer'] + $officer)->assertConflict();
    $this->post($url.'/issue')->assertConflict();
    $this->post($url.'/accept')->assertConflict();
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('status', 'closed')->where('closure', $closure)->where('scan', null)->missing('tally')->missing('selections'));
    $disk->delete($pdfPath);
    $this->post($url.'/scan')->assertRedirect($url);
    expect(session('ems.voting_state.scan'))->toMatchArray(['reconciled' => false, 'verified' => 0, 'tally' => []]);
    $this->post($url.'/return')->assertConflict();
    $this->post($url.'/attest-return', $officer)->assertConflict();
    $this->get($url.'/return')->assertNotFound();
    $disk->put($pdfPath, $pdfBytes);
    $this->post($url.'/scan')->assertRedirect($url);
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('scan.reconciled', true)->where('scan.accepted', 1)->where('scan.verified', 1)
        ->where('scan.events.0.classification', 'verified')->where('scan.events.1.classification', 'unreadable')
        ->where('scan.events.2.classification', 'duplicate_exact')->where('scan.tally', [$candidate => 1]));
    $scan = session('ems.voting_state.scan');
    $scanPath = $directory.'/2/scan-'.$scan['reference'].'.json';
    $scanBytes = $disk->get($scanPath);
    $disk->put($scanPath, $scanBytes.' ');
    $this->post($url.'/return')->assertStatus(503);
    $disk->put($scanPath, $scanBytes);
    $this->post($url.'/return')->assertRedirect($url);
    $return = session('ems.voting_state.election_return');
    $returnDirectory = $directory.'/2/return-'.$return['reference'];
    $readBack = json_decode($disk->get($returnDirectory.'/read-back.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($readBack['read_back'])->toMatchArray(['election_id' => '2025NLE', 'precinct_id' => '10270021',
        'accepted_ballots' => 1, 'candidate_code_totals' => [$candidate => 1], 'truth_signature_valid' => true]);
    expect($readBack['source_scan_sha256'])->toBe($scan['sha256']);
    $this->get($url.'/return')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $attestation = $officer + ['return_reference' => $return['reference']];
    $journal = 'ems/restricted-ceremony-journal/return-'.$return['reference'].'.enc';
    $this->post($url.'/handoff')->assertConflict();
    $this->getJson($url.'/reconciliation')->assertConflict();
    $this->get($url.'/evidence-bundle')->assertConflict();
    $this->post($url.'/attest-return', ['pin' => '0000'] + $attestation)->assertSessionHasErrors('pin');
    $this->post($url.'/attest-return', ['return_reference' => str_repeat('a', 32)] + $attestation)->assertConflict();
    expect($disk->exists($journal))->toBeFalse();
    $this->post($url.'/attest-return', $attestation)->assertRedirect($url);
    $encrypted = $disk->get($journal);
    $entry = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
    expect($entry)->toMatchArray(['action' => 'election_return.attest', 'cluster_id' => '10270021',
        'identity_status' => 'self_declared_unverified', 'declared_full_name' => $officer['full_name'],
        'pdf_sha256' => $return['pdf_sha256'], 'scan_sha256' => $scan['sha256']])->not->toHaveKey('pin');
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('electionReturn.attestation_receipt', $return['reference'])
        ->missing('electionReturn.declared_full_name')->missing('electionReturn.mobile_number'));
    $this->post($url.'/attest-return', $attestation)->assertRedirect($url);
    expect($disk->get($journal))->toBe($encrypted);
    $this->post($url.'/scan')->assertConflict();
    $this->post($url.'/return')->assertConflict();
    $returnPdf = $disk->get($returnDirectory.'/election-return.pdf');
    $disk->put($returnDirectory.'/election-return.pdf', 'changed');
    $this->get($url.'/return')->assertConflict();
    $this->post($url.'/attest-return', $attestation)->assertConflict();
    $this->post($url.'/handoff')->assertConflict();
    $disk->put($returnDirectory.'/election-return.pdf', $returnPdf);
    $this->post($url.'/handoff')->assertRedirect($url);
    $ccs = session('ems.voting_state.election_return.ccs');
    expect($ccs)->toMatchArray(['cluster' => '10270021', 'accepted' => 1, 'qr_parts' => 2]);
    $intake = $directory.'/2/ccs-'.$ccs['receipt'];
    expect($disk->get($intake.'/received-return.pdf'))->toBe($returnPdf);
    $received = json_decode($disk->get($intake.'/receipt.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($received['read_back'])->toMatchArray(['precinct_id' => '10270021', 'accepted_ballots' => 1,
        'candidate_code_totals' => [$candidate => 1], 'truth_signature_valid' => true]);
    expect($received['attestation_receipt'])->toBe($return['reference']);
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('electionReturn.ccs', $ccs));
    $this->post($url.'/handoff')->assertRedirect($url);
    expect(session('ems.voting_state.election_return.ccs'))->toBe($ccs);
    $this->getJson($url.'/reconciliation')->assertOk()
        ->assertJsonPath('status', 'reconciled')->assertJsonPath('cluster_id', '10270021')
        ->assertJsonPath('ballots', ['issued' => 2, 'spoiled' => 1, 'accepted' => 1, 'verified' => 1])
        ->assertJsonPath('excluded_scans.unreadable', 1)->assertJsonPath('excluded_scans.duplicate_exact', 1)
        ->assertJsonPath('tally', [$candidate => 1])->assertJsonPath('references.ccs_receipt', $ccs['receipt'])
        ->assertJsonPath('retention_offer.mode', 'preview_only')->assertJsonPath('retention_offer.default', 'keep_all')
        ->assertJsonMissingPath('references.mobile_number')->assertJsonMissingPath('references.declared_full_name');
    $this->post($url.'/cleanup')->assertNotFound();
    expect($disk->get($pdfPath))->toBe($pdfBytes);
    expect($disk->get($intake.'/received-return.pdf'))->toBe($returnPdf);
    $download = $this->get($url.'/evidence-bundle')->assertOk()
        ->assertDownload('sinipian-10270021-'.$ccs['receipt'].'.zip');
    $zipPath = $download->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($zipPath))->toBeTrue();
    expect(array_map(fn (int $index) => $zip->getNameIndex($index), range(0, $zip->numFiles - 1)))
        ->toBe(['README.txt', 'ccs-receipt.json', 'election-close.json', 'election-return.json',
            'election-return.pdf', 'reconciliation.json', 'scan-summary.json', 'SHA256SUMS']);
    $extracted = $disk->path('portable-return');
    expect($zip->extractTo($extracted))->toBeTrue();
    $zip->close();
    unlink($zipPath);
    $hashCheck = Process::path($extracted)->run(['shasum', '-a', '256', '-c', 'SHA256SUMS']);
    expect($hashCheck->successful())->toBeTrue();
    expect(hash_file('sha256', $extracted.'/election-return.pdf'))->toBe($return['pdf_sha256']);
    $portableScans = (new ZbarPdfQrScanner)->scans($extracted.'/election-return.pdf');
    expect($portableScans)->toHaveCount(2);
    expect((new ElectionReturnPayloadEnvelope)->reassemble($portableScans))
        ->toStartWith('waes-er-compact-1:WAESER1|2025NLE|10270021|');
    $summary = json_decode(file_get_contents($extracted.'/scan-summary.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($summary)->not->toHaveKeys(['events', 'eligible_ballots', 'declared_full_name', 'mobile_number']);
    file_put_contents($extracted.'/election-return.pdf', 'changed');
    expect(Process::path($extracted)->run(['shasum', '-a', '256', '-c', 'SHA256SUMS'])->successful())->toBeFalse();
    $received['read_back']['accepted_ballots'] = 2;
    $disk->put($intake.'/receipt.json', json_encode($received, JSON_THROW_ON_ERROR));
    $this->getJson($url.'/reconciliation')->assertConflict();
    $this->get($url.'/evidence-bundle')->assertConflict();
    expect($disk->get($directory.'/2/ledger/.closed.json'))->toBe($certificate);
    $this->assertSame(3, session('ems.sinipian_replay'));
});
