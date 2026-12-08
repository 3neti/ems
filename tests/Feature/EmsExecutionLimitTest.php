<?php

use App\Providers\AppServiceProvider;

it('applies only an explicitly bounded execution allowance', function (mixed $configured, int $expected): void {
    $original = (int) ini_get('max_execution_time');
    try {
        set_time_limit(30);
        config(['ems.execution_time_limit' => $configured]);
        (new AppServiceProvider(app()))->boot();
        expect((int) ini_get('max_execution_time'))->toBe($expected);
    } finally {
        set_time_limit($original);
    }
})->with([[180, 180], [null, 30], [0, 30], [-1, 30], [301, 30], ['invalid', 30]]);
