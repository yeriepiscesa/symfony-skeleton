<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'user_role_assignments')]
#[ORM\UniqueConstraint(name: 'uniq_user_membership', columns: ['user_id', 'entity_id', 'group_id', 'role_id'])]
class UserRoleAssignment implements \Stringable
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'RESTRICT')]
    public ?CompanyEntity $entity = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'RESTRICT')]
    public ?UserGroup $group = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    public ?UserRole $role = null;

    #[ORM\Column(options: ['default' => true])]
    public bool $active = true;

    #[ORM\Column(name: 'is_primary', options: ['default' => false])]
    public bool $primary = false;

    #[ORM\Column(options: ['default' => 1])]
    #[Assert\NotNull, Assert\Range(min: 1, max: 2147483647)]
    public ?int $priority = 1;

    public function __toString(): string
    {
        return implode(' → ', array_filter([$this->entity, $this->group, $this->role]));
    }

    #[Assert\Callback]
    public function validateMembership(ExecutionContextInterface $context): void
    {
        // The first superadmin can exist before any entities or groups are configured.
        if (null !== $this->id && !$this->entity && !$this->group && $this->role?->superadmin) {
            return;
        }

        if (!$this->entity || !$this->group) {
            $context->buildViolation('Select both an entity and a group.')
                ->atPath($this->entity ? 'group' : 'entity')->addViolation();
        }
    }
}
