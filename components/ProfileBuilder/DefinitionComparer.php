<?php

namespace ProfileBuilder;

use InvalidArgumentException;
use JsonException;

final readonly class DefinitionComparer
{
    public function __construct(private DefinitionExporter $exporter = new DefinitionExporter())
    {
    }

    public function compare(ProfileSet $incoming, ProfileSet $destination): DefinitionComparison
    {
        return $this->compareAll([$incoming], [$destination]);
    }

    /**
     * Compare definitions without writing. Incoming is the reviewed source; destination is the current install.
     *
     * @param iterable<ProfileSet> $incoming
     * @param iterable<ProfileSet> $destination
     */
    public function compareAll(iterable $incoming, iterable $destination): DefinitionComparison
    {
        $source = $this->index($incoming, 'incoming');
        $current = $this->index($destination, 'destination');
        $codes = array_keys($source + $current);
        sort($codes, SORT_STRING);

        $entries = [];
        foreach ($codes as $code) {
            if (!isset($current[$code])) {
                $entries[] = $this->entry($code, 'added', null, $this->snapshot($source[$code]));
                continue;
            }
            if (!isset($source[$code])) {
                $entries[] = $this->entry($code, 'destination_only', $this->snapshot($current[$code]), null);
                continue;
            }
            array_push($entries, ...$this->sets($code, $source[$code], $current[$code]));
        }

        return new DefinitionComparison($entries);
    }

    /**
     * @param iterable<ProfileSet> $sets
     *
     * @return array<string, ProfileSet>
     */
    private function index(iterable $sets, string $side): array
    {
        $indexed = [];
        foreach ($sets as $set) {
            if (isset($indexed[$set->code])) {
                throw new InvalidArgumentException($side.' contains duplicate set code '.$set->code.'.');
            }
            $indexed[$set->code] = $set;
        }

        return $indexed;
    }

    /** @return list<array{path: string, kind: 'added'|'changed'|'destination_only'|'conflict'|'owner_access', from: mixed, to: mixed}> */
    private function sets(string $code, ProfileSet $incoming, ProfileSet $destination): array
    {
        $source = $this->snapshot($incoming);
        $current = $this->snapshot($destination);
        $entries = [];
        if ($source['target'] !== $current['target']) {
            $entries[] = $this->entry($code.'.target', 'conflict', $current['target'], $source['target']);
        }
        foreach (['label', 'position', 'active'] as $property) {
            if ($source[$property] !== $current[$property]) {
                $entries[] = $this->entry($code.'.'.$property, 'changed', $current[$property], $source[$property]);
            }
        }

        $sourceFields = $this->fields($source['fields'] ?? null);
        $currentFields = $this->fields($current['fields'] ?? null);
        $fieldCodes = array_keys($sourceFields + $currentFields);
        usort($fieldCodes, static function (string $left, string $right) use ($sourceFields, $currentFields): int {
            $leftField = $sourceFields[$left] ?? $currentFields[$left];
            $rightField = $sourceFields[$right] ?? $currentFields[$right];

            return $leftField['position'] <=> $rightField['position'] ?: $left <=> $right;
        });

        foreach ($fieldCodes as $fieldCode) {
            $path = $code.'.'.$fieldCode;
            if (!isset($currentFields[$fieldCode])) {
                $entries[] = $this->entry($path, 'added', null, $sourceFields[$fieldCode]);
                continue;
            }
            if (!isset($sourceFields[$fieldCode])) {
                $entries[] = $this->entry($path, 'destination_only', $currentFields[$fieldCode], null);
                continue;
            }
            array_push($entries, ...$this->field($path, $sourceFields[$fieldCode], $currentFields[$fieldCode]));
        }

        return $entries;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function fields(mixed $fields): array
    {
        if (!is_array($fields)) {
            throw new InvalidArgumentException('Exported fields must be a list.');
        }
        $indexed = [];
        foreach ($fields as $field) {
            if (!is_array($field) || !is_string($field['code'] ?? null)) {
                throw new InvalidArgumentException('Exported field is missing a code.');
            }
            $indexed[$field['code']] = $this->map($field);
        }

        return $indexed;
    }

    /**
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $destination
     *
     * @return list<array{path: string, kind: 'added'|'changed'|'destination_only'|'conflict'|'owner_access', from: mixed, to: mixed}>
     */
    private function field(string $path, array $incoming, array $destination): array
    {
        $entries = [];
        if (($incoming['type'] ?? null) !== ($destination['type'] ?? null)) {
            $entries[] = $this->entry($path.'.type', 'conflict', $destination['type'] ?? null, $incoming['type'] ?? null);
        }
        $sourceMultiple = $this->multiple($incoming);
        $currentMultiple = $this->multiple($destination);
        if ($sourceMultiple !== $currentMultiple) {
            $entries[] = $this->entry($path.'.settings.multiple', 'conflict', $currentMultiple, $sourceMultiple);
        }
        if (($incoming['owner_access'] ?? null) !== ($destination['owner_access'] ?? null)) {
            $entries[] = $this->entry($path.'.owner_access', 'owner_access', $destination['owner_access'] ?? null, $incoming['owner_access'] ?? null);
        }
        foreach (['label', 'help', 'widget', 'formatter', 'required', 'position', 'active'] as $property) {
            if (($incoming[$property] ?? null) !== ($destination[$property] ?? null)) {
                $entries[] = $this->entry($path.'.'.$property, 'changed', $destination[$property] ?? null, $incoming[$property] ?? null);
            }
        }

        $sourceSettings = $this->settings($incoming);
        $currentSettings = $this->settings($destination);
        foreach (['max_length', 'rows', 'min', 'max', 'max_choices'] as $property) {
            $hasSource = array_key_exists($property, $sourceSettings);
            $hasCurrent = array_key_exists($property, $currentSettings);
            if ($hasSource === $hasCurrent && (!$hasSource || $sourceSettings[$property] === $currentSettings[$property])) {
                continue;
            }
            $entries[] = $this->entry(
                $path.'.settings.'.$property,
                'changed',
                $hasCurrent ? $currentSettings[$property] : null,
                $hasSource ? $sourceSettings[$property] : null,
            );
        }

        array_push($entries, ...$this->options($path, $sourceSettings, $currentSettings));

        return $entries;
    }

    /**
     * @param array<string, mixed> $sourceSettings
     * @param array<string, mixed> $currentSettings
     *
     * @return list<array{path: string, kind: 'added'|'changed'|'destination_only'|'conflict'|'owner_access', from: mixed, to: mixed}>
     */
    private function options(string $path, array $sourceSettings, array $currentSettings): array
    {
        $source = $this->optionMap($sourceSettings['options'] ?? []);
        $current = $this->optionMap($currentSettings['options'] ?? []);
        if ([] === $source && [] === $current) {
            return [];
        }

        $entries = [];
        foreach ($current as $code => $option) {
            if (!isset($source[$code])) {
                $entries[] = $this->entry($path.'.settings.options.'.$code, 'conflict', $option, null);
            }
        }
        foreach ($source as $code => $option) {
            if (!isset($current[$code])) {
                $entries[] = $this->entry($path.'.settings.options.'.$code, 'added', null, $option);
                continue;
            }
            if ($option !== $current[$code]) {
                $entries[] = $this->entry($path.'.settings.options.'.$code, 'changed', $current[$code], $option);
            }
        }

        $sharedSource = array_values(array_intersect(array_keys($source), array_keys($current)));
        $sharedCurrent = array_values(array_intersect(array_keys($current), array_keys($source)));
        if ($sharedSource !== $sharedCurrent) {
            $entries[] = $this->entry($path.'.settings.options', 'changed', array_keys($current), array_keys($source));
        }

        return $entries;
    }

    /** @param array<string, mixed> $field */
    private function multiple(array $field): ?bool
    {
        $settings = $this->settings($field);
        if (!array_key_exists('multiple', $settings)) {
            return null;
        }

        return true === $settings['multiple'];
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return array<string, mixed>
     */
    private function settings(array $field): array
    {
        $settings = $field['settings'] ?? [];
        if (!is_array($settings)) {
            return [];
        }
        $normalized = [];
        foreach ($settings as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function optionMap(mixed $options): array
    {
        if (!is_array($options)) {
            return [];
        }
        $indexed = [];
        foreach ($options as $option) {
            if (!is_array($option) || !is_string($option['code'] ?? null)) {
                continue;
            }
            $indexed[$option['code']] = $this->map($option);
        }

        return $indexed;
    }

    /** @return array<string, mixed> */
    private function snapshot(ProfileSet $set): array
    {
        try {
            $decoded = json_decode($this->exporter->export($set), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Definition cannot be compared.', previous: $e);
        }
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Definition cannot be compared.');
        }
        $snapshot = [];
        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $snapshot[$key] = $value;
            }
        }

        return $snapshot;
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<string, mixed>
     */
    private function map(array $value): array
    {
        $mapped = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $mapped[$key] = $item;
            }
        }

        return $mapped;
    }

    /**
     * @param 'added'|'changed'|'destination_only'|'conflict'|'owner_access' $kind
     *
     * @return array{path: string, kind: 'added'|'changed'|'destination_only'|'conflict'|'owner_access', from: mixed, to: mixed}
     */
    private function entry(string $path, string $kind, mixed $from, mixed $to): array
    {
        return ['path' => $path, 'kind' => $kind, 'from' => $from, 'to' => $to];
    }
}
