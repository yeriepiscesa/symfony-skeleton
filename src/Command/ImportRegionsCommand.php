<?php

namespace App\Command;

use App\Region\LocalRegionCatalog;
use App\Region\RegionCatalogUpdate;
use App\Region\RegionIndex;
use App\Region\RegionMigrations;
use PDO;
use RuntimeException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(name: 'app:regions:import', description: 'Verify and install the local SIM region catalog')]
final class ImportRegionsCommand
{
    private const TAG = 'v6.6.0-export.2';
    private const CREDIT = "Data by Countries States Cities Database https://github.com/dr5hn/countries-states-cities-database\nODbL 1.0 https://opendatacommons.org/licenses/odbl/1-0/";
    private const TREE = 'json-countries+states+cities.json.gz';
    private const CITIES = 'json-cities.json.gz';
    private const SHA256 = [
        self::TREE => '1bf9e91c818ea26fcb959bcc17362a423858c7cd933ab91199dafa8639e24d7b',
        self::CITIES => 'b6edce759687feadc5c510d22adaa8d2812a34270434288045afac9f8c9f0259',
        'LICENSE' => '6042621cae96bbce3a10739b480a074e25b0ea23025c00d7874582ad2c47b780',
        'NOTICE-4-72-Clausula-Licencia-Abierta.txt' => '6d94032c8a4acd9da801682a96118192d0a2a309f785dfb5498085c8558a9f4d',
        'NOTICE-pc_rebuild_7-distribution-notices.txt' => '26253aea0cb5d917d9cd44f70fe41551fe0db28e54d18ace6982e9428e99bb8b',
        'NOTICE-Posti-postal-code-terms.txt' => 'ac57a024e144a0a1a2cd4b49be645d186b61e008087ab8264bc52edbcbcd0708',
        'NOTICE-SOURCES.txt' => 'afe050d35a6454ea8a4d15916722d0ce556f983812ac8730e70030ddcee046b0',
        'NOTICE-Unicode-3.0.txt' => '220ba0e1c43b99530d2d5bdb892a99dca0989414f51ab695ecd90163eaa1ec3b',
    ];

