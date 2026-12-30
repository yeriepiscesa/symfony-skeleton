<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Form\NewPasswordType;
use App\Service\ProfileFormFactory;
use App\Service\ProfileValues;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use ProfileBuilder\Form\ProfileForms;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AdminRoute(path: '/profile', name: 'profile', options: ['methods' => ['GET', 'POST']])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly ProfileFormFactory $profileFormFactory,
        private readonly ProfileForms $profileForms,
        private readonly ProfileValues $values,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(#[CurrentUser] User $user, Request $request, EntityManagerInterface $em): Response
    {
        $originalHash = $user->getPassword();
        $builder = $this->createFormBuilder($user)
            ->add('firstName', TextType::class, ['label' => 'First name'])
            ->add('lastName', TextType::class, ['label' => 'Last name', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'Email'])
            ->add('currentPassword', PasswordType::class, [
                'mapped' => false, 'label' => 'Current password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new NotBlank(), new UserPassword()],
            ])
            ->add('newPassword', NewPasswordType::class, [
                'required' => false,
                'constraints' => NewPasswordType::constraints(false),
                'help' => 'Leave blank to keep the current password.',
            ]);
        $this->profileFormFactory->attach($builder, $user, $request->getLocale());
        $form = $builder->getForm()->handleRequest($request);

        if ($form->isSubmitted()) {
            try {
                $this->profileFormFactory->rejectForbidden($request, $form, $user);
            } catch (AccessDeniedException) {
                $form->addError(new FormError($this->translator->trans('This field cannot be changed.')));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $updatedHash = $user->getPassword();
            $connection = $em->getConnection();
            $connection->beginTransaction();
            try {
                if ($form->has('profile')) {
                    $fields = $this->values->definitions($user);
                    $changes = $this->profileForms->patch($form->get('profile'), $fields, $this->profileFormFactory->writable($user, $fields));
                    if ($changes) {
                        $password = $form->get('currentPassword')->getData();
                        if (!\is_string($password)) {
                            throw new AccessDeniedException();
                        }
                        if ($updatedHash !== $originalHash) {
                            $user->setPassword($originalHash);
                        }
                        $this->values->patch($user, $changes, $password);
                        if ($updatedHash !== $originalHash) {
                            $user->setPassword($updatedHash);
                        }
                    }
                }
                $em->flush();
                $connection->commit();
            } catch (AccessDeniedException) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                $em->refresh($user);
                $form->addError(new FormError($this->translator->trans('This field cannot be changed.')));

                return $this->render('admin/profile.html.twig', ['form' => $form]);
            } catch (\InvalidArgumentException $error) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                $em->refresh($user);
                $form->addError(new FormError($error->getMessage()));

                return $this->render('admin/profile.html.twig', ['form' => $form]);
            } catch (\Throwable $error) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                throw $error;
            }
            $this->addFlash('success', 'Profile updated.');

            return $this->redirectToRoute('admin_profile');
        }

        return $this->render('admin/profile.html.twig', ['form' => $form]);
    }
}
