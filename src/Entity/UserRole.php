<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'user_roles')]
class UserRole extends UserReference
{
    #[ORM\Column(options: ['default' => 1])]
    #[Assert\NotNull, Assert\Range(min: 1, max: 2147483647)]
    public ?int $level = 1;

    #[ORM\Column(name: 'is_superadmin', options: ['default' => false])]
    public bool $superadmin = false;
}
