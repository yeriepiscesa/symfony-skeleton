<?php

namespace App\Form;

use App\Entity\CompanyEntity;
use App\Entity\UserGroup;
use App\Entity\UserRole;
use App\Entity\UserRoleAssignment;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MembershipType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choice = [
            'placeholder' => 'Select an option',
            'choice_translation_domain' => false,
        ];
        $builder
            ->add('entity', EntityType::class, $choice + [
                'class' => CompanyEntity::class, 'label' => 'Company Entity', 'required' => false,
            ])
            ->add('group', EntityType::class, $choice + [
                'class' => UserGroup::class, 'label' => 'User Group', 'required' => false,
            ])
            ->add('role', EntityType::class, $choice + [
                'class' => UserRole::class, 'label' => 'User Role',
                'choice_label' => static fn (UserRole $role) => (string) $role.($role->superadmin ? ' — Superadmin' : ''),
            ])
            ->add('priority', IntegerType::class, [
                'label' => 'Priority', 'attr' => ['min' => 1],
            ])
            ->add('primary', CheckboxType::class, [
                'label' => 'Primary', 'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Active', 'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UserRoleAssignment::class]);
    }
}
