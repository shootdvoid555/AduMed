<?php

use App\Support\SessionSecurityDefaults;
use Illuminate\Support\Facades\Process;

it('defaults the session cookie to insecure and unencrypted in local/testing', function () {
    expect(config('session.secure'))->toBeFalse();
    expect(config('session.encrypt'))->toBeFalse();
});

/**
 * config/session.php delegates its default to SessionSecurityDefaults so
 * that default can be exercised directly, rather than only through a booted
 * app — APP_ENV is read once at config-load time and can't be re-evaluated
 * in-process (app()->detectEnvironment() afterward changes nothing here).
 */
it('resolves the secure-by-default flag correctly for every APP_ENV case', function (?string $env, bool $expected) {
    expect(SessionSecurityDefaults::secureByDefault($env))->toBe($expected);
})->with([
    'local' => ['local', false],
    'testing' => ['testing', false],
    'production' => ['production', true],
    'an unrecognized/staging-style name' => ['staging', true],
    'null (unset APP_ENV)' => [null, true],
]);

/**
 * Confirms config/session.php actually wires that helper up for `secure`,
 * via a real isolated boot (Process::env() sets a real process env var,
 * which Dotenv's immutable loader will not override from .env). `encrypt`
 * is deliberately not re-checked here: this repo's real local .env pins
 * SESSION_ENCRYPT=false for dev convenience, and Dotenv falls back to that
 * file for any env name with no matching .env.{name}, so a "default when
 * absent" case for encrypt can't be isolated this way without touching the
 * developer's .env file — the unit test above already covers the logic,
 * and the override case below proves encrypt's env-var wiring separately.
 */
it('wires the secure default through to a real boot outside local/testing', function () {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => 'production'])
        ->run(['php', 'artisan', 'tinker', '--execute=echo json_encode(["secure" => config("session.secure")]);']);

    expect($result->successful())->toBeTrue($result->errorOutput());
    expect(json_decode($result->output(), true)['secure'])->toBeTrue();
});

it('still honours an explicit override outside local/testing', function () {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'false', 'SESSION_ENCRYPT' => 'false'])
        ->run([
            'php', 'artisan', 'tinker', '--execute=
                echo json_encode([
                    "secure" => config("session.secure"),
                    "encrypt" => config("session.encrypt"),
                ]);
            ',
        ]);

    expect($result->successful())->toBeTrue($result->errorOutput());

    $config = json_decode($result->output(), true);
    expect($config['secure'])->toBeFalse();
    expect($config['encrypt'])->toBeFalse();
});
