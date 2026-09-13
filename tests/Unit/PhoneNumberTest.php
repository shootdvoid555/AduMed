<?php

use App\Support\PhoneNumber;

it('normalizes every format a Filipino patient might type', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe('09171234567');
})->with([
    '09171234567',
    '+639171234567',
    '639171234567',
    '9171234567',
    '0917 123 4567',
    '0917-123-4567',
    '(0917) 123-4567',
    '  +63 917 123 4567  ',
]);

it('rejects anything that is not a PH mobile number', function (?string $input) {
    expect(PhoneNumber::normalize($input))->toBeNull()
        ->and(PhoneNumber::isValid($input))->toBeFalse();
})->with([
    null,
    '',
    '   ',
    'not a phone number',
    '0281234567',      // Metro Manila landline
    '6309171234567',   // 13 digits — a doubled country code
    '630917123456',    // 12 digits but not 639…
    '0917123456',      // one digit short
    '091712345678',    // one digit long
    '08171234567',     // valid length, invalid prefix
]);

it('converts to the formats each consumer expects', function () {
    expect(PhoneNumber::toE164('0917 123 4567'))->toBe('+639171234567')
        ->and(PhoneNumber::toSemaphore('0917 123 4567'))->toBe('639171234567');
});

it('returns null conversions for unparseable input', function () {
    expect(PhoneNumber::toE164('0281234567'))->toBeNull()
        ->and(PhoneNumber::toSemaphore('0281234567'))->toBeNull();
});

it('masks numbers for logging', function () {
    expect(PhoneNumber::mask('+639171234567'))->toBe('0917***4567')
        ->and(PhoneNumber::mask('garbage'))->toBe('***');
});
