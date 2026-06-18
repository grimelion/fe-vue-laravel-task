<?php

namespace App\Support;

/**
 * Maps an event to a deterministic set of locally-served placeholder images.
 *
 * Events don't carry real images; we ship a small local pool under
 * public/images/events and pick 2-3 per event by hashing its id (stable across
 * requests), with the first pick biased by the event category. No DB rows, no
 * external URLs — scales to the full seeded dataset.
 */
class EventImages
{
    public const POOL_SIZE = 12;

    /** Category => preferred first image (index into the pool). */
    private const CATEGORY_INDEX = [
        'concert' => 0,
        'conference' => 1,
        'meetup' => 2,
        'workshop' => 3,
        'festival' => 4,
        'sports' => 5,
        'networking' => 6,
        'exhibition' => 7,
    ];

    /**
     * @return list<string> 2-3 local image URLs, first biased by category.
     */
    public static function for(string $id, string $category = ''): array
    {
        $seed = crc32($id);
        $count = 2 + ($seed % 2); // 2 or 3

        $images = [self::url(self::CATEGORY_INDEX[$category] ?? ($seed % self::POOL_SIZE))];

        $idx = intdiv($seed, 7) % self::POOL_SIZE;
        while (count($images) < $count) {
            $candidate = self::url($idx);
            if (! in_array($candidate, $images, true)) {
                $images[] = $candidate;
            }
            $idx = ($idx + 1) % self::POOL_SIZE;
        }

        return $images;
    }

    private static function url(int $index): string
    {
        return sprintf('/images/events/event-%02d.svg', ($index % self::POOL_SIZE) + 1);
    }
}
