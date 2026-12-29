<?php

namespace App\Tests\Region;

use App\Command\ImportRegionsCommand;
use App\Region\LocalRegionCatalog;
use App\Region\RegionIndex;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

final class RegionCatalogTest extends TestCase
{
    private const CITY = [
        'id' => 3, 'name' => 'City', 'country_id' => 1, 'country_code' => 'AA', 'country_name' => 'Country',
        'state_id' => 2, 'state_code' => 'X', 'state_name' => 'State',
        'translations' => ['id' => 'Kota', 'en' => 'Town'],
    ];
    private const TREE = [[
        'id' => 1, 'iso2' => 'AA', 'name' => 'Country', 'states' => [[
            'id' => 2, 'iso2' => 'X', 'name' => 'State', 'cities' => [['id' => 3, 'name' => 'City']],
        ]],
    ]];

    private string $directory;
    private LocalRegionCatalog $catalog;
    private SymfonyStyle $io;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/sim-regions-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->catalog = new LocalRegionCatalog($this->directory.'/catalog.sqlite');
        $this->io = new SymfonyStyle(new ArrayInput([]), new BufferedOutput());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testLabelsAndInvalidChecksumPreserveSnapshot(): void
    {
        $catalog = $this->catalog;
        self::assertSame([], $catalog->countries('id'));
        self::assertFalse($catalog->isActive('AA', null, null));
        RegionIndex::build(new PDO('sqlite:'.$catalog->path), self::TREE, [self::CITY]);
        self::assertSame(['AA' => 'Country'], $catalog->countries('id'));
        self::assertSame([2 => 'State'], $catalog->states('AA', 'en'));
        self::assertSame([3 => 'Kota'], $catalog->cities('AA', 2, 'OT', 'id'));
        self::assertSame('Town', $catalog->label('AA', 2, 3, 'en'));
        self::assertSame([], $catalog->cities('AA', null, '', 'en'));
        self::assertFalse($catalog->isActive('BB', 2, 3));
        self::assertFalse($catalog->isActive('AA', 0, 3));
        self::assertFalse($catalog->isActive('AA', null, 3));
        $before = hash_file('sha256', $catalog->path);
        file_put_contents($this->directory.'/json-countries+states+cities.json.gz', 'invalid');
        self::assertSame(1, (new ImportRegionsCommand())($this->io, $catalog, $this->directory));
        self::assertSame($before, hash_file('sha256', $catalog->path));
        self::assertTrue($catalog->isActive('AA', 2, 3));
    }

    public function testBothExportsMustAgree(): void
    {
        $withoutState = self::CITY;
        unset($withoutState['state_id']);
        $direct = ['state_id' => null, 'state_code' => null, 'state_name' => null] + self::CITY;
        $tree = self::TREE;
        $tree[0]['states'] = [];
        $tree[0]['cities'] = [['id' => 3, 'name' => 'City']];
        self::assertSame([1, 0, 1, 1], RegionIndex::build(new PDO('sqlite::memory:'), $tree, [$direct]));

        foreach ([
            [self::TREE, []],
            [self::TREE, [self::CITY, self::CITY]],
            [self::TREE, [$direct]],
            [self::TREE, [['state_id' => 9] + self::CITY]],
            [self::TREE, [['country_code' => 'BB'] + self::CITY]],
            [self::TREE, [['state_code' => 'Y'] + self::CITY]],
            [$tree, [$withoutState]],
            [$tree, [['state_name' => 'State'] + $direct]],
        ] as [$countries, $cities]) {
            try {
                RegionIndex::build(new PDO('sqlite::memory:'), $countries, $cities);
                self::fail('Inconsistent region data accepted.');
            } catch (\UnexpectedValueException $error) {
                self::assertNotSame('', $error->getMessage());
            }
        }
    }

    public function testOfficialRelease(): void
    {
        $source = getenv('SIM_REGION_SOURCE');
        if (false === $source) {
            self::markTestSkipped('Set SIM_REGION_SOURCE to the official release directory.');
        }
        $catalog = $this->catalog;
        $import = new ImportRegionsCommand();
        self::assertSame(0, $import($this->io, $catalog, $source, true));
        self::assertFileDoesNotExist($catalog->path);
        self::assertSame(0, $import($this->io, $catalog, $source));
        self::assertSame([56196 => 'Bandung'], $catalog->cities('ID', 1825, 'bandung', 'id'));
        self::assertSame('Agdam', $catalog->label('AZ', 559, 8049, 'id'));
        self::assertSame('Aghdam', $catalog->label('AZ', 559, 8049, 'en'));
        self::assertTrue($catalog->isActive('EH', null, 67127));
        self::assertFalse($catalog->isActive('ID', null, 67127));
        self::assertSame([67127, 67134, 67220], array_keys($catalog->cities('EH', null, '', 'en')));
        self::assertTrue($catalog->isActive('MQ', 5398, 154980));
        self::assertTrue($catalog->isActive('FR', 4827, null));
        self::assertFalse($catalog->isActive('FR', 4827, 154980));
        self::assertFalse($catalog->isActive('MQ', 4827, 154980));
        self::assertCount(253, $catalog->cities('US', 1449, '', 'en'));
        self::assertFalse($catalog->isActive('PR', 1449, null));

        $before = fileinode($catalog->path);
        $reader = new PDO('sqlite:'.$catalog->path);
        self::assertSame(0, $import($this->io, $catalog, $source));
        clearstatcache();
        self::assertNotSame($before, fileinode($catalog->path));
        $active = new PDO('sqlite:'.$catalog->path);
        foreach ([$reader, $active] as $db) {
            $query = $db->query('SELECT name, content FROM sources');
            self::assertNotFalse($query);
            $files = $query->fetchAll(PDO::FETCH_KEY_PAIR);
            self::assertCount(8, $files);
            self::assertSame('v6.6.0-export.2', $files['release']);
            self::assertIsString($files['credit']);
            self::assertStringContainsString('Data by Countries States Cities Database', $files['credit']);
            self::assertStringContainsString('https://opendatacommons.org/licenses/odbl/1-0/', $files['credit']);
            $notices = glob($source.'/NOTICE-*.txt');
            self::assertNotFalse($notices);
            self::assertCount(5, $notices);
            foreach (['LICENSE', ...$notices] as $file) {
                $name = basename($file);
                self::assertSame(file_get_contents($source.'/'.$name), $files[$name]);
            }
        }

        $active->exec('UPDATE cities SET state = NULL WHERE id = 56196');
        $hash = hash_file('sha256', $catalog->path);
        try {
            $import($this->io, $catalog, $source);
            self::fail('Unexpected replacement of a changed snapshot.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('Region data differs', $error->getMessage());
        }
        self::assertSame($hash, hash_file('sha256', $catalog->path));
        self::assertSame([], glob($this->directory.'/.import-*'));
    }
}
