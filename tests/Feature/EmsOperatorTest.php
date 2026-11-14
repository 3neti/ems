<?php

it('redirects unauthenticated operators to the local gate', function (): void {
    config(['ems.operator_token' => 'test-token']);
    $this->get('/ems/compile')->assertRedirect('/ems/operator/login');
});

it('allows the local operator through with the configured token', function (): void {
    config(['ems.operator_token' => 'test-token']);
    $this->post('/ems/operator/login', ['token' => 'test-token'])->assertRedirect('/ems/compile');
});
