<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('behind a tunnel on this computer, links use the tunnel\'s https address', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'demo.trycloudflare.com'])
        ->withHeaders(['X-Forwarded-Proto' => 'https'])
        ->get('http://demo.trycloudflare.com/login')
        ->assertOk()
        ->assertSee('https://demo.trycloudflare.com/', false);
});

test('forwarded headers from any other address are ignored', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
        ->get(route('login'))
        ->assertOk()
        ->assertDontSee('evil.example', false)
        ->assertDontSee('https://localhost', false);
});

test('a faked forwarded host through the tunnel never reaches links (D-057)', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'demo.trycloudflare.com'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
        ->get('http://demo.trycloudflare.com/login')
        ->assertOk()
        ->assertDontSee('evil.example', false)
        ->assertSee('https://demo.trycloudflare.com/', false);
});

test('a password-reset email never links to a faked forwarded host (D-057)', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'demo.trycloudflare.com'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
        ->post('http://demo.trycloudflare.com/forgot-password', ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $url = $notification->toMail($user)->actionUrl;

        return str_starts_with($url, 'https://demo.trycloudflare.com/') && ! str_contains($url, 'evil.example');
    });
});
