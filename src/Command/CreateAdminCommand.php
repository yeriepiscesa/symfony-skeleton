<?php

namespace App\Command;

use App\Entity\User;
use App\Entity\UserRole;
use App\Entity\UserRoleAssignment;
use App\Form\NewPasswordType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:create-admin', description: 'Create a superadmin account')]
final class CreateAdminCommand
{
    public function __invoke(SymfonyStyle $io, ValidatorInterface $validator, UserPasswordHasherInterface $hasher, EntityManagerInterface $em): int
    {
        $ask = static function (string $question) use ($io): ?string {
            $answer = $io->ask($question);

            return is_string($answer) ? $answer : null;
        };
        $user = new User();
        $user->username = $ask('Username');
        $user->email = $ask('Email');
        $user->firstName = $ask('First name');
        $user->lastName = $ask('Last name (optional)');
        $errors = $validator->validate($user);
        if (count($errors)) {
            foreach ($errors as $error) {
                $io->error($error->getPropertyPath().' — '.$error->getMessage());
            }

            return Command::FAILURE;
        }

        $password = $io->askHidden('Password (at least 12 characters, maximum 72 bytes)');
        if (!is_string($password)
            || count($validator->validate($password, NewPasswordType::constraints(true)))
            || $password !== $io->askHidden('Confirm password')) {
            $io->error('Invalid password or confirmation.');

            return Command::FAILURE;
        }

        $role = $em->getRepository(UserRole::class)->findOneBy(['superadmin' => true], ['id' => 'ASC']);
        if (!$role) {
            $role = new UserRole();
            $role->code = 'SUPERADMIN';
            $role->name = 'Superadmin';
            $role->superadmin = true;
            $em->persist($role);
        }

        $membership = new UserRoleAssignment();
        $membership->role = $role;
        $membership->primary = true;
        $user->assignRole($membership);
        $user->setPassword($hasher->hashPassword($user, $password));
        $em->persist($user);
        $em->flush();
        $io->success('Superadmin created.');

        return Command::SUCCESS;
    }
}
