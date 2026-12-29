<?php

namespace App\Service;

use App\Entity\CompanyEntity;
use App\Entity\ProfileField;
use App\Entity\ProfileTarget;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use ProfileBuilder\DefinitionReader;
use ProfileBuilder\FieldDefinition;
use ProfileBuilder\ValueMerger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ProfileValues
{
    private const NPWP = 'company.npwp';

    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private UserPasswordHasherInterface $hasher,
        private DefinitionReader $reader,
        private ValueMerger $merger,
        private ProfilePhotos $photos,
        private TranslatorInterface $translator,
    ) {
    }

    /** @return array<string, FieldDefinition> */
    public function definitions(User|CompanyEntity $record): array
    {
        return $this->fields($record, $this->owner($record));
    }

    /** @return array<string, FieldDefinition> */
    private function fields(User|CompanyEntity $record, ?User $owner): array
    {
        $target = ProfileTarget::forRecord($record);
        /** @var list<ProfileField> $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('f', 's')->from(ProfileField::class, 'f')->join('f.profileSet', 's')
            ->where('s.target = :target AND s.active = true AND f.active = true')
            ->setParameter('target', $target->value)
            ->orderBy('s.position')->addOrderBy('s.code')->addOrderBy('f.position')->addOrderBy('f.code')
            ->getQuery()->getResult();

        $fields = [];
        foreach ($rows as $row) {
            if (!$row->active || !$row->profileSet->active || ($owner && !in_array($row->ownerAccess, ['read', 'edit'], true))) {
                continue;
            }
            $set = $row->profileSet->code;
            $field = $this->reader->field((object) [
                'code' => $row->code, 'type' => $row->type, 'widget' => $row->widget, 'formatter' => $row->formatter,
                'label' => (object) $row->label, 'help' => (object) $row->help, 'owner_access' => $row->ownerAccess,
                'required' => $row->required, 'position' => $row->position, 'active' => $row->active,
                'settings' => json_decode(json_encode((object) $row->settings, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR),
            ], $set, $target->value, $set.'.'.$row->code);
            if (('npwp' === $field->code && $record instanceof CompanyEntity && self::NPWP !== $field->key)
                || (self::NPWP === $field->key && (!$record instanceof CompanyEntity || 'text' !== $field->type || 'text' !== $field->widget
                    || 'plain' !== $field->formatter || $field->required))) {
                throw new \InvalidArgumentException('Invalid company NPWP definition.');
            }
            $fields[$field->key] = $field;
        }

        return $fields;
    }

    public function get(User|CompanyEntity $record, string $key): mixed
    {
        $field = $this->definitions($record)[$key] ?? throw new AccessDeniedException();
        if ($record instanceof CompanyEntity && self::NPWP === $key) {
            return $record->getNpwp();
        }
        [$set] = explode('.', $key);

        return $record->getProfileData()[$set][$field->code] ?? (($field->settings['multiple'] ?? false) ? [] : null);
    }

    public function set(
        User|CompanyEntity $record,
        string $key,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] ?string $currentPassword = null,
    ): void {
        $this->patch($record, [$key => $value], $currentPassword);
    }

    /** @param array<string, mixed> $changes */
    public function patch(
        User|CompanyEntity $record,
        #[\SensitiveParameter] array $changes,
        #[\SensitiveParameter] ?string $currentPassword = null,
    ): void {
        $owner = $this->owner($record);
        if ($owner && (null === $currentPassword || !$this->hasher->isPasswordValid($owner, $currentPassword))) {
            throw new AccessDeniedException();
        }
        $fields = $this->fields($record, $owner);
        foreach (array_keys($changes) as $key) {
            if (!isset($fields[$key]) || ($owner && 'edit' !== $fields[$key]->ownerAccess)) {
                throw new AccessDeniedException();
            }
        }

        $writeNumber = $record instanceof CompanyEntity && array_key_exists(self::NPWP, $changes);
        if ($writeNumber) {
            $value = $changes[self::NPWP];
            if (null !== $value && !is_string($value)) {
                throw new \InvalidArgumentException('Invalid company NPWP.');
            }
            $number = CompanyEntity::normalizeNpwp($value);
            $this->merger->merge($fields, [], [self::NPWP => $number]);
            if (null !== $number) {
                $existing = $this->em->getRepository(CompanyEntity::class)->findOneBy(['npwp' => $number]);
                if ($existing && $existing->id !== $record->id) {
                    $this->duplicate();
                }
            }
            unset($changes[self::NPWP]);
        }

        $images = [];
        foreach ($changes as $key => $value) {
            if ('image' === $fields[$key]->type) {
                $images[$key] = $this->photos->prepare($value);
                $changes[$key] = $images[$key]['id'] ?? null;
            }
        }
        $data = $this->merger->merge($fields, $record->getProfileData(), $changes);
        foreach ($images as $key => $image) {
            $this->photos->schedule($record, $key, $image);
        }
        $record->replaceProfileData($data);
        if ($writeNumber) {
            $record->setNpwp($number);
        }
    }

    /** Call after the caller's transaction has rolled back. */
    public function rethrowConflict(UniqueConstraintViolationException $error): never
    {
        if (preg_match("/for key ['`\"](?:company_entities\.)?UNIQ_487B71889E37A971['`\"]|UNIQUE constraint failed: company_entities\.npwp$/i", $error->getMessage())) {
            $this->duplicate();
        }

        throw $error;
    }

    private function duplicate(): never
    {
        throw new \InvalidArgumentException(self::NPWP.' · '.$this->translator->trans('This NPWP is already in use.', domain: 'validators'));
    }

    private function owner(User|CompanyEntity $record): ?User
    {
        $actor = $this->security->getUser();
        if (!$actor instanceof User || !$actor->active || null === $actor->id || !$this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            throw new AccessDeniedException();
        }
        if ($record instanceof User && $actor->id === $record->id) {
            return $actor;
        }
        if (!$actor->isSuperadmin()) {
            throw new AccessDeniedException();
        }

        return null;
    }
}
