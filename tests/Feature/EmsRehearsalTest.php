<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
