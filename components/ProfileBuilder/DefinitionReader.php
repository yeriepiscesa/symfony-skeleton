<?php

namespace ProfileBuilder;

use InvalidArgumentException;
use stdClass;

/** @phpstan-import-type Settings from FieldDefinition */
final readonly class DefinitionReader
{
    public const MAX_BYTES = 1_048_576;
    public const MAX_DEPTH = 16;

    /** @param array<string, list<string>> $ownerAccessByTarget Allowed owner modes per registered target. */
    public function __construct(private array $ownerAccessByTarget)
    {
    }

    public function read(string $json): ProfileSet
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidArgumentException('$ exceeds 1 MiB.');
        }

        try {
            // json_decode reserves one level for the value inside the innermost container.
            $data = json_decode($json, false, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('$ '.$e->getMessage(), previous: $e);
        }

        $set = self::object($data, '$', ['schema_version', 'code', 'target', 'label', 'position', 'active', 'fields']);
        if (1 !== $set->schema_version) {
            throw new InvalidArgumentException('$.schema_version must be 1.');
        }

        $code = self::code($set->code, '$.code');
        $target = self::code($set->target, '$.target');
        if (!isset($this->ownerAccessByTarget[$target])) {
            throw new InvalidArgumentException('$.target is not registered.');
        }
        if (!is_array($set->fields)) {
            throw new InvalidArgumentException('$.fields must be a list.');
        }

        $fields = [];
        foreach ($set->fields as $index => $data) {
            $path = '$.fields['.$index.']';
            $field = $this->field($data, $code, $target, $path);
            if (isset($fields[$field->code])) {
                throw new InvalidArgumentException($path.'.code duplicates another field.');
            }
            $fields[$field->code] = $field;
        }

        return new ProfileSet(
            $code, $target, self::text($set->label, '$.label'),
            self::integer($set->position, '$.position'), self::boolean($set->active, '$.active'), $fields,
        );
    }

    public function field(mixed $data, string $setCode, string $target, string $path): FieldDefinition
    {
        $field = self::object($data, $path, [
            'code', 'label', 'help', 'type', 'widget', 'formatter', 'owner_access', 'required', 'position', 'active', 'settings',
        ]);
        $code = self::code($field->code, $path.'.code');
        $access = $field->owner_access;
        if (!in_array($access, ['hidden', 'read', 'edit'], true) || !in_array($access, $this->ownerAccessByTarget[$target], true)) {
            throw new InvalidArgumentException($path.'.owner_access is not allowed.');
        }

        $type = $field->type;
        if (!is_string($type) || !isset(FieldDefinition::TYPES[$type])) {
            throw new InvalidArgumentException($path.'.type is unknown.');
        }
        $rules = FieldDefinition::TYPES[$type];
        $required = self::boolean($field->required, $path.'.required');
        if ('image' === $type && $required) {
            throw new InvalidArgumentException($path.'.required must be false for images.');
        }
        if (!in_array($field->formatter, $rules['formatters'], true)) {
            throw new InvalidArgumentException($path.'.formatter is incompatible.');
        }

        $data = self::object($field->settings, $path.'.settings', [], $rules['settings']);
        $settings = self::settings($data, $type, $path.'.settings');
        $widgets = ($settings['multiple'] ?? false) ? FieldDefinition::TYPES['choice']['multiple_widgets'] : $rules['widgets'];
        if (!in_array($field->widget, $widgets, true)) {
            throw new InvalidArgumentException($path.'.widget is incompatible.');
        }
        if ('textarea' !== $field->widget && isset($settings['rows'])) {
            throw new InvalidArgumentException($path.'.settings.rows requires textarea.');
        }

        return new FieldDefinition(
            $setCode.'.'.$code, $code, self::text($field->label, $path.'.label'),
            self::text($field->help, $path.'.help', true), $type, $field->widget, $field->formatter,
            $access, $required, self::integer($field->position, $path.'.position'),
            self::boolean($field->active, $path.'.active'), $settings,
        );
    }

    /** @return Settings */
    private static function settings(stdClass $data, string $type, string $path): array
    {
        $settings = [];
        if ('choice' === $type) {
            $settings['multiple'] = self::boolean($data->multiple ?? null, $path.'.multiple');
            if (!$settings['multiple'] && property_exists($data, 'max_choices')) {
                throw new InvalidArgumentException($path.'.max_choices requires multiple choice.');
            }
            $settings['options'] = self::options($data->options ?? null, $path.'.options');
        }
        foreach (['max_length', 'rows', 'max_choices'] as $key) {
            if (property_exists($data, $key)) {
                $settings[$key] = self::integer($data->$key, $path.'.'.$key);
                if ($settings[$key] < 1) {
                    throw new InvalidArgumentException($path.'.'.$key.' must be positive.');
                }
            }
        }
        foreach (['min', 'max'] as $key) {
            if (property_exists($data, $key)) {
                $settings[$key] = 'integer' === $type
                    ? self::integer($data->$key, $path.'.'.$key)
                    : self::date($data->$key, $path.'.'.$key);
            }
        }
        if (isset($settings['min'], $settings['max']) && $settings['min'] > $settings['max']) {
            throw new InvalidArgumentException($path.'.min exceeds max.');
        }

        return $settings;
    }

    private static function date(mixed $value, string $path): string
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException($path.' must be a calendar date (YYYY-MM-DD).');
        }

        return $value;
    }

    /** @return array<string, array{label: LocalizedText, active: bool}> */
    private static function options(mixed $data, string $path): array
    {
        if (!is_array($data) || [] === $data) {
            throw new InvalidArgumentException($path.' must be a non-empty list.');
        }

        $options = [];
        foreach ($data as $index => $item) {
            $itemPath = $path.'['.$index.']';
            $option = self::object($item, $itemPath, ['code', 'label', 'active']);
            $code = self::code($option->code, $itemPath.'.code');
            if (isset($options[$code])) {
                throw new InvalidArgumentException($itemPath.'.code duplicates another option.');
            }
            $options[$code] = [
                'label' => self::text($option->label, $itemPath.'.label'),
                'active' => self::boolean($option->active, $itemPath.'.active'),
            ];
        }

        return $options;
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     */
    private static function object(mixed $value, string $path, array $required, array $optional = []): stdClass
    {
        if (!$value instanceof stdClass) {
            throw new InvalidArgumentException($path.' must be an object.');
        }
        foreach ($required as $key) {
            if (!property_exists($value, $key)) {
                throw new InvalidArgumentException($path.'.'.$key.' is required.');
            }
        }
        if (array_diff(array_keys(get_object_vars($value)), $required, $optional)) {
            throw new InvalidArgumentException($path.' contains an unknown property.');
        }

        return $value;
    }

    private static function text(mixed $data, string $path, bool $help = false): LocalizedText
    {
        $text = self::object($data, $path, [], ['en', 'id']);
        if ($help && [] === get_object_vars($text)) {
            return new LocalizedText('');
        }
        $id = property_exists($text, 'id') ? $text->id : '';
        if (!is_string($id)) {
            throw new InvalidArgumentException($path.'.id must be a string.');
        }
        if (!is_string($text->en ?? null) || ('' === trim($text->en) && (!$help || '' !== trim($id)))) {
            throw new InvalidArgumentException($path.'.en must contain English text.');
        }

        return new LocalizedText($text->en, '' === $id ? null : $id);
    }

    public static function code(mixed $value, string $path): string
    {
        if (!is_string($value) || strlen($value) > 64 || !preg_match('/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/D', $value)) {
            throw new InvalidArgumentException($path.' must be an ASCII snake_case code of at most 64 characters.');
        }

        return $value;
    }

    private static function integer(mixed $value, string $path): int
    {
        if (!is_int($value)) {
            throw new InvalidArgumentException($path.' must be an integer.');
        }

        return $value;
    }

    private static function boolean(mixed $value, string $path): bool
    {
        if (!is_bool($value)) {
            throw new InvalidArgumentException($path.' must be a boolean.');
        }

        return $value;
    }
}
