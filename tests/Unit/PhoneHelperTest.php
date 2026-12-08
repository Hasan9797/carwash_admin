<?php

declare(strict_types=1);

test('normalizes Uzbek phone input to the database representation', function (mixed $input) {
    expect(normalize_phone($input))->toBe('998901234567');
})->with([
    'formatted input' => '+998 90 123-45-67',
    'local nine-digit input' => '901234567',
    'Telegram contact input' => '+998901234567',
    'already normalized input' => 998901234567,
]);

test('normalizes spaced Telegram contacts and local numbers to canonical digits', function (mixed $input) {
    expect(normalize_phone($input))->toBe('998999893328');
})->with([
    'formatted Telegram contact' => '+998 99 989 33 28',
    'local nine-digit number' => '999893328',
]);

test('returns null for empty and invalid phone input', function (mixed $input) {
    expect(normalize_phone($input))->toBeNull();
})->with([
    'empty' => '',
    'missing' => null,
    'invalid country code' => '+1 555 123 4567',
    'wrong digit count' => '99890123456',
    'unsupported input type' => false,
]);

test('formats normalized phone numbers for display', function () {
    expect(format_phone('901234567'))->toBe('+998901234567')
        ->and(format_phone(null))->toBe('');
});
