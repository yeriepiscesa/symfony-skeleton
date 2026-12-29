<?php

namespace App\Tests\ProfileBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProfileBuilder\DefinitionReader;
use ProfileBuilder\FieldDefinition;
use ProfileBuilder\RegionCatalog;

final class DefinitionReaderTest extends TestCase
{
    private const SET = [
        'schema_version' => 1, 'code' => 'personal', 'target' => 'user',
        'label' => ['en' => 'Personal'], 'position' => 0, 'active' => true,
    ];
    private const FIELD = [
        'code' => 'item', 'label' => ['en' => 'Item', 'id' => ' '],
        'type' => 'text', 'widget' => 'text', 'formatter' => 'plain',
        'owner_access' => 'hidden', 'required' => false, 'position' => 1, 'active' => true,
    ];
    private const OPTION = ['code' => 'one', 'label' => ['en' => 'One'], 'active' => false];
    private const CHOICE = ['type' => 'choice', 'widget' => 'radio', 'formatter' => 'label'];
    private const IMAGE = ['type' => 'image', 'widget' => 'file', 'formatter' => 'image'];

    private DefinitionReader $reader;

    protected function setUp(): void
    {
        $this->reader = new DefinitionReader([
            'user' => ['hidden', 'read', 'edit'],
            'company_entity' => ['hidden'],
            'venue' => ['read', 'hidden'],
        ]);
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $set
     */
    private static function json(array $field = [], array $set = []): string
    {
        $field += self::FIELD + ['help' => (object) [], 'settings' => (object) []];

        return json_encode($set + self::SET + ['fields' => [$field]], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function testExampleFromPlan(): void
    {
        $plan = file_get_contents(__DIR__.'/../../docs/profile-builder/PLAN.md');
        self::assertIsString($plan);
        self::assertSame(1, preg_match('/```json\n(.*?)\n```/s', $plan, $match));
        $set = $this->reader->read($match[1] ?? self::fail('Missing JSON example.'));
        self::assertSame('Data pribadi', $set->label->forLocale('id'));
        self::assertSame('Personal information', $set->label->forLocale('en'));
        self::assertSame(['photo', 'marital_status'], array_keys($set->fields));
        $photo = $set->fields['photo'];
        self::assertSame('personal.photo', $photo->key);
        self::assertSame('edit', $photo->ownerAccess);
        self::assertSame('JPEG, PNG atau WebP.', $photo->help->forLocale('id'));
        self::assertFalse($photo->required);
        self::assertSame([], $photo->settings);
        $settings = $set->fields['marital_status']->settings;
        self::assertFalse($settings['multiple'] ?? null);
        $options = $settings['options'] ?? [];
        self::assertSame(['single', 'married'], array_keys($options));
        self::assertSame('Menikah', $options['married']['label']->forLocale('id'));
    }

    public function testTypesAndLimits(): void
    {
        $types = [];
        foreach ([
            ['text', 'text', 'plain', ['max_length' => 1]],
            ['text', 'textarea', 'lines', ['rows' => 3, 'max_length' => 500]],
            ['email', 'email', 'plain', ['max_length' => 80]],
            ['url', 'url', 'plain', ['max_length' => 200]],
            ['tel', 'tel', 'plain', ['max_length' => 20]],
            ['integer', 'number', 'number', ['min' => PHP_INT_MIN, 'max' => PHP_INT_MAX]],
            ['integer', 'number', 'plain', ['min' => 0, 'max' => 0]],
            ['date', 'date', 'date', ['min' => '2024-02-29', 'max' => '2025-01-01']],
            ['date', 'date', 'iso', []],
            ['boolean', 'radio', 'label', []],
            ['image', 'file', 'image', []],
            ['region', 'region', 'label', []],
        ] as [$type, $widget, $formatter, $limits]) {
            $json = self::json(compact('type', 'widget', 'formatter') + ['settings' => (object) $limits]);
            $field = $this->reader->read($json)->fields['item'];
            self::assertCount(count($limits), $field->settings);
            foreach ($limits as $key => $value) {
                self::assertSame($value, $field->settings[$key] ?? null);
            }
            self::assertSame($type, $field->type);
            $types[] = $type;
        }
        self::assertEqualsCanonicalizing([...array_unique($types), 'choice'], array_keys(FieldDefinition::TYPES));
    }

    public function testChoicePreservesKeyAndOptionOrderAcrossWidgets(): void
    {
        $options = [['code' => 'two'] + self::OPTION, self::OPTION];
        foreach (['select' => false, 'radio' => false, 'multiselect' => true, 'checkboxes' => true] as $widget => $multiple) {
            $settings = compact('options', 'multiple') + ($multiple ? ['max_choices' => 2] : []);
            $json = self::json(compact('widget', 'settings') + self::CHOICE);
            $field = $this->reader->read($json)->fields['item'];
            self::assertSame('personal.item', $field->key);
            self::assertSame($multiple, $field->settings['multiple'] ?? null);
            $choices = $field->settings['options'] ?? [];
            self::assertSame(['two', 'one'], array_keys($choices));
            self::assertFalse($choices['one']['active']);
            self::assertSame('One', $choices['one']['label']->forLocale('id'));
        }
    }

    public function testCompanyPolicyAndFallback(): void
    {
        $company = ['target' => 'company_entity', 'code' => 'company'];
        $photo = $this->reader->read(self::json(self::IMAGE, $company))->fields['item'];
        self::assertSame('hidden', $photo->ownerAccess);
        $set = $this->reader->read(self::json(['code' => 'npwp'], $company));
        self::assertSame('Personal', $set->label->forLocale('id'));
        $field = $set->fields['npwp'];
        self::assertSame('text', $field->type);
        self::assertSame('Item', $field->label->forLocale('id'));
        self::assertSame('', $field->help->forLocale('en'));
        self::assertFalse($field->required);
    }

    public function testInputBoundaries(): void
    {
        $code = str_repeat('a', 64);
        $json = self::json(['code' => $code], ['code' => $code]);
        $padded = str_pad($json, 1_048_576);
        self::assertSame($code.'.'.$code, $this->reader->read($padded)->fields[$code]->key);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('1 MiB');
        $this->reader->read($padded.' ');
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidDefinitions(): iterable
    {
        yield 'malformed' => ['{', '$'];
        yield 'invalid UTF-8' => ["\"\xff\"", '$'];
        yield 'list as set' => ['[]', '$'];
        yield 'depth 16 reaches schema' => [str_repeat('[', 16).str_repeat(']', 16), 'must be an object'];
        yield 'depth 17 rejected by decoder' => [str_repeat('[', 17).str_repeat(']', 17), 'depth'];
        yield 'version' => [self::json([], ['schema_version' => 2]), '$.schema_version'];
        yield 'version string' => [self::json([], ['schema_version' => '1']), '$.schema_version'];
        yield 'target' => [self::json([], ['target' => 'unknown']), '$.target'];
        yield 'set property' => [self::json([], ['id' => 123]), '$ contains'];
        yield 'set label' => [self::json([], ['label' => ['id' => 'Data']]), '$.label.en'];
        yield 'fields object' => [self::json([], ['fields' => (object) []]), '$.fields'];
        yield 'code length' => [self::json([], ['code' => str_repeat('a', 65)]), '$.code'];
        yield 'company access' => [self::json(['owner_access' => 'read'], ['target' => 'company_entity']), '.owner_access'];
        yield 'third target policy' => [self::json(['owner_access' => 'edit'], ['target' => 'venue']), '.owner_access'];

        $field = self::FIELD + ['settings' => (object) [], 'help' => (object) []];
        yield 'duplicate fields' => [self::json([], ['fields' => [$field, $field]]), '$.fields[1].code'];
        foreach (array_keys(self::SET + ['fields' => []]) as $key) {
            $set = self::SET + ['fields' => []];
            unset($set[$key]);
            yield 'missing set '.$key => [json_encode($set, JSON_THROW_ON_ERROR), '$.'.$key];
        }
        foreach (array_keys($field) as $key) {
            $missing = $field;
            unset($missing[$key]);
            yield 'missing field '.$key => [self::json([], ['fields' => [$missing]]), '$.fields[0].'.$key];
        }
        foreach (['', 'Upper', 'a.b', '_a', 'a_', 'a__b', "a\n", '1a', 'ä', str_repeat('a', 65)] as $i => $code) {
            yield 'field code '.$i => [self::json(['code' => $code]), '$.fields[0].code'];
        }

        foreach ([
            ['label', ['en' => '  ']], ['label', ['en' => 'A', 'fr' => 'B']],
            ['label', ['en' => 'A', 'id' => null]], ['help', ['id' => 'B']],
            ['help', ['en' => '', 'id' => 'B']], ['label', []], ['help', null],
            ['position', 1.0], ['active', 1], ['required', 'false'], ['owner_access', 'write'],
            ['type', 'attachment'], ['type', []], ['widget', 'Some\\Class'], ['formatter', 'php()'],
            ['settings', []], ['settings', ['attr' => []]], ['settings', ['multiple' => false]],
            ['settings', ['max_length' => null]], ['settings', ['max_length' => 0]],
            ['settings', ['rows' => 1]], ['settings', ['max_length' => '1']],
        ] as $i => [$key, $value]) {
            yield 'field '.$i => [self::json([$key => $value]), '$.fields[0].'.$key];
        }
        yield 'field property' => [self::json(['value' => 'private']), '$.fields[0] contains'];
        yield 'rows' => [self::json(['widget' => 'textarea', 'settings' => ['rows' => -1]]), '.rows'];
        yield 'url protocol' => [self::json(['type' => 'url', 'widget' => 'url', 'settings' => ['protocols' => ['ftp']]]), '.settings'];
        foreach ([
            ['required' => true], ['widget' => 'text'], ['formatter' => 'plain'],
            ['settings' => ['multiple' => true]], ['settings' => ['path' => 'private']], ['settings' => []],
        ] as $i => $override) {
            yield 'image '.$i => [self::json($override + self::IMAGE), '$.fields[0].'.array_key_first($override)];
        }

        foreach ([
            ['integer', 'number', ['min' => 2, 'max' => 1]],
            ['integer', 'number', ['max' => 1.5]],
            ['integer', 'number', ['min' => PHP_INT_MAX + 1]],
            ['date', 'date', ['min' => '2023-02-29']],
            ['date', 'date', ['max' => '2024-1-01']],
            ['date', 'date', ['max' => '2024-01-01', 'min' => '2024-01-02']],
        ] as $i => [$type, $widget, $settings]) {
            yield 'limits '.$i => [self::json(compact('type', 'widget', 'settings') + ['formatter' => $widget]), '.settings.'];
        }

        $single = ['multiple' => false, 'options' => [self::OPTION]];
        foreach ([
            ['multiple' => false], ['options' => [self::OPTION]], ['multiple' => 1] + $single,
            ['max_choices' => 1] + $single, ['options' => []] + $single,
            ['options' => (object) [self::OPTION]] + $single,
        ] as $i => $settings) {
            yield 'choice settings '.$i => [self::json(compact('settings') + self::CHOICE), '.settings.'];
        }
        foreach ([
            self::OPTION, ['code' => 'not.valid'] + self::OPTION, ['code' => 'two', 'active' => 0] + self::OPTION,
            ['code' => 'next', 'label' => ['id' => 'A']] + self::OPTION, ['id' => 1] + self::OPTION,
        ] as $i => $option) {
            $settings = ['options' => [self::OPTION, $option]] + $single;
            yield 'option '.$i => [self::json(compact('settings') + self::CHOICE), '.options[1]'];
        }
        $many = ['multiple' => true] + $single;
        yield 'max choices' => [self::json(['widget' => 'checkboxes', 'settings' => ['max_choices' => 0] + $many] + self::CHOICE), '.max_choices'];
        yield 'single checkboxes' => [self::json(['widget' => 'checkboxes', 'settings' => $single] + self::CHOICE), '.widget'];
        yield 'multiple radio' => [self::json(['settings' => $many] + self::CHOICE), '.widget'];
    }

    #[DataProvider('invalidDefinitions')]
    public function testInvalidInputReportsLocation(string $json, string $location): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($location);
        $this->reader->read($json);
    }

    public function testThirdTargetWithInMemoryCatalog(): void
    {
        $set = $this->reader->read(self::json([
            'type' => 'region', 'widget' => 'region', 'formatter' => 'label', 'owner_access' => 'read',
        ], ['target' => 'venue', 'code' => 'location']));
        self::assertSame('venue', $set->target);
        self::assertSame('read', $set->fields['item']->ownerAccess);
        self::assertSame('region', $set->fields['item']->type);

        $catalog = new class implements RegionCatalog {
            public function countries(string $locale): array
            {
                return ['ID' => 'Indonesia', 'SG' => 'Singapore'];
            }

            public function states(string $countryCode, string $locale): array
            {
                return 'ID' === $countryCode ? [1 => 'id' === $locale ? 'Jawa Barat' : 'West Java'] : [];
            }

            public function cities(string $countryCode, ?int $stateId, string $query, string $locale): array
            {
                $cities = match ([$countryCode, $stateId]) {
                    ['ID', 1] => [2 => 'Bandung'],
                    ['SG', null] => [3 => 'Singapore'],
                    default => [],
                };

                return array_filter($cities, static fn (string $city): bool => false !== stripos($city, $query));
            }

            public function isActive(string $countryCode, ?int $stateId, ?int $cityId): bool
            {
                return null !== $this->label($countryCode, $stateId, $cityId, 'en');
            }

            public function label(string $countryCode, ?int $stateId, ?int $cityId, string $locale): ?string
            {
                if (null !== $cityId) {
                    return $this->cities($countryCode, $stateId, '', $locale)[$cityId] ?? null;
                }

                return null === $stateId
                    ? ($this->countries($locale)[$countryCode] ?? null)
                    : ($this->states($countryCode, $locale)[$stateId] ?? null);
            }
        };
        self::assertSame('Jawa Barat', $catalog->label('ID', 1, null, 'id'));
        self::assertSame('West Java', $catalog->label('ID', 1, null, 'en'));
        self::assertSame([2 => 'Bandung'], $catalog->cities('ID', 1, 'ban', 'id'));
        self::assertTrue($catalog->isActive('ID', null, null));
        self::assertTrue($catalog->isActive('ID', 1, 2));
        self::assertTrue($catalog->isActive('SG', null, 3));
        self::assertFalse($catalog->isActive('ID', null, 2));
        self::assertFalse($catalog->isActive('SG', 1, 2));
    }
}
