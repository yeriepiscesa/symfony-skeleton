<?php

namespace ProfileBuilder;

interface RegionCatalog
{
    /** @return array<string, string> Active country labels by ISO alpha-2 code. */
    public function countries(string $locale): array;

    /** @return array<int, string> Active state labels by ID. */
    public function states(string $countryCode, string $locale): array;

    /** @return array<int, string> Active city labels by ID. A null state selects direct children only. */
    public function cities(string $countryCode, ?int $stateId, string $query, string $locale): array;

    public function isActive(string $countryCode, ?int $stateId, ?int $cityId): bool;

    /** Include historical paths for display. */
    public function label(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string;
}
