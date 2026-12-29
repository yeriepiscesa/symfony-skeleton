<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'options')]
class Option
{
    public function __construct(
        #[ORM\Id, ORM\Column(name: 'option_name', length: 64)]
        public readonly string $name,

        #[ORM\Column(name: 'option_value', type: Types::TEXT)]
        public string $value,
    ) {
    }
}
