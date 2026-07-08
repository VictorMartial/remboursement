<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-interlocuteur',
    description: 'Créer un utilisateur interlocuteur (chargé de confirmer les tickets)',
)]
class CreateInterlocuteurCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email de l\'interlocuteur')
            ->addArgument('password', InputArgument::REQUIRED, 'Mot de passe')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $input->getArgument('email');
        $password = $input->getArgument('password');

        // Vérifier si l'interlocuteur existe déjà
        $existingUser = $this->entityManager
            ->getRepository(User::class)
            ->findOneBy(['email' => $email]);

        if ($existingUser) {
            $io->error("Un utilisateur avec cet email existe déjà !");
            return Command::FAILURE;
        }

        // Créer l'interlocuteur
        $interlocuteur = new User();
        $interlocuteur->setEmail($email);
        $interlocuteur->setPassword(
            $this->passwordHasher->hashPassword($interlocuteur, $password)
        );
        $interlocuteur->setRoles(['ROLE_INTERLOCUTEUR', 'ROLE_USER']);

        $this->entityManager->persist($interlocuteur);
        $this->entityManager->flush();

        $io->success([
            "Interlocuteur créé avec succès !",
            "Email: $email",
            "Mot de passe: $password",
        ]);

        return Command::SUCCESS;
    }
}