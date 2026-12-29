<?php

namespace App\Region;

use PharData;
use RuntimeException;

final class RegionMigrations
{
    /**
     * @return array{
     *     removed: array<string, array{table: string, id: int, targets: list<array{table: string, id: int}>}>,
     *     identity: array<string, true>,
     *     parents: array<string, true>,
     *     names: array<string, true>
     * }
     */
    public static function read(string $archive, ?string $expectedSha256 = null): array
    {
        if (!is_file($archive) || (null !== $expectedSha256 && hash_file('sha256', $archive) !== $expectedSha256)) {
            throw new RuntimeException('Missing file or SHA-256 mismatch for migrations archive.');
        }

        $directory = sys_get_temp_dir().'/sim-migrations-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        try {
            $local = $directory.'.tar.gz';
            copy($archive, $local);
            $tar = $directory.'.tar';
            if (str_ends_with($archive, '.gz')) {
                (new PharData($local))->decompress();
                $extracted = $tar;
            } else {
                $extracted = $local;
            }
            (new PharData($extracted))->extractTo($directory);
            foreach ([$local, $tar] as $temp) {
                if (is_file($temp)) {
                    unlink($temp);
                }
            }

            $root = self::root($directory);
            self::assertManifest($root);
            $removed = [];
            foreach (self::lines($root.'/removed_ids.jsonl') as $row) {
                $table = $row['old_table'] ?? $row['table'] ?? null;
                $id = $row['old_id'] ?? $row['id'] ?? null;
                if (!is_string($table) || !is_int($id) || $id <= 0) {
                    throw new RuntimeException('Ambiguous migrations archive.');
                }
                $targets = [];
                $current = $row['current_targets'] ?? $row['targets'] ?? [];
                if (!is_array($current)) {
                    throw new RuntimeException('Ambiguous migrations archive.');
                }
                foreach ($current as $target) {
                    if (!is_array($target) || !is_string($target['table'] ?? null) || !is_int($target['id'] ?? null)) {
                        continue;
                    }
                    $targets[] = ['table' => $target['table'], 'id' => $target['id']];
                }
                $removed[$table.':'.$id] = ['table' => $table, 'id' => $id, 'targets' => $targets];
            }
            $identity = [];
            foreach (self::lines($root.'/identity_changes.jsonl') as $row) {
                $table = $row['table'] ?? $row['old_table'] ?? null;
                $id = $row['id'] ?? $row['old_id'] ?? null;
                if (!is_string($table) || !is_int($id)) {
                    throw new RuntimeException('Ambiguous migrations archive.');
                }
                $identity[$table.':'.$id] = true;
            }
            $parents = $names = [];
            foreach (self::lines($root.'/changed_fields.jsonl') as $row) {
                $table = $row['table'] ?? null;
                $id = $row['id'] ?? null;
                $field = $row['field'] ?? null;
                if (!is_string($table) || !is_int($id) || !is_string($field)) {
                    throw new RuntimeException('Ambiguous migrations archive.');
                }
                $key = $table.':'.$id;
                if (in_array($field, ['state_id', 'country_id', 'country_code', 'state_code'], true)) {
                    $parents[$key] = true;
                }
                if ('name' === $field || str_starts_with($field, 'translations.')) {
                    $names[$key] = true;
                }
            }

            return ['removed' => $removed, 'identity' => $identity, 'parents' => $parents, 'names' => $names];
        } finally {
            self::remove($directory);
        }
    }

    public static function locate(string $source, string $fromRelease): ?string
    {
        $path = $source.'/migrations-from-'.$fromRelease.'.tar.gz';

        return is_file($path) ? $path : null;
    }

    private static function root(string $directory): string
    {
        if (is_file($directory.'/release_manifest.json')) {
            return $directory;
        }
        $matches = glob($directory.'/*/release_manifest.json');
        if (false === $matches || 1 !== count($matches)) {
            throw new RuntimeException('Ambiguous migrations archive.');
        }

        return dirname($matches[0]);
    }

    private static function assertManifest(string $root): void
    {
        $manifest = json_decode((string) file_get_contents($root.'/release_manifest.json'), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !is_array($manifest['files'] ?? null) || 3 !== ($manifest['migration_format_version'] ?? null)) {
            throw new RuntimeException('Ambiguous migrations archive.');
        }
        foreach (['removed_ids.jsonl', 'added_ids.jsonl', 'identity_changes.jsonl', 'changed_fields.jsonl'] as $name) {
            $expected = $manifest['files'][$name] ?? null;
            $path = $root.'/'.$name;
            if (!is_string($expected) || !is_file($path) || hash_file('sha256', $path) !== $expected) {
                throw new RuntimeException('Missing file or SHA-256 mismatch for '.$name.'.');
            }
        }
    }

    /** @return \Generator<int, array<string, mixed>> */
    private static function lines(string $path): \Generator
    {
        $handle = fopen($path, 'r');
        if (false === $handle) {
            throw new RuntimeException('Cannot read migrations archive.');
        }
        try {
            while (false !== ($line = fgets($handle))) {
                $line = trim($line);
                if ('' === $line) {
                    continue;
                }
                $row = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
                if (!is_array($row)) {
                    throw new RuntimeException('Ambiguous migrations archive.');
                }
                /** @var array<string, mixed> $row */
                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }

    private static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
