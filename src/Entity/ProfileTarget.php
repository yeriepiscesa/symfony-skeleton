<?php

namespace App\Entity;

enum ProfileTarget: string
{
    case User = 'user';
    case CompanyEntity = 'company_entity';

    public const OWNER_ACCESS = [
        self::User->value => ['hidden', 'read', 'edit'],
        self::CompanyEntity->value => ['hidden'],
    ];

    public static function forRecord(User|CompanyEntity $record): self
    {
        return $record instanceof User ? self::User : self::CompanyEntity;
    }
}
