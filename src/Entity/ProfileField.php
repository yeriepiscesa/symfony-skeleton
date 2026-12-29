<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use ProfileBuilder\DefinitionReader;

#[ORM\Entity]
#[ORM\Table(name: 'profile_fields')]
#[ORM\UniqueConstraint(name: 'uniq_profile_field_code', columns: ['profile_set_id', 'code'])]
class ProfileField
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    /**
     * @param array<string, string> $label
     * @param array<string, string> $help
     * @param array<string, mixed> $settings
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        public readonly ProfileSet $profileSet,

        #[ORM\Column(length: 64)]
        public readonly string $code,

        #[ORM\Column(length: 64)]
        public readonly string $type,

        #[ORM\Column(length: 64)]
        public string $widget,

        #[ORM\Column(length: 64)]
        public string $formatter,

        #[ORM\Column]
        public array $label,

        #[ORM\Column]
        public array $help = [],

        #[ORM\Column(length: 6)]
        public string $ownerAccess = 'hidden' {
            set {
                if (!in_array($value, ProfileTarget::OWNER_ACCESS[$this->profileSet->target->value], true)) {
                    throw new \InvalidArgumentException('Owner access is not allowed for this target.');
                }
                $this->ownerAccess = $value;
            }
        },

        #[ORM\Column]
        public bool $required = false,

        #[ORM\Column]
        public int $position = 0,

        #[ORM\Column]
        public bool $active = false,

        #[ORM\Column]
        public private(set) array $settings = [],
    ) {
        DefinitionReader::code($code, 'profile_fields.code');
    }

    /** @param array<string, mixed> $settings */
    public function changeSettings(array $settings): void
    {
        if (($this->settings['multiple'] ?? false) !== ($settings['multiple'] ?? false)) {
            throw new \InvalidArgumentException('Field cardinality cannot change.');
        }
        $this->settings = $settings;
    }
}
