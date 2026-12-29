<?php

namespace App\Region;

use Doctrine\DBAL\Connection;
use PDO;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * @phpstan-type Path array{country_code: string, state_id: ?int, city_id: ?int}
 * @phpstan-type Preview array{
 *     deleted: int, replaced: int, reparented: int, renamed: int,
 *     stored: int, affected: int, inactive: int, blocked: bool, reasons: list<string>
 * }
 */
final class RegionCatalogUpdate
{
    public function __construct(private readonly ?Connection $connection = null)
    {
    }

    /**
     * @param array{reviewed?: bool, cities?: array<int, int>, states?: array<int, int>, countries?: array<string, string>}|null $mapping
     * @return Preview
     */
    public function preview(string $active, string $candidate, ?string $migrations = null, ?array $mapping = null): array
    {
        $diff = $this->diff($active, $candidate, $migrations);
        $references = $this->references();
        $affected = 0;
        $inactive = 0;
        $ambiguous = false;
        foreach ($references as $reference) {
            if ($reference['inactive']) {
                ++$inactive;
            }
            if ($reference['ambiguous']) {
                $ambiguous = true;
                ++$affected;
                continue;
            }
            $status = $this->status($diff, $reference['path']);
            if ('ambiguous' === $status) {
                $ambiguous = true;
            }
            if ('unchanged' !== $status) {
                ++$affected;
            }
        }

        $reasons = [];
        if ($diff['replaced'] && !$this->mappingCovers($mapping, $diff['replacedIds'])) {
            $reasons[] = 'Old keys would point to a different identity without a reviewed mapping.';
        }
        if ($ambiguous) {
            $reasons[] = 'Stored region references are ambiguous.';
        }
        if ($mapping && true !== ($mapping['reviewed'] ?? false)) {
            $reasons[] = 'Mapping is not reviewed.';
        }
        if ($mapping && $diff['replaced'] && !$this->connection && $references) {
            $reasons[] = 'Stored region references cannot be remapped.';
        }

        return [
            'deleted' => count($diff['deleted']),
            'replaced' => count($diff['replaced']),
            'reparented' => count($diff['reparented']),
            'renamed' => count($diff['renamed']),
            'stored' => count($references),
            'affected' => $affected,
            'inactive' => $inactive,
            'blocked' => [] !== $reasons,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param array{reviewed?: bool, cities?: array<int, int>, states?: array<int, int>, countries?: array<string, string>}|null $mapping
     * @return Preview
     */
    public function activate(string $active, string $candidate, ?string $migrations = null, ?array $mapping = null): array
    {
        $preview = $this->preview($active, $candidate, $migrations, $mapping);
        if ($preview['blocked']) {
            throw new RuntimeException($preview['reasons'][0]);
        }

        $this->archive($active, $candidate);
        $backup = $active.'.bak';
        $fs = new Filesystem();
        $fs->copy($active, $backup, true);
        chmod($backup, 0600);
        $connection = $this->connection;
        $rewritten = false;
        if ($mapping && $connection) {
            $connection->beginTransaction();
            $rewritten = true;
        }
        try {
            if ($rewritten) {
                $this->rewrite($candidate, $mapping);
            }
            if (!rename($candidate, $active)) {
                throw new RuntimeException('Cannot activate the region catalog.');
            }
            chmod($active, 0600);
            if ($connection && $connection->isTransactionActive()) {
                $connection->commit();
            }
        } catch (\Throwable $error) {
            if ($connection && $connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if (is_file($backup) && !is_file($active)) {
                $fs->copy($backup, $active, true);
            } elseif (is_file($backup)) {
                $fs->copy($backup, $active, true);
            }
            throw $error instanceof RuntimeException ? $error : new RuntimeException('Cannot activate the region catalog.', 0, $error);
        }

        return $preview;
    }

    public function copyHistory(string $from, string $to): void
    {
        $old = new PDO('sqlite:'.$from);
        $new = new PDO('sqlite:'.$to);
        $new->exec('CREATE TABLE IF NOT EXISTS history (path TEXT PRIMARY KEY, name_en TEXT NOT NULL, name_id TEXT NOT NULL)');
        $history = $old->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'history'");
        if (!$history || false === $history->fetchColumn()) {
            return;
        }
        $insert = $new->prepare('INSERT OR REPLACE INTO history VALUES (?, ?, ?)');
        $previous = $old->query('SELECT path, name_en, name_id FROM history');
        if (!$previous) {
            throw new RuntimeException('Cannot copy historical region labels.');
        }
        foreach ($this->rows($previous) as $row) {
            $insert->execute([$this->text($row['path'] ?? null), $this->text($row['name_en'] ?? null), $this->text($row['name_id'] ?? null)]);
        }
    }

    public function restore(string $active): void
    {
        $backup = $active.'.bak';
        if (!is_file($backup)) {
            throw new RuntimeException('No previous region snapshot is available.');
        }
        $fs = new Filesystem();
        $stage = $active.'.restore';
        $fs->copy($backup, $stage, true);
        if (!rename($stage, $active)) {
            $fs->remove($stage);
            throw new RuntimeException('Cannot restore the region catalog.');
        }
        chmod($active, 0600);
    }

    /**
     * @return array{reviewed: bool, cities: array<int, int>, states: array<int, int>, countries: array<string, string>}
     */
    public function mappingFromFile(string $path): array
    {
        $decoded = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid region mapping.');
        }
        $mapping = ['reviewed' => true === ($decoded['reviewed'] ?? false), 'cities' => [], 'states' => [], 'countries' => []];
        foreach (['cities', 'states'] as $table) {
            $rows = $decoded[$table] ?? [];
            if (!is_array($rows)) {
                throw new RuntimeException('Invalid region mapping.');
            }
            foreach ($rows as $from => $to) {
                if (!is_numeric($from) || !is_int($to) || $to <= 0) {
                    throw new RuntimeException('Invalid region mapping.');
                }
                $mapping[$table][(int) $from] = $to;
            }
        }
        $countries = $decoded['countries'] ?? [];
        if (!is_array($countries)) {
            throw new RuntimeException('Invalid region mapping.');
        }
        foreach ($countries as $from => $to) {
            if (!is_string($from) || !is_string($to) || !preg_match('/^[A-Z]{2}$/D', $from) || !preg_match('/^[A-Z]{2}$/D', $to)) {
                throw new RuntimeException('Invalid region mapping.');
            }
            $mapping['countries'][$from] = $to;
        }

        return $mapping;
    }

    /**
     * @return array{
     *     deleted: array<string, true>, replaced: array<string, true>, reparented: array<string, true>, renamed: array<string, true>,
     *     replacedIds: array{cities: array<int, true>, states: array<int, true>, countries: array<string, true>}
     * }
     */
    private function diff(string $active, string $candidate, ?string $migrations): array
    {
        $old = $this->snapshot($active);
        $new = $this->snapshot($candidate);
        $archive = null !== $migrations ? RegionMigrations::read($migrations) : null;
        $deleted = $replaced = $reparented = $renamed = [];
        $replacedIds = ['cities' => [], 'states' => [], 'countries' => []];

        foreach ($old['countries'] as $code => $country) {
            $next = $new['countries'][$code] ?? null;
            $path = RegionPath::key($code, null, null);
            if (null === $next) {
                $deleted[$path] = true;
                continue;
            }
            if ($next['id'] !== $country['id'] || (null !== $archive && isset($archive['identity']['countries:'.$country['id']]))) {
                $replaced[$path] = true;
                $replacedIds['countries'][$code] = true;
                continue;
            }
            if ($next['name_en'] !== $country['name_en'] || $next['name_id'] !== $country['name_id']) {
                $renamed[$path] = true;
            }
        }
        foreach ($old['states'] as $id => $state) {
            $next = $new['states'][$id] ?? null;
            $path = RegionPath::key($state['country'], $id, null);
            $removed = null !== $archive && isset($archive['removed']['states:'.$id]);
            if (null === $next) {
                $deleted[$path] = true;
                continue;
            }
            if ($removed) {
                $replaced[$path] = true;
                $replacedIds['states'][$id] = true;
                continue;
            }
            if ($next['country'] !== $state['country'] || (null !== $archive && isset($archive['identity']['states:'.$id]))) {
                $replaced[$path] = true;
                $replacedIds['states'][$id] = true;
                continue;
            }
            if ($next['name_en'] !== $state['name_en'] || $next['name_id'] !== $state['name_id']) {
                $renamed[$path] = true;
            }
        }
        foreach ($old['cities'] as $id => $city) {
            $next = $new['cities'][$id] ?? null;
            $path = RegionPath::key($city['country'], $city['state'], $id);
            $removed = null !== $archive && isset($archive['removed']['cities:'.$id]);
            if (null === $next) {
                $deleted[$path] = true;
                continue;
            }
            if ($removed) {
                $replaced[$path] = true;
                $replacedIds['cities'][$id] = true;
                continue;
            }
            $identityChanged = (null !== $archive && isset($archive['identity']['cities:'.$id]))
                || ($next['country'] !== $city['country'])
                || ($next['state'] !== $city['state'] && $next['name_en'] !== $city['name_en']);
            if ($identityChanged) {
                $replaced[$path] = true;
                $replacedIds['cities'][$id] = true;
                continue;
            }
            if ($next['state'] !== $city['state'] || (null !== $archive && isset($archive['parents']['cities:'.$id]))) {
                $reparented[$path] = true;
                continue;
            }
            if ($next['name_en'] !== $city['name_en'] || $next['name_id'] !== $city['name_id'] || (null !== $archive && isset($archive['names']['cities:'.$id]))) {
                $renamed[$path] = true;
            }
        }

        if (null !== $archive) {
            foreach ($archive['removed'] as $row) {
                if ('cities' === $row['table'] && isset($new['cities'][$row['id']], $old['cities'][$row['id']])) {
                    $city = $old['cities'][$row['id']];
                    $replaced[RegionPath::key($city['country'], $city['state'], $row['id'])] = true;
                    $replacedIds['cities'][$row['id']] = true;
                }
            }
        }

        return compact('deleted', 'replaced', 'reparented', 'renamed', 'replacedIds');
    }

    /**
     * @return array{
     *     countries: array<string, array{id: int, name_en: string, name_id: string}>,
     *     states: array<int, array{country: string, name_en: string, name_id: string}>,
     *     cities: array<int, array{country: string, state: ?int, name_en: string, name_id: string}>
     * }
     */
    private function snapshot(string $path): array
    {
        $db = new PDO('sqlite:'.$path);
        $countries = $states = $cities = [];
        $countryQuery = $db->query('SELECT id, code, name_en, name_id FROM countries');
        $stateQuery = $db->query('SELECT id, country, name_en, name_id FROM states');
        $cityQuery = $db->query('SELECT id, country, state, name_en, name_id FROM cities');
        if (!$countryQuery || !$stateQuery || !$cityQuery) {
            throw new RuntimeException('Cannot read the region catalog.');
        }
        foreach ($this->rows($countryQuery) as $row) {
            $countries[$this->text($row['code'] ?? null)] = [
                'id' => $this->id($row['id'] ?? null),
                'name_en' => $this->text($row['name_en'] ?? null),
                'name_id' => $this->text($row['name_id'] ?? null),
            ];
        }
        foreach ($this->rows($stateQuery) as $row) {
            $states[$this->id($row['id'] ?? null)] = [
                'country' => $this->text($row['country'] ?? null),
                'name_en' => $this->text($row['name_en'] ?? null),
                'name_id' => $this->text($row['name_id'] ?? null),
            ];
        }
        foreach ($this->rows($cityQuery) as $row) {
            $cities[$this->id($row['id'] ?? null)] = [
                'country' => $this->text($row['country'] ?? null),
                'state' => $this->optionalId($row['state'] ?? null),
                'name_en' => $this->text($row['name_en'] ?? null),
                'name_id' => $this->text($row['name_id'] ?? null),
            ];
        }

        return compact('countries', 'states', 'cities');
    }

    /**
     * @param array{deleted: array<string, true>, replaced: array<string, true>, reparented: array<string, true>, renamed: array<string, true>} $diff
     * @param Path $path
     */
    private function status(array $diff, array $path): string
    {
        $key = RegionPath::key($path['country_code'], $path['state_id'], $path['city_id']);
        foreach (['replaced', 'deleted', 'reparented', 'renamed'] as $status) {
            if (isset($diff[$status][$key])) {
                return $status;
            }
        }
        $country = RegionPath::key($path['country_code'], null, null);
        $state = null === $path['state_id'] ? null : RegionPath::key($path['country_code'], $path['state_id'], null);
        foreach ([$country, $state] as $parent) {
            if (null !== $parent && (isset($diff['replaced'][$parent]) || isset($diff['deleted'][$parent]))) {
                return 'ambiguous';
            }
        }

        return 'unchanged';
    }

    /**
     * @return list<array{path: Path, inactive: bool, ambiguous: bool}>
     */
    private function references(): array
    {
        if (!$this->connection) {
            return [];
        }
        $fields = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT s.code AS set_code, f.code AS field_code, s.target AS target, s.active AS set_active, f.active AS field_active
             FROM profile_fields f INNER JOIN profile_sets s ON s.id = f.profile_set_id WHERE f.type = 'region'",
        ) as $field) {
            $target = $field['target'] ?? null;
            if (!is_string($target)) {
                continue;
            }
            $fields[$target][] = $field;
        }
        $references = [];
        foreach (['user' => 'users', 'company_entity' => 'company_entities'] as $target => $table) {
            foreach ($this->connection->fetchAllAssociative('SELECT profile_data FROM '.$table.' WHERE profile_data IS NOT NULL') as $row) {
                $data = $row['profile_data'];
                if (is_string($data)) {
                    $data = json_decode($data, true);
                }
                if (!is_array($data)) {
                    continue;
                }
                foreach ($fields[$target] ?? [] as $field) {
                    $set = $field['set_code'] ?? null;
                    $code = $field['field_code'] ?? null;
                    if (!is_string($set) || !is_string($code)) {
                        continue;
                    }
                    $group = $data[$set] ?? null;
                    $value = is_array($group) ? ($group[$code] ?? null) : null;
                    if (null === $value) {
                        continue;
                    }
                    $path = RegionPath::parse($value);
                    $references[] = [
                        'path' => $path ?? ['country_code' => 'ZZ', 'state_id' => null, 'city_id' => null],
                        'inactive' => !(bool) $field['set_active'] || !(bool) $field['field_active'],
                        'ambiguous' => null === $path,
                    ];
                }
            }
        }

        return $references;
    }

