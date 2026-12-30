<?php

namespace ProfileBuilder;

/**
 * @phpstan-type Entry array{
 *     path: string,
 *     kind: 'added'|'changed'|'destination_only'|'conflict'|'owner_access',
 *     from: mixed,
 *     to: mixed
 * }
 */
final readonly class DefinitionComparison
{
    /** @param list<Entry> $entries */
    public function __construct(public array $entries)
    {
    }

    public function isEmpty(): bool
    {
        return [] === $this->entries;
    }

    /** @return list<Entry> */
    public function ofKind(string $kind): array
    {
        return array_values(array_filter($this->entries, static fn (array $entry): bool => $kind === $entry['kind']));
    }
}
