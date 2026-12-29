<?php

namespace ProfileBuilder\Form;

use ProfileBuilder\FieldDefinition;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ProfileForms
{
    public function __construct(private FormFactoryInterface $factory)
    {
    }

    /**
     * @param array<string, FieldDefinition> $fields
     * @param array<string, array<string, mixed>> $values
     * @param list<string>|null $writable
     * @param array<string, mixed> $options
     */
    public function create(array $fields, array $values, string $locale, ?array $writable = null, array $options = []): FormInterface
    {
        return $this->factory->create(ProfileType::class, $this->data($fields, $values), $options + [
            'fields' => $fields,
            'values' => $values,
            'writable' => $writable,
            'locale' => $locale,
        ]);
    }

    /**
     * @param array<string, FieldDefinition> $fields
     * @param array<string, array<string, mixed>> $values
     * @return array<string, array<string, mixed>>
     */
    public function data(array $fields, array $values): array
    {
        $data = [];
        foreach ($fields as $field) {
            if (!$field->active || 'image' === $field->type) {
                continue;
            }
            [$set, $code] = explode('.', $field->key, 2);
            $current = $values[$set][$code] ?? null;
            if (null === $current && ($field->settings['multiple'] ?? false)) {
                $current = [];
            }
            if ('boolean' === $field->type && is_bool($current)) {
                $current = $current ? 1 : 0;
            }
            $data[$set][$code] = $current;
        }

        return $data;
    }

    /**
     * @param array<string, FieldDefinition> $fields
     * @param list<string>|null $writable
     * @return array<string, mixed>
     */
    public function patch(FormInterface $form, array $fields, ?array $writable = null): array
    {
        $data = $form->getData();
        $changes = [];
        foreach ($fields as $key => $field) {
            if (!$field->active || (null !== $writable && !in_array($key, $writable, true))) {
                continue;
            }
            [$set, $code] = explode('.', $key, 2);
            if ('image' === $field->type) {
                $image = $form->get($set)->get($code);
                $file = $image->get('file')->getData();
                if ($file instanceof UploadedFile) {
                    $changes[$key] = $file;
                } elseif (true === $image->get('remove')->getData()) {
                    $changes[$key] = null;
                }
                continue;
            }
            $setData = is_array($data) ? ($data[$set] ?? null) : null;
            $value = is_array($setData) ? ($setData[$code] ?? null) : null;
            if ('' === $value) {
                $value = null;
            }
            if ('boolean' === $field->type && (0 === $value || 1 === $value || '0' === $value || '1' === $value)) {
                $value = (bool) (int) $value;
            }
            $changes[$key] = $value;
        }

        return $changes;
    }
}
