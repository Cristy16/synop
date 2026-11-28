<?php

test('behind a tunnel on this computer, links use the tunnel\'s https address', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'demo.trycloudflare.com'])
        ->get(route('login'))
        ->assertOk()
        ->assertSee('https://demo.trycloudflare.com/', false);
});

test('forwarded headers from any other address are ignored', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
        ->get(route('login'))
        ->assertOk()
        ->assertDontSee('evil.example', false);
});
