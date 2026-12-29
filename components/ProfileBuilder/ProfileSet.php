<?php

namespace ProfileBuilder;

final readonly class ProfileSet
{
    /** @param array<string, FieldDefinition> $fields Indexed by field code. */
    public function __construct(
        public string $code,
        public string $target,
        public LocalizedText $label,
        public int $position,
        public bool $active,
        public array $fields,
    ) {
    }
}
