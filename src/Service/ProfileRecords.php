<?php

namespace App\Service;

use App\Entity\CompanyEntity;
use App\Entity\ProfileTarget;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ProfileRecords
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function find(string $target, int $id): User|CompanyEntity|null
    {
        $class = match ($target) {
            ProfileTarget::User->value => User::class,
            ProfileTarget::CompanyEntity->value => CompanyEntity::class,
            default => null,
        };
        if (null === $class || $id < 1) {
            return null;
        }
        $record = $this->em->find($class, $id);

        return $record instanceof User || $record instanceof CompanyEntity ? $record : null;
    }
}
