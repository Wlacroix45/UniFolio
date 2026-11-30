<?php

namespace App\Command;

use App\Entity\Departement;
use App\Exception\ImportErrorType;
use App\Exception\ImportException;
use App\Repository\DepartementRepository;
use App\Service\Orebut\OrebutSynchronizer;
use App\Service\Orebut\RapportSynchro;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:orebut:sync',
    description: "Synchronise le référentiel d'un département depuis l'API OréBUT."
)]
class OrebutSyncCommand extends Command
{
    use DetailsRapportSynchroTrait;

    public function __construct(
        private readonly OrebutSynchronizer $synchronizer,
        private readonly DepartementRepository $departementRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('departement', InputArgument::REQUIRED, 'Sigle OréBUT (ex. MMI), ou ID / libellé d\'un département existant')
            ->addArgument('annee', InputArgument::REQUIRED, 'Année du programme national (ex. 2021)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $annee = (string) $input->getArgument('annee');
        if (1 !== preg_match('/^\d{4}$/', $annee)) {
            $io->error(sprintf('Année invalide : %s', $annee));

            return Command::INVALID;
        }

        try {
            $sigle = $this->resoudreSigle(trim((string) $input->getArgument('departement')));
            $rapport = $this->synchronizer->synchroniser(
                $sigle,
                (int) $annee,
                $io->progressStart(...),
                fn () => $io->progressAdvance(),
            );
        } catch (ImportException $e) {
            $io->newLine();
            $io->error(sprintf('[%s] %s', $e->getType()->value, $e->getMessage()));
            if ($output->isVerbose() && null !== $e->getPrevious()) {
                $io->writeln($e->getPrevious()->getMessage());
            }

            return Command::FAILURE;
        }
        $io->progressFinish();

        $this->afficherRapport($io, $rapport);
        $io->success($rapport->estVide() ? 'Référentiel déjà à jour.' : 'Référentiel synchronisé.');

        return Command::SUCCESS;
    }

    private function resoudreSigle(string $valeur): string
    {
        if (ctype_digit($valeur)) {
            $departement = $this->departementRepository->find((int) $valeur);
            if (null === $departement) {
                throw new ImportException(ImportErrorType::DonneesInvalides, sprintf('Département introuvable : %s', $valeur));
            }

            return $this->sigle($departement);
        }

        $departement = $this->departementRepository->findOneBy(['sigle' => $valeur]);
        if (null !== $departement) {
            return $this->sigle($departement);
        }

        $departements = $this->departementRepository->findBy(['libelle' => $valeur]);
        if (count($departements) > 1) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Plusieurs départements correspondent à « %s », utilisez l\'ID.', $valeur)
            );
        }

        return [] === $departements ? $valeur : $this->sigle($departements[0]);
    }

    private function sigle(Departement $departement): string
    {
        $sigle = trim((string) $departement->getSigle());
        if ('' === $sigle) {
            throw new ImportException(
                ImportErrorType::DonneesInvalides,
                sprintf('Le département « %s » n\'a pas de sigle OréBUT.', $departement->getLibelle())
            );
        }

        return $sigle;
    }

    private function afficherRapport(SymfonyStyle $io, RapportSynchro $rapport): void
    {
        if (null !== $rapport->departementCree) {
            $io->note(sprintf('Département créé : %s', $rapport->departementCree));
        }

        $io->table(['Rapport', 'Total'], [
            ['Ajoutés', count($rapport->ajoutes)],
            ['Modifiés', count($rapport->modifies)],
            ['Supprimés dans OréBUT', count($rapport->supprimes)],
            ['Restaurés', count($rapport->restaures)],
            ['Valeurs locales remplacées', count($rapport->valeursLocalesRemplacees)],
            ['Liens ajoutés', count($rapport->liensAjoutes)],
            ['Liens retirés', count($rapport->liensRetires)],
            ['Liens ignorés', count($rapport->liensIgnores)],
        ]);

        $this->afficherDetails($io, $rapport);
    }
}
