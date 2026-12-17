<?php

it('answers 404 when no deploy secret is configured', function () {
    config(['app.deploy_secret' => null]);

    $this->withHeaders(['X-Deploy-Token' => ''])->postJson('/api/deploy', ['action' => 'migrate'])->assertNotFound();
});

it('answers 404 to a wrong or missing token', function () {
    config(['app.deploy_secret' => 'test-secret-123']);

    $this->postJson('/api/deploy', ['action' => 'migrate'])->assertNotFound();
    $this->withHeaders(['X-Deploy-Token' => 'wrong'])->postJson('/api/deploy', ['action' => 'migrate'])->assertNotFound();
});

it('runs migrations with the right token', function () {
    config(['app.deploy_secret' => 'test-secret-123']);

    $this->withHeaders(['X-Deploy-Token' => 'test-secret-123'])
        ->postJson('/api/deploy', ['action' => 'migrate'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('action', 'migrate');
});

it('clears caches with the right token', function () {
    config(['app.deploy_secret' => 'test-secret-123']);

    $this->withHeaders(['X-Deploy-Token' => 'test-secret-123'])
        ->postJson('/api/deploy', ['action' => 'clear-cache'])
        ->assertOk()
        ->assertJsonPath('ok', true);
});

it('rejects unknown actions', function () {
    config(['app.deploy_secret' => 'test-secret-123']);

    $this->withHeaders(['X-Deploy-Token' => 'test-secret-123'])
        ->postJson('/api/deploy', ['action' => 'migrate:fresh'])
        ->assertUnprocessable();
});

it('refuses the deploy action when no release archive was uploaded', function () {
    config(['app.deploy_secret' => 'test-secret-123']);

    $this->withHeaders(['X-Deploy-Token' => 'test-secret-123'])
        ->postJson('/api/deploy', ['action' => 'deploy'])
        ->assertUnprocessable();
});
