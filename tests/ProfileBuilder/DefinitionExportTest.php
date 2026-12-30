<?php

namespace App\Tests\ProfileBuilder;

use PHPUnit\Framework\TestCase;
use ProfileBuilder\DefinitionComparer;
use ProfileBuilder\DefinitionExporter;
use ProfileBuilder\DefinitionReader;
use ProfileBuilder\FieldDefinition;
use ProfileBuilder\LocalizedText;
use ProfileBuilder\ProfileSet;

final class DefinitionExportTest extends TestCase
{
    private DefinitionReader $reader;
    private DefinitionExporter $exporter;
    private DefinitionComparer $comparer;

    protected function setUp(): void
    {
        $this->reader = new DefinitionReader([
            'user' => ['hidden', 'read', 'edit'],
            'company_entity' => ['hidden'],
            'venue' => ['read', 'hidden'],
        ]);
        $this->exporter = new DefinitionExporter();
        $this->comparer = new DefinitionComparer($this->exporter);
    }

    public function testPlanExampleExportsDeterministically(): void
    {
        $plan = file_get_contents(__DIR__.'/../../docs/profile-builder/PLAN.md');
        self::assertIsString($plan);
        self::assertSame(1, preg_match('/```json\n(.*?)\n```/s', $plan, $match));
        $example = $match[1] ?? self::fail('Missing JSON example.');
        $set = $this->reader->read($example);
        $exported = $this->exporter->export($set);

        self::assertSame($exported, $this->exporter->export($this->reader->read($exported)));
        self::assertSame($exported, $this->exporter->export($set));
        self::assertTrue(str_ends_with($exported, "\n"));
        self::assertFalse(str_contains($exported, "\r"));
        self::assertTrue(str_contains($exported, '    "schema_version": 1'));
        self::assertTrue(str_contains($exported, 'Data pribadi'));
        self::assertTrue(str_contains($exported, 'Foto profil'));
        self::assertFalse(str_contains($exported, '\\u'));
        $decodedPlan = json_decode($exported, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decodedPlan);
        self::assertSame(
            ['schema_version', 'code', 'target', 'label', 'position', 'active', 'fields'],
            array_keys($decodedPlan),
        );

        $roundTrip = $this->reader->read($exported);
        self::assertSame('personal', $roundTrip->code);
        self::assertSame(['photo', 'marital_status'], array_keys($roundTrip->fields));
        self::assertSame([], $roundTrip->fields['photo']->settings);
        self::assertSame(['single', 'married'], array_keys($roundTrip->fields['marital_status']->settings['options'] ?? []));
        self::assertTrue($this->comparer->compare($set, $roundTrip)->isEmpty());
        $this->assertDefinitionOnly($exported);
    }

