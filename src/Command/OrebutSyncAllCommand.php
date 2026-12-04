<?php

namespace App\Command;

use App\Exception\ImportException;
use App\Service\Orebut\OrebutSynchronizer;
use App\Service\Orebut\ReferentielProvider;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:orebut:sync-all',
    description: 'Synchronise le référentiel de tous les départements OréBUT.'
)]
class OrebutSyncAllCommand extends Command
{
    use DetailsRapportSynchroTrait;

    public function __construct(
        private readonly OrebutSynchronizer $synchronizer,
        private readonly ReferentielProvider $provider,
        private readonly ManagerRegistry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('annees', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Année(s) du programme national (ex. 2021 2027)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $annees = array_values(array_unique($input->getArgument('annees')));
        foreach ($annees as $annee) {
            if (1 !== preg_match('/^\d{4}$/', $annee)) {
                $io->error(sprintf('Année invalide : %s', $annee));

                return Command::INVALID;
            }
        }

        $lignes = [];
        $rapports = [];
        $erreurs = [];
        foreach ($annees as $annee) {
            try {
                $sigles = $this->provider->sigles((int) $annee);
            } catch (ImportException $e) {
                $erreurs[] = $this->erreur(sprintf('PN %s', $annee), $e);
                continue;
            }

            $io->section(sprintf('PN %s', $annee));
            foreach ($io->progressIterate($sigles) as $sigle) {
                $titre = sprintf('%s %s', $sigle, $annee);
                try {
                    $rapport = $this->synchronizer->synchroniser($sigle, (int) $annee);
                    $rapports[$titre] = $rapport;
                    $lignes[] = [
                        $titre,
                        null === $rapport->departementCree ? 'non' : 'oui',
                        count($rapport->ajoutes),
                        count($rapport->modifies),
                        count($rapport->supprimes),
                        count($rapport->restaures),
                        count($rapport->valeursLocalesRemplacees),
                        count($rapport->liensAjoutes),
                        count($rapport->liensRetires),
                        count($rapport->liensIgnores),
                    ];
                } catch (ImportException $e) {
                    $erreurs[] = $this->erreur($titre, $e);
                } finally {
                    $this->registry->resetManager();
                }
            }
        }

        if ([] !== $lignes) {
            $io->table(
                ['Référentiel', 'Dép. créé', 'Ajoutés', 'Modifiés', 'Supprimés', 'Restaurés', 'Val. remplacées', 'Liens +', 'Liens -', 'Liens ignorés'],
                $lignes
            );
        }
        foreach ($rapports as $titre => $rapport) {
            if ($io->isVerbose() || $rapport->aDetailler()) {
                $io->title($titre);
                $this->afficherDetails($io, $rapport);
            }
        }

        if ([] !== $erreurs) {
            $io->error($erreurs);
            $io->warning(sprintf('%d référentiel(s) synchronisé(s), %d erreur(s).', count($lignes), count($erreurs)));

            return Command::FAILURE;
        }

        $io->success(sprintf('%d référentiel(s) synchronisé(s).', count($lignes)));

        return Command::SUCCESS;
    }

    private function erreur(string $titre, ImportException $e): string
    {
        return sprintf('%s : [%s] %s', $titre, $e->getType()->value, $e->getMessage());
    }
}
