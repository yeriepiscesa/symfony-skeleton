<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'company_entities')]
class CompanyEntity extends UserReference
{
    /** @var array<string, array<string, mixed>>|null */
    #[ORM\Column(nullable: true)]
    private ?array $profileData = null;

    #[ORM\Column(unique: true, nullable: true)]
    private ?string $npwp = null;

    /** @return array<string, array<string, mixed>> */
    public function getProfileData(): array
    {
        return $this->profileData ?? [];
    }

    /** @param array<string, array<string, mixed>> $data */
    public function replaceProfileData(array $data): void
    {
        foreach ($data as $set => $fields) {
            if ('company.npwp' === $set || array_key_exists('npwp', $fields)) {
                throw new \InvalidArgumentException('Company NPWP must use its own column.');
            }
        }
        $this->profileData = $data ?: null;
    }

    public function getNpwp(): ?string
    {
        return $this->npwp;
    }

    public function setNpwp(?string $value): void
    {
        $this->npwp = self::normalizeNpwp($value);
    }

    public static function normalizeNpwp(?string $value): ?string
    {
        if (null === $value || '' === trim($value)) {
            return null;
        }

        $digits = str_replace([' ', '.', '-'], '', $value);
        if (!ctype_digit($digits) || strlen($digits) > 255) {
            throw new \InvalidArgumentException('Invalid company NPWP.');
        }

        return $digits;
    }
}
