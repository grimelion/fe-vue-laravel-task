<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property float $lat
 * @property float $lng
 * @property string|null $city
 * @property string|null $country
 * @property string|null $display_name
 * @property string|null $timezone
 * @property string $source
 */
class GeocodedLocation extends Model
{
    protected $fillable = [
        'lat',
        'lng',
        'city',
        'country',
        'display_name',
        'timezone',
        'source',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function label(): string
    {
        return $this->display_name
            ?? trim(implode(', ', array_filter([$this->city, $this->country])))
            ?: 'Unknown location';
    }
}
