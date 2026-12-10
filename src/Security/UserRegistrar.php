<?php

declare(strict_types=1);

namespace App\Security;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte client à partir des données d'inscription validées.
 */
final class UserRegistrar
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * @throws EmailAlreadyUsedException si l'email est déjà pris (contrôle préalable ou contrainte unique en base)
     */
    public function register(RegistrationData $data): User
    {
        $email = User::normaliserEmail($data->email);

        if (null !== $this->users->findOneBy(['email' => $email])) {
            throw new EmailAlreadyUsedException();
        }

        $user = (new User($email))
            ->setFirstName(trim($data->firstName))
            ->setLastName(trim($data->lastName))
            ->setRoles([]);
        $user->setPassword($this->passwordHasher->hashPassword($user, $data->plainPassword));

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Course : un autre inscrit a pris l'email entre le contrôle et l'écriture.
            throw new EmailAlreadyUsedException();
        }

        return $user;
    }
}
