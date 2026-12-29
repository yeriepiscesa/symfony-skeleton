<?php

namespace ProfileBuilder\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ImageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => $options['label'],
                'help' => $options['help'],
                'required' => false,
                'mapped' => false,
                'disabled' => $options['disabled'],
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp'],
                'constraints' => $options['file_constraints'],
            ])
            ->add('remove', CheckboxType::class, [
                'label' => 'Remove current photo',
                'required' => false,
                'mapped' => false,
                'disabled' => $options['disabled'],
            ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            $file = $form->get('file')->getData();
            if ($file instanceof UploadedFile && true === $form->get('remove')->getData()) {
                $form->addError(new FormError('Upload and removal cannot be combined.'));
            }
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['photo_url'] = $options['photo_url'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'required' => false,
            'compound' => true,
            'file_constraints' => [],
            'photo_url' => null,
        ]);
        $resolver->setAllowedTypes('file_constraints', 'array');
        $resolver->setAllowedTypes('photo_url', ['null', 'string']);
    }

    public function getBlockPrefix(): string
    {
        return 'profile_image';
    }
}
