<?php

namespace ProfileBuilder;

use InvalidArgumentException;
use JsonException;
use stdClass;

final readonly class DefinitionExporter
{
    private const SETTINGS = ['max_length', 'rows', 'min', 'max', 'multiple', 'options', 'max_choices'];

    public function export(ProfileSet $set): string
    {
        $payload = new stdClass();
        $payload->schema_version = 1;
        $payload->code = $set->code;
        $payload->target = $set->target;
        $payload->label = $this->text($set->label);
        $payload->position = $set->position;
        $payload->active = $set->active;
        $fields = array_values($set->fields);
        usort($fields, static fn (FieldDefinition $left, FieldDefinition $right): int => $left->position <=> $right->position ?: $left->code <=> $right->code);
        $payload->fields = array_map($this->field(...), $fields);

        try {
            $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Definition cannot be exported as JSON.', previous: $e);
        }

        return str_replace("\r\n", "\n", $json)."\n";
    }

    private function field(FieldDefinition $field): stdClass
    {
        $payload = new stdClass();
        $payload->code = $field->code;
        $payload->label = $this->text($field->label);
        $payload->help = $this->text($field->help, true);
        $payload->type = $field->type;
        $payload->widget = $field->widget;
        $payload->formatter = $field->formatter;
        $payload->owner_access = $field->ownerAccess;
        $payload->required = $field->required;
        $payload->position = $field->position;
        $payload->active = $field->active;
        $payload->settings = $this->settings($field);

        return $payload;
    }

    private function settings(FieldDefinition $field): stdClass
    {
        $payload = new stdClass();
        $settings = $field->settings;
        foreach (self::SETTINGS as $key) {
            if (!array_key_exists($key, $settings)) {
                continue;
            }
            if ('choice' !== $field->type && in_array($key, ['multiple', 'options', 'max_choices'], true)) {
                continue;
            }
            if ('options' === $key) {
                $payload->options = $this->options($settings['options'] ?? []);
                continue;
            }
            if ('max_choices' === $key && true !== ($settings['multiple'] ?? false)) {
                continue;
            }
            $payload->$key = $settings[$key];
        }

        return $payload;
    }

    /**
     * @param array<string, array{label: LocalizedText, active: bool}> $options
     *
     * @return list<stdClass>
     */
    private function options(array $options): array
    {
        $payload = [];
        foreach ($options as $code => $option) {
            $item = new stdClass();
            $item->code = $code;
            $item->label = $this->text($option['label']);
            $item->active = $option['active'];
            $payload[] = $item;
        }

        return $payload;
    }

    private function text(LocalizedText $text, bool $help = false): stdClass
    {
        $payload = new stdClass();
        if ($help && '' === $text->en && (null === $text->id || '' === $text->id)) {
            return $payload;
        }
        $payload->en = $text->en;
        if (null !== $text->id && '' !== $text->id) {
            $payload->id = $text->id;
        }

        return $payload;
    }
}
