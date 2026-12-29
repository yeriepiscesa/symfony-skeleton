<?php

namespace App\Tests\ProfileBuilder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProfileBuilder\FieldDefinition;
use ProfileBuilder\LocalizedText;
use ProfileBuilder\RegionCatalog;
use ProfileBuilder\ValueMerger;
use Symfony\Component\Validator\Validation;

final class ValueMergerTest extends TestCase
{
    private ValueMerger $merger;
    /** @var array<string, FieldDefinition> */
    private array $fields = [];

    protected function setUp(): void
    {
        $catalog = $this->createStub(RegionCatalog::class);
        $catalog->method('isActive')->willReturnCallback(static fn (string $country, ?int $state, ?int $city): bool => match ([$country, $state, $city]) {
            ['ID', 1, 2], ['SG', null, 3], ['ID', null, null] => true,
            default => false,
        });
        $this->merger = new ValueMerger(Validation::createValidator(), $catalog);
        $label = new LocalizedText('Venue');
        $options = [];
        foreach (['a', 'old', 'b', 'c'] as $code) {
            $options[$code] = ['active' => 'old' !== $code, 'label' => $label];
        }
        foreach (FieldDefinition::TYPES as $type => $rules) {
            $settings = match ($type) {
                'integer' => ['min' => -1, 'max' => 1],
                'date' => ['min' => '2024-01-01', 'max' => '2024-12-31'],
                'choice' => ['options' => $options, 'multiple' => true, 'max_choices' => 2],
                'text', 'tel' => ['max_length' => 4],
                default => [],
            };
            $key = 'venue.'.$type;
            $this->fields[$key] = new FieldDefinition($key, $type, $label, $label, $type,
                'choice' === $type ? 'multiselect' : $rules['widgets'][0], $rules['formatters'][0],
                'edit', 'boolean' === $type, 0, true, $settings);
        }
    }

    public function testPartialValuesAndOrder(): void
    {
        $stored = ['other' => ['hidden' => 'keep'], 'venue' => ['choice' => ['old']]];
        $changes = [
            'venue.integer' => 0, 'venue.boolean' => false, 'venue.text' => '001', 'venue.date' => '2024-02-29',
            'venue.choice' => ['old', 'a'], 'venue.tel' => '+123', 'venue.email' => 'a@example.org',
            'venue.url' => 'https://example.org', 'venue.image' => 'reference',
            'venue.region' => ['country_code' => 'SG', 'state_id' => null, 'city_id' => 3],
        ];
        $data = $this->merger->merge($this->fields, $stored, $changes);
        self::assertSame(['a', 'old'], $data['venue']['choice']);
        self::assertSame(false, $data['venue']['boolean']);
        self::assertSame(0, $data['venue']['integer']);
        self::assertSame('001', $data['venue']['text']);
        $data = $this->merger->merge($this->fields, $data, ['venue.choice' => [], 'venue.image' => null]);
        self::assertArrayNotHasKey('choice', $data['venue']);
        self::assertArrayNotHasKey('image', $data['venue']);
        self::assertSame($stored['other'], $data['other']);
        $this->expectException(\InvalidArgumentException::class);
        $this->merger->merge($this->fields, $data, ['venue.choice' => ['old']]);
    }

    public function testKeepsUnchangedHistoricalRegion(): void
    {
        $historical = ['country_code' => 'ID', 'state_id' => 9, 'city_id' => 8];
        $stored = ['other' => ['hidden' => 'keep'], 'venue' => ['region' => $historical, 'text' => 'keep']];
        $data = $this->merger->merge($this->fields, $stored, ['venue.region' => $historical, 'venue.integer' => 0]);
        self::assertSame($historical, $data['venue']['region']);
        self::assertSame(0, $data['venue']['integer']);
        self::assertSame('keep', $data['venue']['text']);
        $this->expectException(\InvalidArgumentException::class);
        $this->merger->merge($this->fields, [], ['venue.region' => $historical]);
    }

    /** @return iterable<array{string, mixed}> */
    public static function invalid(): iterable
    {
        foreach ([
            'foreign' => [null], 'integer' => [false, 1.0, '0', PHP_INT_MAX + 1, -2, 2],
            'boolean' => [null, 'false', 0], 'text' => [0, '     ', 'xxxxx', "\xff"],
            'email' => ['broken'], 'url' => ['ftp://example.org', 'javascript:foo', '//example.org'],
            'tel' => ['12345'], 'date' => ['2024-01-01Z', '2024-02-30', '2023-12-31', '2025-01-01'],
            'choice' => [['a', 'a'], ['a', 'b', 'c'], ['unknown'], ['old'], 'a', [2 => 'a'], [0]],
            'image' => [['reference']], 'region' => [[], ['country_code' => 'ID', 'state_id' => null]],
        ] as $type => $values) {
            foreach ($values as $value) {
                yield [$type, $value];
            }
        }
        $region = ['country_code' => 'ID', 'state_id' => 1, 'city_id' => 2];
        foreach ([['extra' => 1], ['country_code' => 'id'], ['state_id' => '1'], ['city_id' => 0], ['state_id' => null]] as $change) {
            yield ['region', $change + $region];
        }
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidValues(string $type, mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->merger->merge($this->fields, [], ['venue.'.$type => $value]);
    }
}
