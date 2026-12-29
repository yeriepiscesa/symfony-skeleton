<?php

namespace ProfileBuilder\Form;

use ProfileBuilder\FieldDefinition;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, FieldDefinition> $fields */
        $fields = $options['fields'];
        $locale = $options['locale'];
        if (!is_string($locale)) {
            throw new \InvalidArgumentException('Invalid profile form locale.');
        }
        /** @var array<string, array<string, mixed>> $values */
        $values = $options['values'];
        /** @var list<string>|null $writable */
        $writable = $options['writable'];
        $sets = [];
        foreach ($fields as $field) {
            if (!$field->active) {
                continue;
            }
            [$set] = explode('.', $field->key, 2);
            $sets[$set][$field->code] = $field;
        }
        foreach ($sets as $set => $setFields) {
            $builder->add($set, FormType::class, ['label' => false, 'required' => false]);
            $child = $builder->get($set);
            foreach ($setFields as $field) {
                $disabled = null !== $writable && !in_array($field->key, $writable, true);
                $this->addField($child, $field, $locale, $values[$set][$field->code] ?? null, $disabled, $options);
            }
        }

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use ($fields): void {
            $data = $event->getData();
            if (!is_array($data)) {
                return;
            }
            foreach ($fields as $field) {
                [$set, $code] = explode('.', $field->key, 2);
                if (!isset($data[$set]) || !is_array($data[$set]) || 'image' === $field->type) {
                    continue;
                }
                if ('date' !== $field->type && '' === ($data[$set][$code] ?? null)) {
                    $data[$set][$code] = null;
                }
            }
            $event->setData($data);
        });
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use ($fields): void {
            $data = $event->getData();
            if (!is_array($data)) {
                return;
            }
            foreach ($fields as $field) {
                [$set, $code] = explode('.', $field->key, 2);
                if (!isset($data[$set]) || !is_array($data[$set]) || 'image' === $field->type) {
                    continue;
                }
                $value = $data[$set][$code] ?? null;
                if ('' === $value) {
                    $data[$set][$code] = null;
                }
            }
            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['fields', 'locale']);
        $resolver->setDefaults([
            'values' => [],
            'writable' => null,
            'image_constraints' => [],
            'photo_urls' => [],
            'search_urls' => [],
        ]);
        $resolver->setAllowedTypes('fields', 'array');
        $resolver->setAllowedTypes('locale', 'string');
        $resolver->setAllowedTypes('values', 'array');
        $resolver->setAllowedTypes('writable', ['null', 'array']);
        $resolver->setAllowedTypes('image_constraints', 'array');
        $resolver->setAllowedTypes('photo_urls', 'array');
        $resolver->setAllowedTypes('search_urls', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'profile';
    }

    /** @param array<string, mixed> $options */
    private function addField(FormBuilderInterface $builder, FieldDefinition $field, string $locale, mixed $current, bool $disabled, array $options): void
    {
        $common = [
            'label' => $field->label->forLocale($locale),
            'help' => '' !== $field->help->forLocale($locale) ? $field->help->forLocale($locale) : null,
            'required' => $field->required && !$disabled,
            'disabled' => $disabled,
            'mapped' => 'image' !== $field->type,
            'translation_domain' => false,
        ];
        $settings = $field->settings;
        $required = $field->required && !$disabled ? [new Assert\NotBlank()] : [];
        $maxLength = $settings['max_length'] ?? null;
        $length = is_int($maxLength) && $maxLength > 0 ? [new Assert\Length(max: $maxLength)] : [];
        $min = $settings['min'] ?? null;
        $max = $settings['max'] ?? null;
        $range = [];
        if ('integer' === $field->type && (is_int($min) || is_int($max))) {
            $range[] = new Assert\Range(min: is_int($min) ? $min : null, max: is_int($max) ? $max : null);
        }
        $maxChoices = $settings['max_choices'] ?? null;
        $photoUrls = $options['photo_urls'];
        $searchUrls = $options['search_urls'];
        $photoUrl = is_array($photoUrls) && isset($photoUrls[$field->key]) && is_string($photoUrls[$field->key]) ? $photoUrls[$field->key] : null;
        $searchUrl = is_array($searchUrls) && isset($searchUrls[$field->key]) && is_string($searchUrls[$field->key]) ? $searchUrls[$field->key] : null;

        match ($field->type) {
            'text' => $builder->add($field->code, 'textarea' === $field->widget ? TextareaType::class : TextType::class, $common + [
                'attr' => 'textarea' === $field->widget ? ['rows' => is_int($settings['rows'] ?? null) ? $settings['rows'] : 4] : [],
                'constraints' => [...$required, ...$length],
            ]),
            'email' => $builder->add($field->code, EmailType::class, $common + [
                'constraints' => [...$required, new Assert\Email(), ...$length],
            ]),
            'url' => $builder->add($field->code, UrlType::class, $common + [
                'default_protocol' => null,
                'constraints' => [...$required, new Assert\Url(protocols: ['http', 'https']), ...$length],
            ]),
            'tel' => $builder->add($field->code, TelType::class, $common + [
                'constraints' => [...$required, ...$length],
            ]),
            'integer' => $builder->add($field->code, IntegerType::class, $common + [
                'constraints' => [
                    ...($field->required && !$disabled ? [new Assert\NotNull()] : []),
                    ...$range,
                ],
            ]),
            'date' => $builder->add($field->code, DateType::class, $common + [
                'widget' => 'single_text',
                'input' => 'string',
                'format' => DateType::HTML5_FORMAT,
                'constraints' => [
                    ...($field->required && !$disabled ? [new Assert\NotBlank()] : []),
                    new Assert\Date(),
                    new Assert\Callback(static function (mixed $value, \Symfony\Component\Validator\Context\ExecutionContextInterface $context) use ($min, $max): void {
                        if (null === $value || '' === $value || !is_string($value)) {
                            return;
                        }
                        if (is_string($min) && $value < $min) {
                            $context->buildViolation('This value should be {{ limit }} or more.')->setParameter('{{ limit }}', $min)->addViolation();
                        }
                        if (is_string($max) && $value > $max) {
                            $context->buildViolation('This value should be {{ limit }} or less.')->setParameter('{{ limit }}', $max)->addViolation();
                        }
                    }),
                ],
            ]),
            'boolean' => $builder->add($field->code, ChoiceType::class, $common + [
                'choices' => [('id' === $locale ? 'Ya' : 'Yes') => 1, ('id' === $locale ? 'Tidak' : 'No') => 0],
                'expanded' => true,
                'placeholder' => false,
                'constraints' => $field->required && !$disabled ? [new Assert\NotNull()] : [],
            ]),
            'choice' => $builder->add($field->code, ChoiceType::class, $common + [
                'choices' => $this->choices($field, $locale, $current),
                'expanded' => in_array($field->widget, ['radio', 'checkboxes'], true),
                'multiple' => $settings['multiple'] ?? false,
                'placeholder' => ($settings['multiple'] ?? false) ? null : ('id' === $locale ? 'Pilih salah satu' : 'Select an option'),
                'constraints' => [
                    ...$required,
                    ...(is_int($maxChoices) && $maxChoices >= 0 ? [new Assert\Count(max: $maxChoices)] : []),
                ],
            ]),
            'image' => $builder->add($field->code, ImageType::class, $common + [
                'file_constraints' => is_array($options['image_constraints']) ? $options['image_constraints'] : [],
                'photo_url' => $photoUrl,
            ]),
            'region' => $builder->add($field->code, RegionType::class, $common + [
                'locale' => $locale,
                'previous' => is_array($current) ? $current : null,
                'search_url' => $searchUrl,
            ]),
            default => throw new \InvalidArgumentException('Unknown profile field type.'),
        };
    }

    /** @return array<string, string> */
    private function choices(FieldDefinition $field, string $locale, mixed $current): array
    {
        $selected = [];
        foreach ((array) $current as $value) {
            if (is_string($value) || is_int($value)) {
                $selected[] = (string) $value;
            }
        }
        $choices = [];
        foreach ($field->settings['options'] ?? [] as $code => $option) {
            if ($option['active'] || in_array($code, $selected, true)) {
                $label = $option['label']->forLocale($locale);
                $choices[isset($choices[$label]) ? $label.' ('.$code.')' : $label] = $code;
            }
        }

        return $choices;
    }
}
