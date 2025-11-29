<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Setting extends Model
{
    protected $fillable = [
        'area',
        'name', 
        'value',
        'description'
    ];

    protected $casts = [
        'value' => 'json'
    ];

    /**
     * Get a setting value by area and name
     */
    public static function getValue(string $area, string $name, $default = null)
    {
        $setting = self::where('area', $area)->where('name', $name)->first();
        return $setting ? $setting->value : $default;
    }

    /**
     * Set a setting value by area and name
     */
    public static function setValue(string $area, string $name, $value, string $description = null): self
    {
        return self::updateOrCreate(
            ['area' => $area, 'name' => $name],
            [
                'value' => $value,
                'description' => $description
            ]
        );
    }

    /**
     * Get all settings for a specific area
     */
    public static function getAreaSettings(string $area): array
    {
        return self::where('area', $area)
            ->pluck('value', 'name')
            ->toArray();
    }

    /**
     * Get formatted value for display
     */
    protected function displayValue(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (is_numeric($this->value)) {
                    return number_format($this->value, 2);
                }
                return $this->value;
            }
        );
    }
}
