<?php

use App\Ems\Capabilities\CapabilityUnavailable;
use App\Ems\Contracts\ActionCapabilities;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

it('reports twelve partial or unavailable actions without claiming commissioning', function (): void {
    $catalog = app(ActionCapabilities::class);
    $actions = $catalog->all();
    expect($actions)->toHaveCount(12);
    expect(array_unique(array_column($actions, 'id')))->toHaveCount(12);
    foreach ($actions as $action) {
        expect($action->toArray()['status'])->toBe($action->operations === [] ? 'unavailable' : 'partial');
        expect($action->limitation)->not->toBeEmpty();
        foreach ($action->operations as $operation) {
            expect($catalog->requireOperation($action->id, $operation)->id)->toBe($action->id);
        }
    }
    expect($catalog->requireOperation('commission-export', 'compile-cluster')->toArray()['status'])->toBe('partial');
});

it('fails closed for unavailable and unknown operations without touching output', function (string $action, string $operation): void {
    $root = sys_get_temp_dir().'/ems-capabilities-'.bin2hex(random_bytes(5));
    config(['ems.output_root' => $root]);
    expect(fn () => app(ActionCapabilities::class)->requireOperation($action, $operation))
        ->toThrow(CapabilityUnavailable::class, $action.'.'.$operation);
    expect(File::exists($root))->toBeFalse();
})->with([
    ['generate-obts', 'generate'],
    ['review-approve', 'approve-election-assets'],
    ['manage-ballot-production', 'allocate'],
    ['configure-devices-operators', 'provision'],
    ['configure-reports-destinations', 'approve-routing'],
    ['commission-export', 'commission'],
    ['manage-changes', 'supersede'],
    ['account-audit', 'certify-audit'],
    ['unknown-action', 'execute'],
    ['define-election', 'edit'],
]);

it('emits stable machine-readable capabilities without requiring mounted inputs', function (): void {
    config(['ems.pop_root' => '/nonexistent']);
    expect(Artisan::call('ems:capabilities', ['--json' => true]))->toBe(0);
    $first = Artisan::output();
    $data = json_decode($first, true, 512, JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe('ems-capabilities.v1');
    expect($data['actions'])->toHaveCount(12);
    Artisan::call('ems:capabilities', ['--json' => true]);
    expect(Artisan::output())->toBe($first);
});

it('renders the readable capability command', function (): void {
    $this->artisan('ems:capabilities')->expectsOutputToContain('generate-obts')
        ->expectsOutputToContain('unavailable')->assertSuccessful();
});
