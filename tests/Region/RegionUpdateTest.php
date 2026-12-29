<?php

namespace App\Tests\Region;

use App\Region\LocalRegionCatalog;
use App\Region\RegionCatalogUpdate;
use App\Region\RegionIndex;
use App\Region\RegionMigrations;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class RegionUpdateTest extends TestCase
{
    private string $directory;
    private RegionCatalogUpdate $updates;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/sim-region-update-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->updates = new RegionCatalogUpdate();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testDeletedIdKeepsHistoricalLabel(): void
    {
        $active = $this->catalog('active.sqlite', $this->tree(2, 3, 'Town'), [$this->city(3, 2, 'Town')]);
        $candidate = $this->catalog('candidate.sqlite', $this->tree(2, null, null), []);
        $preview = $this->updates->preview($active, $candidate);
        self::assertSame(1, $preview['deleted']);
        self::assertFalse($preview['blocked']);
        $this->updates->activate($active, $candidate);
        $catalog = new LocalRegionCatalog($active);
        self::assertFalse($catalog->isActive('AA', 2, 3));
        self::assertSame('Town', $catalog->label('AA', 2, 3, 'en'));
        self::assertSame('Kota', $catalog->label('AA', 2, 3, 'id'));
        self::assertTrue($catalog->isActive('AA', 2, null));
        self::assertFileExists($active.'.bak');
        $this->updates->restore($active);
        self::assertTrue((new LocalRegionCatalog($active))->isActive('AA', 2, 3));
    }

    public function testReparentedCityKeepsOldPath(): void
    {
        $active = $this->catalog('active.sqlite', $this->tree(2, 3, 'Town', true), [$this->city(3, 2, 'Town')]);
        $candidate = $this->catalog('candidate.sqlite', $this->tree(4, 3, 'Town', true), [$this->city(3, 4, 'Town')]);
        $preview = $this->updates->preview($active, $candidate);
        self::assertSame(1, $preview['reparented']);
        self::assertFalse($preview['blocked']);
        $this->updates->activate($active, $candidate);
        $catalog = new LocalRegionCatalog($active);
        self::assertFalse($catalog->isActive('AA', 2, 3));
        self::assertTrue($catalog->isActive('AA', 4, 3));
        self::assertSame('Town', $catalog->label('AA', 2, 3, 'en'));
        self::assertSame('Town', $catalog->label('AA', 4, 3, 'en'));
        self::assertSame([3 => 'Town'], $catalog->cities('AA', 4, '', 'en'));
        self::assertSame([], $catalog->cities('AA', 2, '', 'en'));
    }

    public function testReplacedIdRequiresReviewedMapping(): void
    {
        $active = $this->catalog('active.sqlite', $this->tree(2, 3, 'Town', true), [$this->city(3, 2, 'Town')]);
        $candidate = $this->catalog('candidate.sqlite', $this->replacedTree(), [$this->city(3, 4, 'Other'), $this->city(30, 2, 'Town')]);
        $before = hash_file('sha256', $active);
        $preview = $this->updates->preview($active, $candidate);
        self::assertSame(1, $preview['replaced']);
        self::assertTrue($preview['blocked']);
        try {
            $this->updates->activate($active, $candidate);
            self::fail('Replacement without mapping was accepted.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('reviewed mapping', $error->getMessage());
        }
        self::assertSame($before, hash_file('sha256', $active));
        $mapping = ['reviewed' => true, 'cities' => [3 => 30], 'states' => [], 'countries' => []];
        $copy = $this->directory.'/mapped.sqlite';
        copy($candidate, $copy);
        self::assertFalse($this->updates->preview($active, $copy, null, $mapping)['blocked']);
        $this->updates->activate($active, $copy, null, $mapping);
        $catalog = new LocalRegionCatalog($active);
        self::assertTrue($catalog->isActive('AA', 2, 30));
        self::assertSame('Other', $catalog->label('AA', 4, 3, 'en'));
        self::assertSame('Town', $catalog->label('AA', 2, 3, 'en'));
    }

    public function testRenameShowsCurrentNameAndKeepsArchive(): void
    {
        $active = $this->catalog('active.sqlite', $this->tree(2, 3, 'Town'), [$this->city(3, 2, 'Town')]);
        $candidate = $this->catalog('candidate.sqlite', $this->tree(2, 3, 'Township'), [$this->city(3, 2, 'Township')]);
        $preview = $this->updates->preview($active, $candidate);
        self::assertSame(1, $preview['renamed']);
        $this->updates->activate($active, $candidate);
        $catalog = new LocalRegionCatalog($active);
        self::assertTrue($catalog->isActive('AA', 2, 3));
        self::assertSame('Township', $catalog->label('AA', 2, 3, 'en'));
        $db = new PDO('sqlite:'.$active);
        $label = $db->query("SELECT name_en FROM history WHERE path = 'AA|2|3'");
        self::assertNotFalse($label);
        self::assertSame('Town', $label->fetchColumn());
    }

    public function testOfficialMigrationsArchiveWhenPresent(): void
    {
        $archive = '/tmp/pb13-sim/migrations-from-v6.6.0-export.1.tar.gz';
        if (!is_file($archive)) {
            self::markTestSkipped('Official migrations archive is not available.');
        }
        $parsed = RegionMigrations::read($archive, '0ef69ae1973b0090c6c62b1e3baa305de5443c87ee53d2a6ff6fca6f22820169');
        self::assertSame([], $parsed['removed']);
        self::assertSame([], $parsed['identity']);
        self::assertSame([], $parsed['parents']);
        self::assertNotSame([], $parsed['names']);
        try {
            RegionMigrations::read($archive, str_repeat('0', 64));
            self::fail('Wrong archive checksum was accepted.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('SHA-256 mismatch', $error->getMessage());
        }
    }

    /**
     * @param list<array<string, mixed>> $tree
     * @param list<array<string, mixed>> $cities
     */
    private function catalog(string $name, array $tree, array $cities): string
    {
        $path = $this->directory.'/'.$name;
        RegionIndex::build(new PDO('sqlite:'.$path), $tree, $cities);

        return $path;
    }

    /** @return list<array<string, mixed>> */
    private function tree(?int $state, ?int $city, ?string $cityName, bool $extraState = false): array
    {
        $states = [];
        if (null !== $state) {
            $states[] = [
                'id' => $state, 'iso2' => 2 === $state ? 'X' : 'Y', 'name' => 2 === $state ? 'State' : 'Other',
                'cities' => null === $city ? [] : [['id' => $city, 'name' => $cityName]],
            ];
        }
        if ($extraState) {
            $other = 2 === $state ? 4 : 2;
            $states[] = ['id' => $other, 'iso2' => 2 === $other ? 'X' : 'Y', 'name' => 2 === $other ? 'State' : 'Other', 'cities' => []];
        }

        return [['id' => 1, 'iso2' => 'AA', 'name' => 'Country', 'states' => $states]];
    }

    /** @return list<array<string, mixed>> */
    private function replacedTree(): array
    {
        return [[
            'id' => 1, 'iso2' => 'AA', 'name' => 'Country', 'states' => [
                ['id' => 2, 'iso2' => 'X', 'name' => 'State', 'cities' => [['id' => 30, 'name' => 'Town']]],
                ['id' => 4, 'iso2' => 'Y', 'name' => 'Other', 'cities' => [['id' => 3, 'name' => 'Other']]],
            ],
        ]];
    }

    /** @return array<string, mixed> */
    private function city(int $id, int $state, string $name): array
    {
        return [
            'id' => $id, 'name' => $name, 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country',
            'state_id' => $state, 'state_code' => 2 === $state ? 'X' : 'Y', 'state_name' => 2 === $state ? 'State' : 'Other',
            'translations' => ['id' => 'Town' === $name ? 'Kota' : $name, 'en' => $name],
        ];
    }
}
