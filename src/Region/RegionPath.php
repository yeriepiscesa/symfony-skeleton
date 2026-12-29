<?php

namespace App\Region;

final class RegionPath
{
    public static function key(string $country, ?int $state, ?int $city): string
    {
        return $country.'|'.($state ?? '').'|'.($city ?? '');
    }

    /** @return array{country_code: string, state_id: ?int, city_id: ?int}|null */
    public static function parse(mixed $value): ?array
    {
        if (!is_array($value) || 3 !== count($value) || !isset($value['country_code'])
            || !array_key_exists('state_id', $value) || !array_key_exists('city_id', $value)) {
            return null;
        }
        $country = $value['country_code'];
        $state = $value['state_id'];
        $city = $value['city_id'];
        if (!is_string($country) || !preg_match('/^[A-Z]{2}$/D', $country)
            || (null !== $state && (!is_int($state) || $state <= 0))
            || (null !== $city && (!is_int($city) || $city <= 0))) {
            return null;
        }

        return ['country_code' => $country, 'state_id' => $state, 'city_id' => $city];
    }
}
