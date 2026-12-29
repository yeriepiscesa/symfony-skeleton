<?php

namespace ProfileBuilder;

final readonly class LocalizedText
{
    public function __construct(public string $en, public ?string $id = null)
    {
    }

    public function forLocale(string $locale): string
    {
        return 'id' === $locale && null !== $this->id && '' !== trim($this->id) ? $this->id : $this->en;
    }
}
