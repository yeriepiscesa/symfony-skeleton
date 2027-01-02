<?php

namespace App\Controller\Admin;

use App\Service\ApplicationSettings;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[AdminRoute(path: '/settings', name: 'settings', options: ['methods' => ['GET', 'POST']])]
#[IsGranted('ROLE_SUPERADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class SettingsController extends AbstractController
{
    public function __invoke(Request $request, ApplicationSettings $settings): Response
    {
        $values = $settings->values();
        $numbers = array_keys(ApplicationSettings::NUMBERS);
        $dates = array_keys(ApplicationSettings::DATES);
        $form = $this->createFormBuilder($values)
            ->add('application_name', TextType::class, [
                'label' => 'Application name',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 80)],
            ])
            ->add('copyright', TextType::class, [
                'label' => 'Copyright info',
                'required' => false,
                'empty_data' => '',
                'help' => 'Shown on the sign-in page. Leave blank to hide it.',
                'constraints' => [new Assert\Length(max: 160)],
            ])
            ->add('flash_toast_autohide_seconds', IntegerType::class, [
                'label' => 'Flash message duration (seconds)',
                'help' => 'How long notification toasts stay visible before closing automatically. Enter 0 to keep them open until dismissed.',
                'attr' => ['min' => 0, 'max' => 300, 'inputmode' => 'numeric'],
                'constraints' => [new Assert\NotNull(), new Assert\Range(min: 0, max: 300)],
            ])
            ->add('flash_toast_position', ChoiceType::class, [
                'label' => 'Flash message position',
                'choices' => array_flip(ApplicationSettings::FLASH_TOAST_POSITIONS),
                'constraints' => [new Assert\NotBlank(), new Assert\Choice(choices: array_keys(ApplicationSettings::FLASH_TOAST_POSITIONS))],
            ])
            ->add('sidebar_width', TextType::class, [
                'label' => 'Sidebar width (px)',
                'required' => false,
                'empty_data' => '',
                'attr' => ['inputmode' => 'numeric'],
                'help' => 'Enter 200–400 px or leave blank to use the EasyAdmin default.',
                'constraints' => [new Assert\Regex(
                    pattern: ApplicationSettings::SIDEBAR_WIDTH_PATTERN,
                    message: 'Enter a whole number between 200 and 400.',
                )],
            ])
            ->add('logo', FileType::class, [
                'label' => 'Logo', 'required' => false, 'mapped' => false,
                'help' => 'PNG, JPEG or WebP. Maximum 1 MB and 2048 × 2048 pixels.',
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp'],
                'constraints' => [new Assert\Image(maxSize: '1M', maxWidth: 2048, maxHeight: 2048,
                    mimeTypes: ['image/png', 'image/jpeg', 'image/webp'])],
            ])
            ->add('remove_logo', CheckboxType::class, [
                'label' => 'Remove current logo', 'required' => false, 'mapped' => false,
            ])
            ->add('favicon', FileType::class, [
                'label' => 'Favicon', 'required' => false, 'mapped' => false,
                'help' => 'PNG, JPEG, WebP, SVG or ICO. Maximum 256 KB.',
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp,image/svg+xml,image/x-icon,.ico'],
                'constraints' => [new Assert\File(maxSize: '256k', mimeTypes: [
                    'image/png', 'image/jpeg', 'image/webp', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon',
                ])],
            ])
            ->add('remove_favicon', CheckboxType::class, [
                'label' => 'Remove current favicon', 'required' => false, 'mapped' => false,
            ])
            ->add('login_image', FileType::class, [
                'label' => 'Login image', 'required' => false, 'mapped' => false,
                'help' => 'PNG, JPEG or WebP. Maximum 4 MB and 4096 × 4096 pixels. Used as the background cover of the left side of the sign-in page.',
                'attr' => ['accept' => 'image/png,image/jpeg,image/webp'],
                'constraints' => [new Assert\Image(maxSize: '4M', maxWidth: 4096, maxHeight: 4096,
                    mimeTypes: ['image/png', 'image/jpeg', 'image/webp'])],
            ])
            ->add('remove_login_image', CheckboxType::class, [
                'label' => 'Remove current login image', 'required' => false, 'mapped' => false,
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'Time zone', 'constraints' => [new Assert\NotBlank(), new Assert\Timezone()],
            ])
            ->add('number_format', ChoiceType::class, [
                'label' => 'Default number format', 'choices' => array_combine($numbers, $numbers),
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('default_language', ChoiceType::class, [
                'label' => 'Default language', 'choices' => array_flip(ApplicationSettings::LANGUAGES),
                'help' => 'Applies until a user selects a language for their session.',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('date_format', ChoiceType::class, [
                'label' => 'Date format', 'choices' => array_combine($dates, $dates),
                'constraints' => [new Assert\NotBlank()],
            ])
            ->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $logo = $form->get('logo')->getData();
            $favicon = $form->get('favicon')->getData();
            $loginImage = $form->get('login_image')->getData();
            if (!is_array($data)
                || (null !== $logo && !$logo instanceof UploadedFile)
                || (null !== $favicon && !$favicon instanceof UploadedFile)
                || (null !== $loginImage && !$loginImage instanceof UploadedFile)) {
                throw new \UnexpectedValueException('Invalid application settings form data.');
            }

            $submitted = [];
            foreach ($data as $key => $value) {
                if ('copyright' === $key && null === $value) {
                    $value = '';
                }
                if (is_int($value)) {
                    $value = (string) $value;
                }
                if (!is_string($key) || !is_string($value)) {
                    throw new \UnexpectedValueException('Expected a string setting name and value.');
                }
                $submitted[$key] = $value;
            }

            $settings->save(
                $submitted,
                $logo,
                true === $form->get('remove_logo')->getData(),
                $favicon,
                true === $form->get('remove_favicon')->getData(),
                $loginImage,
                true === $form->get('remove_login_image')->getData(),
            );
            $this->addFlash('success', 'Application settings saved.');

            return $this->redirectToRoute('admin_settings');
        }

        return $this->render('admin/settings.html.twig', [
            'form' => $form,
            'logo' => $values['logo'],
            'favicon' => $values['favicon'],
            'login_image' => $values['login_image'],
        ]);
    }
}