    public function __construct(private readonly ?RegionCatalogUpdate $updates = null)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        LocalRegionCatalog $catalog,
        #[Argument('Directory with both GZIP files, LICENSE and five notices')] string $source,
        #[Option('Verify the snapshot without activating it')] bool $dryRun = false,
        #[Option('Reviewed mapping JSON for replaced region identities')] ?string $mapping = null,
        #[Option('migrations-from-<release>.tar.gz for the active snapshot')] ?string $migrations = null,
    ): int {
        $io->writeln(self::CREDIT);
        $updates = $this->updates ?? new RegionCatalogUpdate();
        $files = [];
        foreach (self::SHA256 as $name => $hash) {
            $path = $source.'/'.$name;
            if (!is_file($path) || false === ($bytes = file_get_contents($path)) || hash('sha256', $bytes) !== $hash) {
                $io->error("Missing file or SHA-256 mismatch for $name.");

                return Command::FAILURE;
            }
            $files[$name] = $bytes;
        }

        $directory = dirname($catalog->path);
        $fs = new Filesystem();
        $fs->mkdir($directory, 0700);
        $stage = $fs->tempnam($directory, '.import-');
        try {
            $db = new PDO('sqlite:'.$stage);
            $db->beginTransaction();
            $totals = RegionIndex::build($db, self::records($files[self::TREE]), self::records($files[self::CITIES]));
            if ([250, 5327, 178546, 3] !== $totals) {
                throw new RuntimeException('Unexpected region counts.');
            }
            unset($files[self::TREE], $files[self::CITIES]);
            $db->exec('CREATE TABLE sources (name TEXT PRIMARY KEY, content TEXT NOT NULL)');
            $insert = $db->prepare('INSERT INTO sources VALUES (?, ?)');
            foreach (['release' => self::TAG, 'credit' => self::CREDIT] + $files as $name => $content) {
                $insert->execute([$name, $content]);
            }
            $db->commit();
            $io->writeln(self::TAG.' — '.vsprintf('%d countries, %d states, %d cities (%d direct)', $totals));
            unset($insert);
            if (is_file($catalog->path)) {
                $updates->copyHistory($catalog->path, $stage);
                $activeRelease = self::activeRelease($catalog->path);
                if (self::TAG === $activeRelease) {
                    self::checkReimport($db, $catalog->path);
                    $io->writeln('Reimport, no region changes.');
                    unset($db);
                    if (!$dryRun && !rename($stage, $catalog->path)) {
                        throw new RuntimeException('Cannot activate the region catalog.');
                    }
                } else {
                    $archive = $migrations ?? (is_string($activeRelease) ? RegionMigrations::locate($source, $activeRelease) : null);
                    $reviewed = null !== $mapping ? $updates->mappingFromFile($mapping) : null;
                    $preview = $updates->preview($catalog->path, $stage, $archive, $reviewed);
                    $io->writeln(sprintf(
                        'Catalog preview: %d deleted, %d replaced, %d reparented, %d renamed; %d stored references, %d affected, %d inactive.',
                        $preview['deleted'], $preview['replaced'], $preview['reparented'], $preview['renamed'],
                        $preview['stored'], $preview['affected'], $preview['inactive'],
                    ));
                    if ($preview['blocked']) {
                        throw new RuntimeException($preview['reasons'][0]);
                    }
                    unset($db);
                    if (!$dryRun) {
                        $updates->activate($catalog->path, $stage, $archive, $reviewed);
                    }
                }
            } else {
                $io->writeln('First installation.');
                unset($db);
                if (!$dryRun && !rename($stage, $catalog->path)) {
                    throw new RuntimeException('Cannot activate the region catalog.');
                }
            }
        } finally {
            if (is_file($stage)) {
                $fs->remove($stage);
            }
        }
        $io->success($dryRun ? 'Preview only.' : 'Catalog activated.');

        return Command::SUCCESS;
    }

    private static function activeRelease(string $path): ?string
    {
        $db = new PDO('sqlite:'.$path);
        $release = $db->query("SELECT content FROM sources WHERE name = 'release'");
        $value = $release ? $release->fetchColumn() : false;

        return is_string($value) ? $value : null;
    }

    private static function checkReimport(PDO $db, string $path): void
    {
        $db->prepare('ATTACH DATABASE ? AS active')->execute([$path]);
        $release = $db->query("SELECT content FROM active.sources WHERE name = 'release'");
        if (!$release || self::TAG !== $release->fetchColumn()) {
            throw new RuntimeException('Different release. Review historical references before switching.');
        }
        foreach (['countries', 'states', 'cities'] as $table) {
            foreach (['main', 'active'] as $schema) {
                $other = 'main' === $schema ? 'active' : 'main';
                $diff = $db->query("SELECT * FROM $schema.$table EXCEPT SELECT * FROM $other.$table LIMIT 1");
                if (!$diff || false !== $diff->fetch()) {
                    throw new RuntimeException('Region data differs. Review the active snapshot before switching.');
                }
            }
        }
    }

    /** @return \Generator<int, mixed> */
    private static function records(string $bytes): \Generator
    {
        $stream = inflate_init(ZLIB_ENCODING_GZIP);
        if (!$stream) {
            throw new RuntimeException('Cannot start gzip decoder.');
        }

        // shortcut: this pinned export indents top-level objects by four spaces, recheck on release changes.
        $endOfRecord = "\n    }";
        $buffer = '';
        $separator = '[';
        for ($offset = 0; $offset < strlen($bytes); $offset += 65536) {
            $chunk = inflate_add($stream, substr($bytes, $offset, 65536));
            if (false === $chunk) {
                throw new RuntimeException('Invalid region archive.');
            }
            $buffer .= $chunk;
            $start = 0;
            while (false !== ($end = strpos($buffer, $endOfRecord, $start))) {
                if ($separator !== $buffer[$start]) {
                    throw new RuntimeException('Invalid region list.');
                }
                $end += strlen($endOfRecord);
                yield json_decode(substr($buffer, $start + 1, $end - $start - 1), true, 16, JSON_THROW_ON_ERROR);
                $separator = ',';
                $start = $end;
            }
            $buffer = substr($buffer, $start);
        }
        if (ZLIB_STREAM_END !== inflate_get_status($stream) || ']' !== trim($buffer)) {
            throw new RuntimeException('Incomplete region archive.');
        }
    }
}
