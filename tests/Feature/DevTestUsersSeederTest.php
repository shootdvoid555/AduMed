<?php

use Database\Seeders\DevTestUsersSeeder;
use Illuminate\Support\Facades\App;

it('refuses to run in the production environment', function () {
    App::shouldReceive('environment')->with('production')->andReturn(true);

    expect(fn () => (new DevTestUsersSeeder)->run())
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    // The truncate/seed never ran — no accounts were created.
    expect(\App\Models\User::count())->toBe(0);
});
