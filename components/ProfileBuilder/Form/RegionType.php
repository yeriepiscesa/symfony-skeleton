<?php

namespace ProfileBuilder\Form;

use ProfileBuilder\RegionCatalog;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class RegionType extends AbstractType
{
    public const CREDIT = 'Data by Countries States Cities Database';
    public const REPOSITORY = 'https://github.com/dr5hn/countries-states-cities-database';
    public const LICENSE = 'https://opendatacommons.org/licenses/odbl/1-0/';
    public const LICENSE_NAME = 'ODbL 1.0';

    public function __construct(private readonly RegionCatalog $regions)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $locale = $options['locale'];
        $disabled = $options['disabled'];
        if (!is_string($locale) || !is_bool($disabled)) {
            throw new \InvalidArgumentException('Invalid region form options.');
        }
        $previous = self::shape($options['previous']);
        $this->addChoices($builder, $locale, $previous, $previous['country_code'] ?? null, $previous['state_id'] ?? null, $disabled);

        $refresh = function (FormEvent $event) use ($locale, $previous, $disabled): void {
            $submitted = self::submitted($event->getData());
            if (null !== $previous && null !== $submitted && $submitted !== $previous) {
                if (($submitted['country_code'] ?? null) !== $previous['country_code']) {
                    $submitted['state_id'] = null;
                    $submitted['city_id'] = null;
                } elseif (($submitted['state_id'] ?? null) !== $previous['state_id']) {
                    $submitted['city_id'] = null;
                }
            }
            $event->setData($submitted);
            $this->addChoices(
                $event->getForm(),
                $locale,
                $previous,
                $submitted['country_code'] ?? null,
                $submitted['state_id'] ?? null,
                $disabled,
                $submitted['city_id'] ?? null,
            );
        };
        $builder->addEventListener(FormEvents::PRE_SET_DATA, $refresh);
        $builder->addEventListener(FormEvents::PRE_SUBMIT, $refresh);
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event): void {
            $event->setData(self::shape($event->getData()));
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['region_credit'] = self::CREDIT;
        $view->vars['region_repository'] = self::REPOSITORY;
        $view->vars['region_license'] = self::LICENSE;
        $view->vars['region_license_name'] = self::LICENSE_NAME;
        $view->vars['region_search_url'] = $options['search_url'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('locale');
        $resolver->setDefaults([
            'previous' => null,
            'search_url' => null,
            'required' => false,
            'constraints' => [new Assert\Callback($this->validate(...))],
        ]);
        $resolver->setAllowedTypes('locale', 'string');
        $resolver->setAllowedTypes('previous', ['null', 'array']);
        $resolver->setAllowedTypes('search_url', ['null', 'string']);
    }

    public function getBlockPrefix(): string
    {
        return 'profile_region';
    }

    public function validate(mixed $value, ExecutionContextInterface $context): void
    {
        if (null === $value) {
            $form = $context->getObject();
            if ($form instanceof FormInterface && $form->getConfig()->getRequired()) {
                $context->buildViolation('This field is required.')->addViolation();
            }

            return;
        }
        $shaped = self::shape($value);
        if (null === $shaped) {
            $context->buildViolation('Invalid region.')->addViolation();

            return;
        }
        $form = $context->getObject();
        $previous = $form instanceof FormInterface ? self::shape($form->getConfig()->getOption('previous')) : null;
        if ($this->regions->isActive($shaped['country_code'], $shaped['state_id'], $shaped['city_id']) || $shaped === $previous) {
            return;
        }
        $context->buildViolation('Invalid region.')->addViolation();
    }

    /**
     * @param array{country_code: string, state_id: ?int, city_id: ?int}|null $previous
     */
    private function addChoices(
        FormBuilderInterface|FormInterface $form,
        string $locale,
        ?array $previous,
        ?string $country,
        ?int $state,
        bool $disabled,
        ?int $city = null,
    ): void {
        $countries = $this->labeled($this->regions->countries($locale));
        if (null !== $previous) {
            $label = $this->regions->label($previous['country_code'], null, null, $locale);
            if (null !== $label) {
                $countries[$label] = $previous['country_code'];
            }
        }
        $states = [];
        if (null !== $country) {
            $states = $this->labeled($this->regions->states($country, $locale));
            if (null !== $previous && $previous['country_code'] === $country && null !== $previous['state_id']) {
                $label = $this->regions->label($country, $previous['state_id'], null, $locale) ?? (string) $previous['state_id'];
                $states[$label] = $previous['state_id'];
            }
        }
        $cities = [];
        $cityId = $city ?? $previous['city_id'] ?? null;
        $cityCountry = $country ?? $previous['country_code'] ?? null;
        $cityState = null !== $country ? $state : ($previous['state_id'] ?? null);
        if (null !== $cityCountry && null !== $cityId) {
            $path = ['country_code' => $cityCountry, 'state_id' => $cityState, 'city_id' => $cityId];
            $label = $this->regions->label($cityCountry, $cityState, $cityId, $locale);
            if (null !== $label && ($this->regions->isActive($cityCountry, $cityState, $cityId) || $path === $previous)) {
                $cities[$label] = $cityId;
            }
        }

        $this->replace($form, 'country_code', 'id' === $locale ? 'Negara' : 'Country', $countries, $disabled, $locale);
        $this->replace($form, 'state_id', 'id' === $locale ? 'Wilayah administratif' : 'Administrative region', $states, $disabled, $locale);
        $this->replace($form, 'city_id', 'id' === $locale ? 'Kota' : 'City', $cities, $disabled, $locale);
    }

    /**
     * @param array<array-key, string> $labels
     * @return array<string, int|string>
     */
    private function labeled(array $labels): array
    {
        $choices = [];
        foreach ($labels as $value => $label) {
            $choices[$label] = $value;
        }

        return $choices;
    }

    /** @param array<string, int|string> $choices */
    private function replace(FormBuilderInterface|FormInterface $form, string $name, string $label, array $choices, bool $disabled, string $locale): void
    {
        if ($form instanceof FormInterface && $form->has($name)) {
            $form->remove($name);
        }
        $form->add($name, ChoiceType::class, [
            'label' => $label,
            'choices' => $choices,
            'required' => false,
            'placeholder' => 'id' === $locale ? 'Pilih salah satu' : 'Select an option',
            'disabled' => $disabled,
            'translation_domain' => false,
        ]);
    }

    /** @return array{country_code: string, state_id: ?int, city_id: ?int}|null */
    public static function shape(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $country = $value['country_code'] ?? null;
        $state = self::id($value['state_id'] ?? null);
        $city = self::id($value['city_id'] ?? null);
        if (!is_string($country) || !preg_match('/^[A-Z]{2}$/D', $country) || false === $state || false === $city) {
            return null;
        }

        return ['country_code' => $country, 'state_id' => $state, 'city_id' => $city];
    }

    /** @return array{country_code: ?string, state_id: ?int, city_id: ?int}|null */
    private static function submitted(mixed $value): ?array
    {
        if (null === $value || [] === $value) {
            return null;
        }
        if (!is_array($value)) {
            return null;
        }
        $country = $value['country_code'] ?? null;
        $country = is_string($country) && '' !== $country ? $country : null;
        $state = self::id($value['state_id'] ?? null);
        $city = self::id($value['city_id'] ?? null);
        $state = false === $state ? null : $state;
        $city = false === $city ? null : $city;
        if (null === $country && null === $state && null === $city) {
            return null;
        }

        return ['country_code' => $country, 'state_id' => $state, 'city_id' => $city];
    }

    private static function id(mixed $value): int|false|null
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value)) {
            return (int) $value;
        }

        return false;
    }
}
