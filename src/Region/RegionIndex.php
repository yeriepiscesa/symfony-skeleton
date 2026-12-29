<?php

namespace App\Region;

use PDO;
use UnexpectedValueException;

final class RegionIndex
{
    /**
     * @param iterable<mixed> $countries
     * @param iterable<mixed> $cities
     * @return array{int, int, int, int}
     */
    public static function build(PDO $db, iterable $countries, iterable $cities): array
    {
        $db->exec(<<<'SQL'
            CREATE TABLE countries (id INTEGER PRIMARY KEY, code TEXT UNIQUE NOT NULL, name_en TEXT, name_id TEXT);
            CREATE TABLE states (id INTEGER PRIMARY KEY, country TEXT NOT NULL, name_en TEXT, name_id TEXT);
            CREATE TABLE cities (id INTEGER PRIMARY KEY, country TEXT NOT NULL, state INTEGER, name_en TEXT, name_id TEXT);
            CREATE TABLE history (path TEXT PRIMARY KEY, name_en TEXT NOT NULL, name_id TEXT NOT NULL);
            CREATE INDEX states_country ON states(country);
            CREATE INDEX cities_parent ON cities(country, state);
            SQL);
        $countryInsert = $db->prepare('INSERT INTO countries VALUES (?, ?, ?, ?)');
        $stateInsert = $db->prepare('INSERT INTO states VALUES (?, ?, ?, ?)');
        $cityInsert = $db->prepare('INSERT INTO cities VALUES (?, ?, ?, ?, ?)');
        $parents = $states = $pending = [];
        foreach ($countries as $country) {
            $country = self::record($country);
            $code = $country['iso2'] ?? null;
            if (!is_string($code) || !preg_match('/^[A-Z]{2}$/D', $code)) {
                throw new UnexpectedValueException('Invalid country code.');
            }
            $parents[$country['id']] = [$code, $country['name']];
            $countryInsert->execute([$country['id'], $code, ...self::labels($country)]);

            foreach (self::children($country['states'] ?? null) as $state) {
                $state = self::record($state);
                $states[$state['id']] = [$code, $state['iso2'] ?? null, $state['name']];
                $stateInsert->execute([$state['id'], $code, ...self::labels($state)]);
                self::collect($pending, $state['cities'] ?? null, $code, $state['id']);
            }
            if (array_key_exists('cities', $country)) {
                self::collect($pending, $country['cities'], $code, null);
            }
        }

        $count = count($pending);
        $direct = 0;
        foreach ($cities as $city) {
            $city = self::record($city);
            $id = $city['id'];
            $code = $city['country_code'] ?? null;
            $country = $city['country_id'] ?? null;
            $state = $city['state_id'] ?? null;
            if (!is_int($country) || ($parents[$country] ?? null) !== [$code, $city['country_name'] ?? null]
                || !array_key_exists('state_id', $city) || !array_key_exists('state_code', $city) || !array_key_exists('state_name', $city)
                || ($pending[$id] ?? null) !== [$code, $state, $city['name']]) {
                throw new UnexpectedValueException("Missing, duplicate or inconsistent city $id.");
            }
            if (null === $state) {
                if (null !== $city['state_code'] || null !== $city['state_name']) {
                    throw new UnexpectedValueException("Ambiguous direct city $id.");
                }
                ++$direct;
            } elseif (!is_int($state) || ($states[$state] ?? null) !== [$code, $city['state_code'], $city['state_name']]) {
                throw new UnexpectedValueException("Inconsistent state for city $id.");
            }
            unset($pending[$id]);
            $cityInsert->execute([$id, $code, $state, ...self::labels($city)]);
        }
        if ($pending) {
            throw new UnexpectedValueException('Missing cities in flat export.');
        }

        return [count($parents), count($states), $count, $direct];
    }

    /**
     * @param array<int, array{string, ?int, string}> $pending
     */
    private static function collect(array &$pending, mixed $cities, string $code, ?int $state): void
    {
        foreach (self::children($cities) as $city) {
            $city = self::record($city);
            if (isset($pending[$city['id']])) {
                throw new UnexpectedValueException('Duplicate city in hierarchy.');
            }
            $pending[$city['id']] = [$code, $state, $city['name']];
        }
    }

    /** @return list<mixed> */
    private static function children(mixed $rows): array
    {
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException('Expected a list of regions.');
        }

        return $rows;
    }

    /** @return array{id: int, name: string, ...} */
    private static function record(mixed $row): array
    {
        if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] <= 0
            || !is_string($row['name'] ?? null) || '' === trim($row['name'])) {
            throw new UnexpectedValueException('Invalid region ID or name.');
        }

        return $row;
    }

    /**
     * @param array{name: string, ...} $row
     * @return array{string, string}
     */
    private static function labels(array $row): array
    {
        $translations = $row['translations'] ?? [];
        if (!is_array($translations)) {
            throw new UnexpectedValueException('Invalid region translations.');
        }
        $labels = [];
        foreach (['en', 'id'] as $locale) {
            $value = $translations[$locale] ?? null;
            $labels[] = is_string($value) && '' !== trim($value) ? $value : $row['name'];
        }

        return $labels;
    }
}
