<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Models\Admin;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

it('shows the panel login page to guests', function () {
    $this->get('/admin/login')->assertOk();
});

it('redirects guests away from the panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets an authenticated admin reach the panel', function () {
    $admin = Admin::factory()->owner()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
});

it('remembers admins by default after a successful login', function () {
    $admin = Admin::factory()->owner()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->assertSet('data.remember', true)
        ->set('data.email', $admin->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin, 'web');
    expect($admin->fresh()->getRememberToken())->not->toBeEmpty();
});

it('keeps the browser signed in without asking', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)->assertDontSee('Remember me');

    // The remember cookie signs admins back in after any session ends, for over a year.
    $remember = new ReflectionProperty(Auth::guard('web'), 'rememberDuration');
    expect($remember->getValue(Auth::guard('web')))->toBeGreaterThan(60 * 24 * 365)
        ->and(config('session.expire_on_close'))->toBeFalse();
});

it('restores a remembered admin after session loss and revokes the token on logout', function () {
    $admin = Admin::factory()->owner()->create();
    $guard = Auth::guard('web');
    $guard->login($admin, true);
    $cookieName = $guard->getRecallerName();
    $cookieValue = Cookie::queued($cookieName)->getValue();
    $originalToken = $admin->fresh()->getRememberToken();

    // Simulate a new browser session with only the persistent cookie remaining.
    session()->invalidate();
    Auth::forgetGuards();

    $this->withCookie($cookieName, $cookieValue)->get('/admin')->assertOk();
    $this->assertAuthenticatedAs($admin, 'web');

    $this->post('/admin/logout')->assertRedirect();
    $this->assertGuest('web');
    expect($admin->fresh()->getRememberToken())->not->toBe($originalToken);

    // Even a retained copy of the old cookie can no longer sign in.
    session()->invalidate();
    Auth::forgetGuards();
    $this->withCookie($cookieName, $cookieValue)->get('/admin')->assertRedirect('/admin/login');
});

it('signs in with email and password only, even when an authenticator was set up before', function () {
    $admin = Admin::factory()->owner()->create();
    $admin->saveAppAuthenticationSecret('TESTAUTHSECRET');
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(Filament::getPanel('admin')->getMultiFactorAuthenticationProviders())->toBeEmpty();

    Livewire::test(Login::class)
        ->set('data.email', $admin->email)
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin, 'web');
});

it('holds an early submit until the page is ready, so slow connections lose nothing', function () {
    $this->get('/admin/login')->assertOk()
        ->assertSee("document.addEventListener('submit', hold, true)", false)
        ->assertSee('livewire:initialized', false);
});

it('refuses a wrong password', function () {
    $admin = Admin::factory()->owner()->create();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(Login::class)
        ->set('data.email', $admin->email)
        ->set('data.password', 'not-the-password')
        ->call('authenticate')
        ->assertHasErrors('data.email');

    $this->assertGuest('web');
});

it('brings the authenticator step back with one switch', function () {
    config(['auth.admin_mfa' => true]);

    $panel = (new AdminPanelProvider(app()))->panel(Panel::make());

    expect($panel->getMultiFactorAuthenticationProviders())->not->toBeEmpty();
});