    /**
     * @param array{reviewed?: bool, cities?: array<int, int>, states?: array<int, int>, countries?: array<string, string>}|null $mapping
     * @param array{cities: array<int, true>, states: array<int, true>, countries: array<string, true>} $replacedIds
     */
    private function mappingCovers(?array $mapping, array $replacedIds): bool
    {
        if (!$mapping || true !== ($mapping['reviewed'] ?? false)) {
            return false;
        }
        foreach (array_keys($replacedIds['cities']) as $id) {
            if (!isset($mapping['cities'][$id])) {
                return false;
            }
        }
        foreach (array_keys($replacedIds['states']) as $id) {
            if (!isset($mapping['states'][$id])) {
                return false;
            }
        }
        foreach (array_keys($replacedIds['countries']) as $code) {
            if (!isset($mapping['countries'][$code])) {
                return false;
            }
        }

        return true;
    }

    private function archive(string $active, string $candidate): void
    {
        $old = new PDO('sqlite:'.$active);
        $new = new PDO('sqlite:'.$candidate);
        $new->exec('CREATE TABLE IF NOT EXISTS history (path TEXT PRIMARY KEY, name_en TEXT NOT NULL, name_id TEXT NOT NULL)');
        $insert = $new->prepare('INSERT OR REPLACE INTO history VALUES (?, ?, ?)');
        $history = $old->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'history'");
        if ($history && false !== $history->fetchColumn()) {
            $previous = $old->query('SELECT path, name_en, name_id FROM history');
            if (!$previous) {
                throw new RuntimeException('Cannot archive historical region labels.');
            }
            foreach ($this->rows($previous) as $row) {
                $insert->execute([$this->text($row['path'] ?? null), $this->text($row['name_en'] ?? null), $this->text($row['name_id'] ?? null)]);
            }
        }
        foreach ([
            ['countries', 'code', null, null],
            ['states', 'country', 'id', null],
            ['cities', 'country', 'state', 'id'],
        ] as [$table, $country, $state, $city]) {
            $query = $old->query("SELECT * FROM $table");
            if (!$query) {
                throw new RuntimeException('Cannot archive historical region labels.');
            }
            foreach ($this->rows($query) as $row) {
                $path = RegionPath::key(
                    $this->text($row[$country] ?? null),
                    null === $state ? null : $this->optionalId($row[$state] ?? null),
                    null === $city ? null : $this->id($row[$city] ?? null),
                );
                $insert->execute([$path, $this->text($row['name_en'] ?? null), $this->text($row['name_id'] ?? null)]);
            }
        }
    }

