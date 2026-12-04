<?php

namespace App\Command;

use App\Entity\Users;
use App\Repository\UsersRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Crée un compte administrateur (ROLE_ADMIN), sans lien avec un enseignant ou un étudiant.'
)]
class CreateAdminCommand extends Command
{
    private const LONGUEUR_MIN = 12;
    private const VARIABLE_MOT_DE_PASSE = 'ADMIN_PASSWORD';

    public function __construct(
        private readonly UsersRepository $usersRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'Identifiant de connexion')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Adresse mail du compte')
            ->setHelp(sprintf(
                "Le mot de passe est demandé de façon masquée (%d caractères minimum).\n"
                . "Il n'est jamais passé en argument, pour ne pas finir dans l'historique du shell.\n\n"
                . "Avec Docker : <info>docker compose exec app php bin/console app:create-admin admin</info>",
                self::LONGUEUR_MIN
            ));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $username = trim((string) $input->getArgument('username'));
        if ('' === $username) {
            $io->error('Identifiant vide.');

            return Command::INVALID;
        }

        $email = $input->getOption('email');
        if (null !== $email && false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error(sprintf('Adresse mail invalide : %s', $email));

            return Command::INVALID;
        }

        if (null !== $this->usersRepository->findOneBy(['username' => $username])) {
            $io->error(sprintf('Le compte « %s » existe déjà.', $username));

            return Command::FAILURE;
        }

        $password = $input->isInteractive()
            ? $this->demanderMotDePasse($io)
            : (string) getenv(self::VARIABLE_MOT_DE_PASSE);
        if (null === $password) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }
        if (mb_strlen($password) < self::LONGUEUR_MIN) {
            $io->error(sprintf('Mot de passe trop court (%d caractères minimum).', self::LONGUEUR_MIN));

            return Command::FAILURE;
        }

        $user = (new Users())
            ->setUsername($username)
            ->setEmail($email)
            ->setRoles(['ROLE_ADMIN'])
            ->setIsVerified(true);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->usersRepository->save($user, true);

        $io->success(sprintf('Administrateur « %s » créé.', $username));

        return Command::SUCCESS;
    }

    /**
     * @return string|null null si la confirmation diffère
     */
    private function demanderMotDePasse(SymfonyStyle $io): ?string
    {
        $password = (string) $io->askHidden('Mot de passe', function (?string $valeur): string {
            if (mb_strlen((string) $valeur) < self::LONGUEUR_MIN) {
                throw new \RuntimeException(sprintf('%d caractères minimum.', self::LONGUEUR_MIN));
            }

            return (string) $valeur;
        });

        return $password === $io->askHidden('Confirmation') ? $password : null;
    }
}
