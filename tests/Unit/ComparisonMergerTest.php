<?php

use App\Services\Reports\ComparisonMerger;
use Illuminate\Support\Collection;

it('shows New when the baseline is zero and the current period has cases', function () {
    $merged = ComparisonMerger::merge(
        collect([['disease' => 'Fever', 'total' => 5]]),
        collect([['disease' => 'Fever', 'total' => 0]]),
        'disease',
    );

    expect($merged->first()['change_pct'])->toBe('New')
        ->and($merged->first()['current'])->toBe(5)
        ->and($merged->first()['compared'])->toBe(0)
        ->and($merged->first()['change'])->toBe(5);
});

it('shows 0.0% when both periods are zero', function () {
    $merged = ComparisonMerger::merge(
        collect([['disease' => 'Fever', 'total' => 0]]),
        collect([['disease' => 'Fever', 'total' => 0]]),
        'disease',
    );

    expect($merged->first()['change_pct'])->toBe('0.0%');
});

it('shows a negative percentage with a sign for a drop', function () {
    $merged = ComparisonMerger::merge(
        collect([['disease' => 'Fever', 'total' => 15]]),
        collect([['disease' => 'Fever', 'total' => 20]]),
        'disease',
    );

    expect($merged->first()['change_pct'])->toBe('-25.0%')
        ->and($merged->first()['change'])->toBe(-5);
});

it('shows a positive percentage with an explicit sign for a rise', function () {
    $merged = ComparisonMerger::merge(
        collect([['disease' => 'Fever', 'total' => 30]]),
        collect([['disease' => 'Fever', 'total' => 20]]),
        'disease',
    );

    expect($merged->first()['change_pct'])->toBe('+50.0%');
});

it('keeps a key present on only one side, zero-filling the other', function () {
    $merged = ComparisonMerger::merge(
        collect([['disease' => 'Fever', 'total' => 5]]),
        collect([['disease' => 'Cough', 'total' => 3]]),
        'disease',
    );

    expect($merged)->toHaveCount(2);

    $fever = $merged->firstWhere('disease', 'Fever');
    $cough = $merged->firstWhere('disease', 'Cough');

    expect($fever['current'])->toBe(5)->and($fever['compared'])->toBe(0)
        ->and($cough['current'])->toBe(0)->and($cough['compared'])->toBe(3);
});

it('uses a custom value field when given one', function () {
    $merged = ComparisonMerger::merge(
        collect([['item_name' => 'Paracetamol', 'total_quantity' => 40]]),
        collect([['item_name' => 'Paracetamol', 'total_quantity' => 25]]),
        'item_name',
        'total_quantity',
    );

    expect($merged->first()['current'])->toBe(40)->and($merged->first()['compared'])->toBe(25);
});

it('returns a Collection instance', function () {
    expect(ComparisonMerger::merge(collect(), collect(), 'key'))->toBeInstanceOf(Collection::class);
});
