<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\MappedSuperclass]
#[UniqueEntity('code')]
abstract class UserReference implements \Stringable
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 64)]
    public ?string $code = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank, Assert\Length(max: 120)]
    public ?string $name = null;

    public function __toString(): string
    {
        return $this->name.' ('.$this->code.')';
    }
}