    public function testFieldAndOptionOrderStayStable(): void
    {
        $json = json_encode([
            'schema_version' => 1,
            'code' => 'personal',
            'target' => 'user',
            'label' => ['en' => 'Personal'],
            'position' => 10,
            'active' => true,
            'fields' => [
                $this->choiceField('status', 20, [
                    ['code' => 'married', 'label' => ['en' => 'Married'], 'active' => true],
                    ['code' => 'single', 'label' => ['en' => 'Single'], 'active' => true],
                ]),
                $this->textField('zeta', 10),
                $this->textField('alpha', 10),
            ],
        ], JSON_THROW_ON_ERROR);

        $exported = $this->exporter->export($this->reader->read($json));
        $again = $this->exporter->export($this->reader->read($exported));
        self::assertSame($exported, $again);

        $decoded = json_decode($exported, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $fields = $decoded['fields'] ?? null;
        self::assertIsArray($fields);
        self::assertSame(['alpha', 'zeta', 'status'], array_column($fields, 'code'));
        $status = $fields[2] ?? null;
        self::assertIsArray($status);
        $settings = $status['settings'] ?? null;
        self::assertIsArray($settings);
        $options = $settings['options'] ?? null;
        self::assertIsArray($options);
        self::assertSame(['married', 'single'], array_column($options, 'code'));
        self::assertSame(['en' => 'Personal'], $decoded['label'] ?? null);
        $first = $fields[0] ?? null;
        self::assertIsArray($first);
        self::assertSame([], $first['help'] ?? null);
    }

    public function testImageRegionAndNpwpExportDefinitionsOnly(): void
    {
        $user = $this->reader->read(json_encode([
            'schema_version' => 1,
            'code' => 'personal',
            'target' => 'user',
            'label' => ['en' => 'Personal', 'id' => 'Pribadi'],
            'position' => 1,
            'active' => true,
            'fields' => [
                [
                    'code' => 'photo',
                    'label' => ['en' => 'Photo'],
                    'help' => (object) [],
                    'type' => 'image',
                    'widget' => 'file',
                    'formatter' => 'image',
                    'owner_access' => 'edit',
                    'required' => false,
                    'position' => 1,
                    'active' => true,
                    'settings' => (object) [],
                ],
                [
                    'code' => 'region',
                    'label' => ['en' => 'Region'],
                    'help' => ['en' => 'Pick a place.'],
                    'type' => 'region',
                    'widget' => 'region',
                    'formatter' => 'label',
                    'owner_access' => 'edit',
                    'required' => false,
                    'position' => 2,
                    'active' => true,
                    'settings' => (object) [],
                ],
            ],
        ], JSON_THROW_ON_ERROR));
        $company = $this->reader->read(json_encode([
            'schema_version' => 1,
            'code' => 'company',
            'target' => 'company_entity',
            'label' => ['en' => 'Company'],
            'position' => 2,
            'active' => true,
            'fields' => [
                [
                    'code' => 'npwp',
                    'label' => ['en' => 'NPWP'],
                    'help' => (object) [],
                    'type' => 'text',
                    'widget' => 'text',
                    'formatter' => 'plain',
                    'owner_access' => 'hidden',
                    'required' => false,
                    'position' => 1,
                    'active' => true,
                    'settings' => ['max_length' => 16],
                ],
                [
                    'code' => 'photo',
                    'label' => ['en' => 'Photo'],
                    'help' => (object) [],
                    'type' => 'image',
                    'widget' => 'file',
                    'formatter' => 'image',
                    'owner_access' => 'hidden',
                    'required' => false,
                    'position' => 2,
                    'active' => true,
                    'settings' => (object) [],
                ],
                [
                    'code' => 'region',
                    'label' => ['en' => 'Region'],
                    'help' => (object) [],
                    'type' => 'region',
                    'widget' => 'region',
                    'formatter' => 'label',
                    'owner_access' => 'hidden',
                    'required' => false,
                    'position' => 3,
                    'active' => true,
                    'settings' => (object) [],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $userJson = $this->exporter->export($user);
        $companyJson = $this->exporter->export($company);
        self::assertSame($userJson, $this->exporter->export($this->reader->read($userJson)));
        self::assertSame($companyJson, $this->exporter->export($this->reader->read($companyJson)));

        $userFields = $this->fields($userJson);
        $companyFields = $this->fields($companyJson);
        self::assertSame('image', $userFields[0]['type'] ?? null);
        self::assertSame([], $userFields[0]['settings'] ?? null);
        self::assertSame('region', $userFields[1]['type'] ?? null);
        self::assertSame([], $userFields[1]['settings'] ?? null);
        self::assertSame('npwp', $companyFields[0]['code'] ?? null);
        self::assertSame('text', $companyFields[0]['type'] ?? null);
        self::assertSame(['max_length' => 16], $companyFields[0]['settings'] ?? null);
        self::assertSame([], $companyFields[1]['settings'] ?? null);
        self::assertSame([], $companyFields[2]['settings'] ?? null);

        foreach ([$userJson, $companyJson] as $json) {
            $this->assertDefinitionOnly($json);
            self::assertFalse(str_contains($json, '001234567890123'));
            self::assertFalse(str_contains($json, 'Jakarta'));
            self::assertFalse(str_contains($json, 'catalog.sqlite'));
        }
    }

    public function testComparerReportsDefinitionChangesWithoutPrivateValues(): void
    {
        $current = $this->set('personal', [
            $this->field('photo', 'image', 5, 'edit'),
            $this->choice('marital_status', 10, ['single', 'married']),
        ]);
        $incoming = $this->set('personal', [
            $this->field('photo', 'image', 5, 'read'),
            $this->choice('marital_status', 10, ['married', 'single', 'divorced']),
            $this->field('note', 'text', 15, 'hidden'),
        ]);

        $comparison = $this->comparer->compare($incoming, $current);
        self::assertFalse($comparison->isEmpty());
        self::assertSame(['personal.photo.owner_access'], array_column($comparison->ofKind('owner_access'), 'path'));
        self::assertSame('edit', $comparison->ofKind('owner_access')[0]['from']);
        self::assertSame('read', $comparison->ofKind('owner_access')[0]['to']);
        self::assertContains('personal.note', array_column($comparison->ofKind('added'), 'path'));
        self::assertContains('personal.marital_status.settings.options.divorced', array_column($comparison->ofKind('added'), 'path'));
        self::assertContains('personal.marital_status.settings.options', array_column($comparison->ofKind('changed'), 'path'));

        $missingOption = $this->comparer->compare(
            $this->set('personal', [$this->choice('marital_status', 10, ['single'])]),
            $this->set('personal', [$this->choice('marital_status', 10, ['single', 'married'])]),
        );
        self::assertSame(['personal.marital_status.settings.options.married'], array_column($missingOption->ofKind('conflict'), 'path'));

        $destinationOnly = $this->comparer->compareAll(
            [$this->set('personal', [$this->field('photo', 'image', 5, 'edit')])],
            [
                $this->set('personal', [$this->field('photo', 'image', 5, 'edit'), $this->field('legacy', 'text', 20, 'hidden')]),
                $this->set('company', [$this->field('npwp', 'text', 1, 'hidden')], 'company_entity'),
            ],
        );
        self::assertContains('personal.legacy', array_column($destinationOnly->ofKind('destination_only'), 'path'));
        self::assertContains('company', array_column($destinationOnly->ofKind('destination_only'), 'path'));

        $encoded = json_encode($comparison->entries, JSON_THROW_ON_ERROR);
        self::assertFalse(str_contains($encoded, 'married-value'));
        self::assertFalse(str_contains($encoded, 'profile-photos'));
        self::assertTrue($this->comparer->compare($current, $current)->isEmpty());
    }

    public function testThirdTargetExportOmitsCatalogAndFileReferences(): void
    {
        $set = new ProfileSet(
            'location',
            'venue',
            new LocalizedText('Location', 'Lokasi'),
            3,
            true,
            [
                'region' => new FieldDefinition(
                    'location.region', 'region', new LocalizedText('Region'), new LocalizedText(''),
                    'region', 'region', 'label', 'read', false, 1, true, [],
                ),
            ],
        );
        $exported = $this->exporter->export($set);
        self::assertSame($exported, $this->exporter->export($this->reader->read($exported)));
        $this->assertDefinitionOnly($exported);
        self::assertTrue(str_contains($exported, '"target": "venue"'));
        self::assertFalse(str_contains($exported, 'Bandung'));
        self::assertFalse(str_contains($exported, 'country_code'));
    }

    /** @param list<array<string, mixed>> $fields */
    private function set(string $code, array $fields, string $target = 'user'): ProfileSet
    {
        return $this->reader->read(json_encode([
            'schema_version' => 1,
            'code' => $code,
            'target' => $target,
            'label' => ['en' => ucfirst($code)],
            'position' => 1,
            'active' => true,
            'fields' => $fields,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function field(string $code, string $type, int $position, string $access): array
    {
        $widget = match ($type) {
            'image' => 'file',
            'region' => 'region',
            default => 'text',
        };
        $formatter = match ($type) {
            'image' => 'image',
            'region' => 'label',
            default => 'plain',
        };

        return [
            'code' => $code,
            'label' => ['en' => ucfirst($code)],
            'help' => (object) [],
            'type' => $type,
            'widget' => $widget,
            'formatter' => $formatter,
            'owner_access' => $access,
            'required' => false,
            'position' => $position,
            'active' => true,
            'settings' => (object) [],
        ];
    }

    /**
     * @param list<string> $options
     *
     * @return array<string, mixed>
     */
    private function choice(string $code, int $position, array $options): array
    {
        return $this->choiceField($code, $position, array_map(
            static fn (string $option): array => ['code' => $option, 'label' => ['en' => ucfirst($option)], 'active' => true],
            $options,
        ));
    }

    /**
     * @param list<array<string, mixed>> $options
     *
     * @return array<string, mixed>
     */
    private function choiceField(string $code, int $position, array $options): array
    {
        return [
            'code' => $code,
            'label' => ['en' => ucfirst($code)],
            'help' => (object) [],
            'type' => 'choice',
            'widget' => 'select',
            'formatter' => 'label',
            'owner_access' => 'edit',
            'required' => false,
            'position' => $position,
            'active' => true,
            'settings' => ['multiple' => false, 'options' => $options],
        ];
    }

    /** @return array<string, mixed> */
    private function textField(string $code, int $position): array
    {
        return $this->field($code, 'text', $position, 'hidden');
    }

    private function assertDefinitionOnly(string $json): void
    {
        foreach ([
            'profile_data', 'profile-photos', 'file_id', 'fileId', 'exported_at',
            'catalog', 'country_code', 'state_id', 'city_id', 'password', 'npwp_value',
        ] as $needle) {
            self::assertFalse(str_contains($json, $needle), $needle);
        }
        self::assertSame(0, preg_match('/"id"\s*:\s*\d+/', $json));

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertArrayNotHasKey('id', $decoded);
        self::assertSame(['schema_version', 'code', 'target', 'label', 'position', 'active', 'fields'], array_keys($decoded));
        foreach ($this->fields($json) as $field) {
            self::assertSame(
                ['code', 'label', 'help', 'type', 'widget', 'formatter', 'owner_access', 'required', 'position', 'active', 'settings'],
                array_keys($field),
            );
            self::assertArrayNotHasKey('id', $field);
            self::assertArrayNotHasKey('value', $field);
        }
    }

    /** @return list<array<string, mixed>> */
    private function fields(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $fields = $decoded['fields'] ?? null;
        self::assertIsArray($fields);
        $normalized = [];
        foreach ($fields as $field) {
            self::assertIsArray($field);
            $row = [];
            foreach ($field as $key => $value) {
                self::assertIsString($key);
                $row[$key] = $value;
            }
            $normalized[] = $row;
        }

        return $normalized;
    }
}
