<?php

declare(strict_types=1);

it('exposes health as json', function (): void {
    $this->get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonStructure(['status', 'php', 'cache', 'patterns']);
});
