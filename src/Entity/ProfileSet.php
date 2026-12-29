<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use ProfileBuilder\DefinitionReader;

#[ORM\Entity]
#[ORM\Table(name: 'profile_sets')]
class ProfileSet
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    /** @param array<string, string> $label */
    public function __construct(
        #[ORM\Column(length: 64, unique: true)]
        public readonly string $code,

        #[ORM\Column(length: 64)]
        public readonly ProfileTarget $target,

        #[ORM\Column]
        public array $label,

        #[ORM\Column]
        public int $position = 0,

        #[ORM\Column]
        public bool $active = false,
    ) {
        DefinitionReader::code($code, 'profile_sets.code');
    }
}
