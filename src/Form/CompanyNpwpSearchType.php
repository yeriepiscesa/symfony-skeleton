<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class CompanyNpwpSearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('npwp', TextType::class, [
            'label' => 'NPWP',
            'constraints' => [new Assert\NotBlank(message: 'Enter an NPWP.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_protection' => true,
            'csrf_token_id' => 'company_npwp_search',
            'method' => 'POST',
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'npwp_search';
    }
}
