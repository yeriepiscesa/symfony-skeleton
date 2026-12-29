<?php

namespace ProfileBuilder;

/**
 * @phpstan-type Settings array{max_length?: int, rows?: int, min?: int|string, max?: int|string, multiple?: bool,
 *     max_choices?: int, options?: array<string, array{label: LocalizedText, active: bool}>}
 */
final readonly class FieldDefinition
{
    public const TYPES = [
        'text' => ['widgets' => ['text', 'textarea'], 'formatters' => ['plain', 'lines'], 'settings' => ['max_length', 'rows']],
        'email' => ['widgets' => ['email'], 'formatters' => ['plain'], 'settings' => ['max_length']],
        'url' => ['widgets' => ['url'], 'formatters' => ['plain'], 'settings' => ['max_length']],
        'tel' => ['widgets' => ['tel'], 'formatters' => ['plain'], 'settings' => ['max_length']],
        'integer' => ['widgets' => ['number'], 'formatters' => ['plain', 'number'], 'settings' => ['min', 'max']],
        'date' => ['widgets' => ['date'], 'formatters' => ['date', 'iso'], 'settings' => ['min', 'max']],
        'boolean' => ['widgets' => ['radio'], 'formatters' => ['label'], 'settings' => []],
        'choice' => [
            'widgets' => ['select', 'radio'],
            'multiple_widgets' => ['multiselect', 'checkboxes'],
            'formatters' => ['label'],
            'settings' => ['multiple', 'options', 'max_choices'],
        ],
        'image' => ['widgets' => ['file'], 'formatters' => ['image'], 'settings' => []],
        'region' => ['widgets' => ['region'], 'formatters' => ['label'], 'settings' => []],
    ];

    /** @param Settings $settings */
    public function __construct(
        public string $key,
        public string $code,
        public LocalizedText $label,
        public LocalizedText $help,
        public string $type,
        public string $widget,
        public string $formatter,
        public string $ownerAccess,
        public bool $required,
        public int $position,
        public bool $active,
        public array $settings,
    ) {
    }
}
