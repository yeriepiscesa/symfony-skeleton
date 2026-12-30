<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[UniqueEntity('username')]
#[UniqueEntity('email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, \Stringable
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank, Assert\Length(max: 64), Assert\Regex('/^[a-zA-Z0-9._-]+$/D')]
    public ?string $username = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
    public ?string $email = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank, Assert\Length(max: 120)]
    public ?string $firstName = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    public ?string $lastName = null;

    #[ORM\Column]
    private string $password;

    #[ORM\Column]
    public bool $active = true;

    /** @var Collection<int, UserRoleAssignment> */
    #[ORM\OneToMany(mappedBy: 'user', targetEntity: UserRoleAssignment::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['entity' => 'ASC', 'primary' => 'DESC', 'priority' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Unique(fields: ['entity', 'group', 'role'], errorPath: 'role', message: 'This membership is already assigned.')]
    private Collection $memberships;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $lastLoginAt = null;

    /** @var array<string, array<string, mixed>>|null */
    #[ORM\Column(nullable: true)]
    private ?array $profileData = null;

    /** @return array<string, array<string, mixed>> */
    public function getProfileData(): array
    {
        return $this->profileData ?? [];
    }

    /** @param array<string, array<string, mixed>> $data */
    public function replaceProfileData(array $data): void
    {
        $this->profileData = $data ?: null;
    }

    public function __construct()
    {
        $this->memberships = new ArrayCollection();
    }

    public function __toString(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getUserIdentifier(): string
    {
        if (null === $this->username || '' === $this->username) {
            throw new \LogicException('A username is required to identify a user.');
        }

        return $this->username;
    }

    public function getRoles(): array
    {
        if (!$this->active) {
            return [];
        }

        return $this->isSuperadmin() ? ['ROLE_USER', 'ROLE_SUPERADMIN'] : ['ROLE_USER'];
    }

    public function isSuperadmin(): bool
    {
        return $this->active && array_any($this->getActiveUserRoles(), static fn (UserRole $role) => $role->superadmin);
    }

    /** @return list<UserRole> */
    public function getActiveUserRoles(): array
    {
        $roles = [];
        foreach ($this->memberships as $membership) {
            if ($membership->active && $membership->role && !in_array($membership->role, $roles, true)) {
                $roles[] = $membership->role;
            }
        }

        return $roles;
    }

    /** @return Collection<int, UserRoleAssignment> */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    /** @param Collection<int, UserRoleAssignment> $memberships */
    public function setMemberships(Collection $memberships): void
    {
        foreach ($this->memberships as $existing) {
            if (!$memberships->contains($existing)) {
                $this->unassignRole($existing);
            }
        }
        foreach ($memberships as $membership) {
            if (!$this->memberships->contains($membership)) {
                $this->assignRole($membership);
            }
        }
    }

    public function assignRole(UserRoleAssignment $membership): void
    {
        $membership->user = $this;
        $this->memberships->add($membership);
    }

    public function unassignRole(UserRoleAssignment $membership): void
    {
        $this->memberships->removeElement($membership);
    }

    #[Assert\Callback]
    public function validatePrimary(ExecutionContextInterface $context): void
    {
        $primaryByEntity = [];
        foreach ($this->memberships as $index => $membership) {
            if (!$membership->primary) {
                continue;
            }

            $entityId = $membership->entity->id ?? 'global';
            if (!$membership->active) {
                $context->buildViolation('A primary membership must be active.')
                    ->atPath("memberships[$index].primary")->addViolation();
            } elseif (isset($primaryByEntity[$entityId])) {
                $context->buildViolation('Only one membership per entity may be primary.')
                    ->atPath("memberships[$index].primary")->addViolation();
            } else {
                $primaryByEntity[$entityId] = true;
            }
        }
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hash): void
    {
        $this->password = $hash;
    }

    public function __serialize(): array
    {
        $data = (array) $this;
        unset($data["\0".self::class."\0memberships"], $data["\0".self::class."\0profileData"]);
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
