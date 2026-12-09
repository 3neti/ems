<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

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
