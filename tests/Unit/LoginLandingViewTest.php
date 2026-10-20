<?php

use Tests\TestCase;

uses(TestCase::class);

it('redirects the application root to the login screen and removes the welcome view', function () {
    $routes = file_get_contents(base_path('routes/web.php'));

    expect($routes)
        ->toContain("Route::redirect('/', '/login');")
        ->not->toContain("return view('welcome');");

    expect(file_exists(resource_path('views/welcome.blade.php')))->toBeFalse();
});

it('does not expose a registration link in the login view', function () {
    $login = file_get_contents(resource_path('views/auth/login.blade.php'));

    expect($login)
        ->not->toContain("route('register')")
        ->not->toContain('>Register<');
});
