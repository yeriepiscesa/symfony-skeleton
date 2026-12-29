<?php

namespace App\Service;

use App\Entity\CompanyEntity;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use ProfileBuilder\Form\ProfileForms;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class ProfileCrud
{
    /** @var array<int, FormInterface> */
    private array $submitted = [];

    public function __construct(
        private readonly ProfileValues $values,
        private readonly ProfileForms $profileForms,
        private readonly Security $security,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function remember(User|CompanyEntity $record, FormInterface $form): void
    {
        $this->submitted[spl_object_id($record)] = $form;
    }

    public function findNpwp(string $number): ?CompanyEntity
    {
        $existing = $this->em->getRepository(CompanyEntity::class)->findOneBy(['npwp' => $number]);

        return $existing instanceof CompanyEntity ? $existing : null;
    }

    public function persist(EntityManagerInterface $em, User|CompanyEntity $entity): void
    {
        $this->save($em, $entity, true);
    }

    public function update(EntityManagerInterface $em, User|CompanyEntity $entity): void
    {
        $this->save($em, $entity, false);
    }

    private function save(EntityManagerInterface $em, User|CompanyEntity $entity, bool $persist): void
    {
        $connection = $em->getConnection();
        $connection->beginTransaction();
        try {
            if ($persist) {
                $em->persist($entity);
            }
            $this->apply($entity);
            $em->flush();
            $connection->commit();
        } catch (UniqueConstraintViolationException $error) {
            $connection->rollBack();
            $this->values->rethrowConflict($error);
        } catch (\Throwable $error) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $error;
        } finally {
            unset($this->submitted[spl_object_id($entity)]);
        }
    }

    private function apply(User|CompanyEntity $record): void
    {
        $form = $this->submitted[spl_object_id($record)] ?? null;
        if (!$form instanceof FormInterface || !$form->has('profile')) {
            return;
        }
        $fields = $this->values->definitions($record);
        $changes = $this->profileForms->patch($form->get('profile'), $fields, $this->writable($record, $fields));
        if ($changes) {
            $this->values->patch($record, $changes);
        }
    }

    /**
     * @param array<string, \ProfileBuilder\FieldDefinition> $fields
     * @return list<string>
     */
    private function writable(User|CompanyEntity $record, array $fields): array
    {
        $actor = $this->security->getUser();
        if (!$actor instanceof User || !$actor->active || null === $actor->id || !$this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            throw new AccessDeniedException();
        }
        $owner = $record instanceof User && $actor->id === $record->id;
        $keys = [];
        foreach ($fields as $key => $field) {
            if (!$owner || 'edit' === $field->ownerAccess) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
