<?php

namespace App\Models;

use App\Support\EventImages;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property int $user_id
 * @property string $type
 * @property string $status
 * @property int|null $created_time
 * @property float|null $latitude
 * @property float|null $longitude
 * @property array<string, mixed> $payload
 * @property-read int|null $attendees_count
 * @property-read string $name
 * @property-read string $description
 * @property-read string|null $venue
 * @property-read float|null $min_price
 * @property-read CarbonImmutable|null $starts_at
 * @property-read CarbonImmutable|null $ends_at
 * @property-read list<string> $images
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Attendee, $this> */
    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class);
    }

    // ---- Accessors over the denormalized JSON payload ----

    public function getNameAttribute(): string
    {
        $name = $this->payload['name'] ?? null;

        return is_string($name) ? $name : 'Untitled Event';
    }

    public function getDescriptionAttribute(): string
    {
        $description = $this->payload['description'] ?? null;

        return is_string($description) ? $description : '';
    }

    public function getVenueAttribute(): ?string
    {
        $venue = $this->payload['venue'] ?? null;

        return is_array($venue) && isset($venue['name']) && is_string($venue['name']) ? $venue['name'] : null;
    }

    public function getMinPriceAttribute(): ?float
    {
        $pricing = $this->payload['pricing'] ?? null;

        return is_array($pricing) && isset($pricing['min_price']) && is_numeric($pricing['min_price'])
            ? (float) $pricing['min_price']
            : null;
    }

    public function getStartsAtAttribute(): ?CarbonImmutable
    {
        $schedule = $this->payload['schedule'] ?? null;
        $ts = is_array($schedule) && isset($schedule['starts_at']) ? $schedule['starts_at'] : $this->created_time;

        return is_numeric($ts) ? CarbonImmutable::createFromTimestamp((int) $ts, 'UTC') : null;
    }

    public function getEndsAtAttribute(): ?CarbonImmutable
    {
        $schedule = $this->payload['schedule'] ?? null;
        $ts = is_array($schedule) && isset($schedule['ends_at']) ? $schedule['ends_at'] : null;

        return is_numeric($ts) ? CarbonImmutable::createFromTimestamp((int) $ts, 'UTC') : null;
    }

    /** @return list<string> */
    public function getImagesAttribute(): array
    {
        return EventImages::for($this->id, $this->type);
    }
}
