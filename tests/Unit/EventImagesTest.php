<?php

use App\Support\EventImages;

it('returns at least two local image urls', function () {
    $images = EventImages::for('abc-123', 'concert');

    expect(count($images))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(3);

    foreach ($images as $url) {
        expect($url)->toStartWith('/images/events/')->toEndWith('.svg');
    }
});

it('is deterministic for the same id', function () {
    expect(EventImages::for('event-xyz', 'meetup'))
        ->toBe(EventImages::for('event-xyz', 'meetup'));
});

it('returns unique images within a single event', function () {
    $images = EventImages::for('dedupe-check', 'festival');

    expect($images)->toBe(array_values(array_unique($images)));
});

it('biases the first image by category', function () {
    expect(EventImages::for('any-id', 'concert')[0])->toBe('/images/events/event-01.svg')
        ->and(EventImages::for('any-id', 'conference')[0])->toBe('/images/events/event-02.svg');
});

it('varies image sets across different ids', function () {
    $a = EventImages::for('id-aaaaa', 'meetup');
    $b = EventImages::for('id-zzzzz', 'meetup');

    // Same category fixes the first image; the trailing picks should differ.
    expect($a)->not->toBe($b);
});
