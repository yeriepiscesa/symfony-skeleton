<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

final class NewPasswordType extends AbstractType
{
    /** @return list<Constraint> */
    public static function constraints(bool $required): array
    {
        $constraints = [
            new Assert\Length(min: 12, normalizer: 'trim'),
            new Assert\Length(max: 72, countUnit: Assert\Length::COUNT_BYTES, maxMessage: 'Use at most 72 bytes.'),
        ];
        if ($required) {
            $constraints[] = new Assert\NotBlank(normalizer: 'trim');
        }

        return $constraints;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'mapped' => false,
            'options' => ['attr' => ['autocomplete' => 'new-password']],
            'first_options' => ['label' => 'New password', 'hash_property_path' => 'password'],
            'second_options' => ['label' => 'Confirm new password'],
            'invalid_message' => 'Passwords do not match.',
        ]);
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }
}
