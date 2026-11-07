<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.debug' => false]);

    Route::middleware('web')->get('/__error-test/{code}', function (int $code) {
        abort($code, 'secret internal detail');
    });
    Route::middleware('web')->get('/__error-test-exception', function () {
        throw new RuntimeException('secret internal detail');
    });
});

dataset('codes', [403, 404, 500, 503]);

it('renders the branded page for guests', function (int $code) {
    $this->get("/__error-test/{$code}")
        ->assertStatus($code)
        ->assertDontSee('secret internal detail')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', $code));
})->with('codes');

it('renders the branded page for authenticated users', function (int $code) {
    $this->actingAs(User::factory()->create())
        ->get("/__error-test/{$code}")
        ->assertStatus($code)
        ->assertInertia(fn (Assert $page) => $page
            ->component('Error')
            ->where('status', $code));
})->with('codes');

it('renders 404 for unknown urls', function () {
    $this->get('/this-route-does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
});

it('renders 500 for unhandled exceptions without leaking details', function () {
    $this->get('/__error-test-exception')
        ->assertStatus(500)
        ->assertDontSee('secret internal detail')
        ->assertDontSee('RuntimeException')
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 500));
});

it('renders 419 when the csrf token does not match', function () {
    // CSRF verification is skipped under tests, so the middleware's exception is thrown directly.
    Route::middleware('web')->post('/__error-test-csrf', function () {
        throw new Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
    });

    $this->post('/__error-test-csrf')
        ->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 419));
});

it('keeps json responses for api-style requests', function () {
    $this->getJson('/__error-test/404')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('keeps the detailed debug page when debug mode is on', function () {
    config(['app.debug' => true]);

    $this->get('/__error-test/404')
        ->assertNotFound()
        ->assertHeaderMissing('X-Inertia');

    expect($this->get('/__error-test/404')->getContent())->not->toContain('"component":"Error"');
});
