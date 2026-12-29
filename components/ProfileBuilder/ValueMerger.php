<?php

namespace ProfileBuilder;

use InvalidArgumentException;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class ValueMerger
{
    public function __construct(private ValidatorInterface $validator, private RegionCatalog $regions)
    {
    }

    /**
     * @param array<string, FieldDefinition> $writable Active fields indexed by set.field
     * @param array<string, array<string, mixed>> $stored
     * @param array<string, mixed> $changes
     * @return array<string, array<string, mixed>>
     */
    public function merge(array $writable, array $stored, #[\SensitiveParameter] array $changes): array
    {
        foreach ($changes as $key => $value) {
            $field = $writable[$key] ?? null;
            if (!$field || !$field->active || $field->key !== $key) {
                throw new InvalidArgumentException('Unknown or unavailable profile field.');
            }
            [$set] = explode('.', $key);
            $code = $field->code;
            if (null === $value || ([] === $value && ($field->settings['multiple'] ?? false))) {
                if ($field->required) {
                    throw new InvalidArgumentException('This field is required.');
                }
                unset($stored[$set][$code]);
                if ([] === ($stored[$set] ?? null)) {
                    unset($stored[$set]);
                }
                continue;
            }

            $settings = $field->settings;
            $valid = match ($field->type) {
                'boolean' => is_bool($value),
                'integer' => is_int($value),
                'date' => is_string($value) && '' !== $value && 0 === count($this->validator->validate($value, new Assert\Date())),
                'region' => $this->validRegion($value, $stored[$set][$code] ?? null),
                'choice' => true,
                'image' => is_string($value) && '' !== $value,
                'text', 'tel', 'email', 'url' => is_string($value) && mb_check_encoding($value, 'UTF-8')
                    && '' !== trim($value) && mb_strlen($value) <= ($settings['max_length'] ?? PHP_INT_MAX)
                    && match ($field->type) {
                        'email' => 0 === count($this->validator->validate($value, new Assert\Email())),
                        'url' => 0 === count($this->validator->validate($value, new Assert\Url(protocols: ['http', 'https']))),
                        default => true,
                    },
                default => false,
            };
            if (!$valid || (isset($settings['min']) && $value < $settings['min'])
                || (isset($settings['max']) && $value > $settings['max'])) {
                throw new InvalidArgumentException('Invalid profile value.');
            }
            $stored[$set][$code] = 'choice' === $field->type
                ? self::choice($field, $value, $stored[$set][$code] ?? null)
                : $value;
        }

        return $stored;
    }

    /** @return string|list<string> */
    private static function choice(FieldDefinition $field, mixed $value, mixed $previous): string|array
    {
        $multiple = $field->settings['multiple'] ?? false;
        $codes = $multiple ? $value : [$value];
        if (!is_array($codes) || !array_is_list($codes) || count($codes) > ($field->settings['max_choices'] ?? PHP_INT_MAX)) {
            throw new InvalidArgumentException('Invalid selection.');
        }

        $options = $field->settings['options'] ?? [];
        $selected = [];
        foreach ($codes as $code) {
            if (!is_string($code) || !isset($options[$code]) || isset($selected[$code])
                || (!$options[$code]['active'] && !in_array($code, (array) $previous, true))) {
                throw new InvalidArgumentException('Invalid choice.');
            }
            $selected[$code] = true;
        }

        $ordered = array_keys(array_intersect_key($options, $selected));

        return $multiple ? $ordered : $ordered[0];
    }

    private function validRegion(mixed $value, mixed $previous): bool
    {
        if (!is_array($value) || 3 !== count($value) || !isset($value['country_code'])
            || !array_key_exists('state_id', $value) || !array_key_exists('city_id', $value)) {
            return false;
        }
        ['country_code' => $country, 'state_id' => $state, 'city_id' => $city] = $value;
        $shaped = is_string($country) && preg_match('/^[A-Z]{2}$/D', $country)
            && (null === $state || (is_int($state) && $state > 0))
            && (null === $city || (is_int($city) && $city > 0));
        if (!$shaped) {
            return false;
        }
        if ($this->regions->isActive($country, $state, $city)) {
            return true;
        }

        return $value === $previous;
    }
}
