<?php

namespace App\Region;

use PDO;
use Pdo\Sqlite;
use ProfileBuilder\RegionCatalog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class LocalRegionCatalog implements RegionCatalog
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/regions/catalog.sqlite')]
        public string $path,
    ) {
    }

    public function countries(string $locale): array
    {
        /** @var array<string, string> */
        return $this->labels('code', 'countries', $locale);
    }

    public function states(string $countryCode, string $locale): array
    {
        /** @var array<int, string> */
        return $this->labels('id', 'states WHERE country = ?', $locale, [$countryCode]);
    }

    public function cities(string $countryCode, ?int $stateId, string $query, string $locale): array
    {
        /** @var array<int, string> */
        return $this->labels('id', 'cities WHERE country = ? AND state IS ?', $locale, [$countryCode, $stateId], $query);
    }

    public function isActive(string $countryCode, ?int $stateId, ?int $cityId): bool
    {
        return null !== $this->currentLabel($countryCode, $stateId, $cityId, 'en');
    }

    public function label(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string
    {
        return $this->currentLabel($countryCode, $stateId, $cityId, $locale)
            ?? $this->historicalLabel($countryCode, $stateId, $cityId, $locale);
    }

    private function currentLabel(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string
    {
        if (null !== $cityId) {
            return $this->labels('id', 'cities WHERE id = ? AND country = ? AND state IS ?', $locale, [$cityId, $countryCode, $stateId])[$cityId] ?? null;
        }

        return null === $stateId
            ? ($this->countries($locale)[$countryCode] ?? null)
            : ($this->states($countryCode, $locale)[$stateId] ?? null);
    }

    private function historicalLabel(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string
    {
        if (!is_file($this->path)) {
            return null;
        }

        $db = new Sqlite('sqlite:'.$this->path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
        $table = $db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'history'");
        if (!$table || false === $table->fetchColumn()) {
            return null;
        }
        $column = 'id' === $locale ? 'name_id' : 'name_en';
        $statement = $db->prepare("SELECT $column FROM history WHERE path = ?");
        $statement->execute([RegionPath::key($countryCode, $stateId, $cityId)]);
        $label = $statement->fetchColumn();

        return is_string($label) ? $label : null;
    }

    /**
     * @param list<int|string|null> $params
     * @return array<array-key, string>
     */
    private function labels(string $key, string $from, string $locale, array $params = [], string $query = ''): array
    {
        if (!is_file($this->path)) {
            return [];
        }

        $db = new Sqlite('sqlite:'.$this->path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
        $column = 'id' === $locale ? 'name_id' : 'name_en';
        $statement = $db->prepare("SELECT $key, $column FROM $from ORDER BY $column, $key");
        $statement->execute($params);
        /** @var array<array-key, string> $labels */
        $labels = $statement->fetchAll(PDO::FETCH_KEY_PAIR);

        return '' === $query ? $labels : array_filter($labels, static fn (string $label): bool => false !== mb_stripos($label, $query));
    }
}
