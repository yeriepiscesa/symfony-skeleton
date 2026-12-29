<?php

namespace App\Tests\ProfileBuilder;

use ProfileBuilder\RegionCatalog;

final class MemoryRegionCatalog implements RegionCatalog
{
    public function countries(string $locale): array
    {
        return [
            'ID' => 'id' === $locale ? 'Indonesia' : 'Indonesia',
            'SG' => 'id' === $locale ? 'Singapura' : 'Singapore',
            'EH' => 'id' === $locale ? 'Sahara Barat' : 'Western Sahara',
        ];
    }

    public function states(string $countryCode, string $locale): array
    {
        return match ($countryCode) {
            'ID' => [1 => 'id' === $locale ? 'Jawa Barat' : 'West Java'],
            default => [],
        };
    }

    public function cities(string $countryCode, ?int $stateId, string $query, string $locale): array
    {
        $cities = match ([$countryCode, $stateId]) {
            ['ID', 1] => [2 => 'id' === $locale ? 'Bandung' : 'Bandung'],
            ['SG', null] => [3 => 'id' === $locale ? 'Singapura' : 'Singapore'],
            ['EH', null] => [4 => 'Laayoune'],
            default => [],
        };
        if ('' === $query) {
            return $cities;
        }

        return array_filter($cities, static fn (string $label): bool => false !== mb_stripos($label, $query));
    }

    public function isActive(string $countryCode, ?int $stateId, ?int $cityId): bool
    {
        return match ([$countryCode, $stateId, $cityId]) {
            ['ID', null, null], ['ID', 1, null], ['ID', 1, 2],
            ['SG', null, null], ['SG', null, 3],
            ['EH', null, null], ['EH', null, 4] => true,
            default => false,
        };
    }

    public function label(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string
    {
        if (null !== $cityId) {
            return $this->cities($countryCode, $stateId, '', $locale)[$cityId]
                ?? (['ID', 9, 8] === [$countryCode, $stateId, $cityId] ? ('id' === $locale ? 'Kota lama' : 'Old town') : null);
        }
        if (null !== $stateId) {
            return $this->states($countryCode, $locale)[$stateId]
                ?? (['ID', 9] === [$countryCode, $stateId] ? ('id' === $locale ? 'Wilayah lama' : 'Old state') : null);
        }

        return $this->countries($locale)[$countryCode] ?? null;
    }
}
