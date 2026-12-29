<?php

namespace App\Service;

use App\Entity\CompanyEntity;
use App\Entity\ProfileTarget;
use App\Entity\User;
use ProfileBuilder\Form\ProfileForms;
use ProfileBuilder\Form\ProfileType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ProfileFormFactory
{
    public function __construct(
        private ProfileValues $values,
        private ProfileForms $forms,
        private Security $security,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
        private ProfileCrud $crud,
    ) {
    }

    public function create(User|CompanyEntity $record, string $locale): FormInterface
    {
        [$fields, $writable, $data, $options] = $this->prepare($record, $locale);

        return $this->forms->create($fields, $data, $locale, $writable, $options);
    }

    public function attach(FormBuilderInterface $builder, User|CompanyEntity $record, string $locale): void
    {
        [$fields, $writable, $data, $options] = $this->prepare($record, $locale);
        if (!$fields) {
            return;
        }

        $builder->add('profile', ProfileType::class, $options + [
            'mapped' => false,
            'required' => false,
            'label' => 'Profile',
            'csrf_protection' => false,
            'fields' => $fields,
            'values' => $data,
            'writable' => $writable,
            'locale' => $locale,
            'data' => $this->forms->data($fields, $data),
        ]);
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($record, $fields, $writable): void {
            $form = $event->getForm();
            if (!$form->has('profile')) {
                return;
            }
            $this->crud->remember($record, $form);
            $profile = $form->get('profile');
            if (!$profile->isSubmitted()) {
                return;
            }
            try {
                $this->assertNpwp($record, $this->forms->patch($profile, $fields, $writable));
            } catch (\InvalidArgumentException $error) {
                $message = $this->fieldMessage($error);
                $profile->addError(new FormError($message));
                $form->addError(new FormError($message));
            }
        });
    }

    public function rejectForbidden(Request $request, FormInterface $form, User|CompanyEntity $record): void
    {
        $fields = $this->values->definitions($record);
        $writable = $this->writable($record, $fields);
        $name = $form->getName();
        $payload = $request->request->all()[$name] ?? [];
        $files = $request->files->all()[$name] ?? [];
        $profile = [];
        if (\is_array($payload) && isset($payload['profile']) && \is_array($payload['profile'])) {
            $profile = $payload['profile'];
        }
        if (\is_array($files) && isset($files['profile']) && \is_array($files['profile'])) {
            $profile = array_replace_recursive($profile, $files['profile']);
        }
        foreach ($profile as $set => $setData) {
            if ('_token' === $set) {
                continue;
            }
            if (!\is_string($set) || !\is_array($setData)) {
                throw new AccessDeniedException();
            }
            foreach ($setData as $code => $value) {
                unset($value);
                if (!\is_string($code)) {
                    throw new AccessDeniedException();
                }
                $key = $set.'.'.$code;
                if (!isset($fields[$key]) || !\in_array($key, $writable, true)) {
                    throw new AccessDeniedException();
                }
            }
        }
    }

    /**
     * @param array<string, \ProfileBuilder\FieldDefinition> $fields
     * @return list<string>
     */
    public function writable(User|CompanyEntity $record, array $fields): array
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

    /**
     * @return array{0: array<string, \ProfileBuilder\FieldDefinition>, 1: list<string>, 2: array<string, array<string, mixed>>, 3: array<string, mixed>}
     */
    private function prepare(User|CompanyEntity $record, string $locale): array
    {
        $fields = $this->values->definitions($record);
        $writable = $this->writable($record, $fields);
        $data = [];
        $photos = [];
        $search = [];
        $target = ProfileTarget::forRecord($record)->value;
        $id = $record->id;
        foreach ($fields as $key => $field) {
            [$set, $code] = explode('.', $key, 2);
            if ('image' === $field->type) {
                if (null !== $id && is_string($this->values->get($record, $key))) {
                    $photos[$key] = $this->urls->generate('profile_photo', ['target' => $target, 'id' => $id, 'field' => $key]);
                }
                continue;
            }
            $data[$set][$code] = $this->values->get($record, $key);
            if ('region' === $field->type) {
                $search[$key] = null === $id
                    ? $this->urls->generate('profile_regions_new', ['target' => $target, 'field' => $key])
                    : $this->urls->generate('profile_regions', ['target' => $target, 'id' => $id, 'field' => $key]);
            }
        }

        return [$fields, $writable, $data, [
            'image_constraints' => [ProfilePhotos::constraint()],
            'photo_urls' => $photos,
            'search_urls' => $search,
        ]];
    }

    /** @param array<string, mixed> $changes */
    private function assertNpwp(User|CompanyEntity $record, array $changes): void
    {
        if (!$record instanceof CompanyEntity || !array_key_exists('company.npwp', $changes)) {
            return;
        }
        $value = $changes['company.npwp'];
        if (null !== $value && !is_string($value)) {
            throw new \InvalidArgumentException('Invalid company NPWP.');
        }
        $number = CompanyEntity::normalizeNpwp($value);
        if (null === $number) {
            return;
        }
        $existing = $this->em->getRepository(CompanyEntity::class)->findOneBy(['npwp' => $number]);
        if ($existing instanceof CompanyEntity && $existing->id !== $record->id) {
            throw new \InvalidArgumentException('company.npwp · '.$this->translator->trans('This NPWP is already in use.', domain: 'validators'));
        }
    }

    private function fieldMessage(\InvalidArgumentException $error): string
    {
        $message = $error->getMessage();
        if (str_starts_with($message, 'company.npwp · ')) {
            return substr($message, strlen('company.npwp · '));
        }

        return $this->translator->trans('Invalid NPWP.', domain: 'validators');
    }
}