    /** @param array{reviewed?: bool, cities?: array<int, int>, states?: array<int, int>, countries?: array<string, string>} $mapping */
    private function rewrite(string $candidate, array $mapping): void
    {
        if (!$this->connection) {
            return;
        }
        $catalog = new LocalRegionCatalog($candidate);
        $fields = $this->connection->fetchAllAssociative(
            "SELECT s.code AS set_code, f.code AS field_code, s.target AS target
             FROM profile_fields f INNER JOIN profile_sets s ON s.id = f.profile_set_id WHERE f.type = 'region'",
        );
        try {
            foreach (['user' => 'users', 'company_entity' => 'company_entities'] as $target => $table) {
                foreach ($this->connection->fetchAllAssociative('SELECT id, profile_data FROM '.$table.' WHERE profile_data IS NOT NULL') as $row) {
                    $data = $row['profile_data'];
                    if (is_string($data)) {
                        $data = json_decode($data, true);
                    }
                    if (!is_array($data)) {
                        continue;
                    }
                    $changed = false;
                    foreach ($fields as $field) {
                        $set = $field['set_code'] ?? null;
                        $code = $field['field_code'] ?? null;
                        if (($field['target'] ?? null) !== $target || !is_string($set) || !is_string($code)) {
                            continue;
                        }
                        $group = $data[$set] ?? null;
                        $path = RegionPath::parse(is_array($group) ? ($group[$code] ?? null) : null);
                        if (null === $path) {
                            continue;
                        }
                        $next = $this->mapped($catalog, $path, $mapping);
                        if ($next !== $path) {
                            if (!isset($data[$set]) || !is_array($data[$set])) {
                                continue;
                            }
                            $data[$set][$code] = $next;
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        $this->connection->update($table, ['profile_data' => json_encode($data, JSON_THROW_ON_ERROR)], ['id' => $row['id']]);
                    }
                }
            }
        } catch (\Throwable $error) {
            throw $error instanceof RuntimeException ? $error : new RuntimeException('Cannot apply the reviewed region mapping.', 0, $error);
        }
    }

    /**
     * @param Path $path
     * @param array{reviewed?: bool, cities?: array<int, int>, states?: array<int, int>, countries?: array<string, string>} $mapping
     * @return Path
     */
    private function mapped(LocalRegionCatalog $catalog, array $path, array $mapping): array
    {
        $country = $mapping['countries'][$path['country_code']] ?? $path['country_code'];
        $state = null === $path['state_id'] ? null : ($mapping['states'][$path['state_id']] ?? $path['state_id']);
        $city = null === $path['city_id'] ? null : ($mapping['cities'][$path['city_id']] ?? $path['city_id']);
        if (null !== $city) {
            $located = $this->locateCity($catalog->path, $city);
            if (null === $located) {
                throw new RuntimeException('Mapped region identity is missing.');
            }

            return $located;
        }
        if (!$catalog->isActive($country, $state, null)) {
            throw new RuntimeException('Mapped region identity is missing.');
        }

        return ['country_code' => $country, 'state_id' => $state, 'city_id' => null];
    }

    /** @return Path|null */
    private function locateCity(string $path, int $cityId): ?array
    {
        $db = new PDO('sqlite:'.$path);
        $statement = $db->prepare('SELECT country, state FROM cities WHERE id = ?');
        $statement->execute([$cityId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !isset($row['country'])) {
            return null;
        }

        return [
            'country_code' => $this->text($row['country']),
            'state_id' => $this->optionalId($row['state'] ?? null),
            'city_id' => $cityId,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(\PDOStatement $statement): array
    {
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $normalized = [];
            foreach ($row as $key => $value) {
                if (is_string($key)) {
                    $normalized[$key] = $value;
                }
            }
            $rows[] = $normalized;
        }

        return $rows;
    }

    private function text(mixed $value): string
    {
        if (!is_string($value) || '' === $value) {
            throw new RuntimeException('Cannot read the region catalog.');
        }

        return $value;
    }

    private function id(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value) && '0' !== $value) {
            return (int) $value;
        }

        throw new RuntimeException('Cannot read the region catalog.');
    }

    private function optionalId(mixed $value): ?int
    {
        return null === $value ? null : $this->id($value);
    }
}
