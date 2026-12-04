<?php

namespace App\Controller;

use App\Classes\DataUserSession;
use App\Entity\Departement;
use App\Entity\Evaluation;
use App\Entity\Portfolio;
use App\Entity\Users;
use App\Enum\EvaluationGrilleStatutEnum;
use App\Repository\EvaluationRepository;
use App\Repository\GrilleEvaluationRepository;
use App\Security\Voter\DepartementVoter;
use App\Service\EvaluationSnapshotService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class EvaluationGrilleController extends AbstractController
{
    public function __construct(
        private readonly DataUserSession $dataUserSession,
        private readonly EvaluationRepository $evaluationRepository,
        private readonly GrilleEvaluationRepository $grilleRepository,
        private readonly EvaluationSnapshotService $snapshotService,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Liste des évaluations d'un portfolio + choix d'une grille pour en démarrer une nouvelle.
     */
    #[Route('/enseignant/portfolio/{id}/evaluations', name: 'app_evaluation_portfolio_index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function portfolioIndex(Portfolio $portfolio): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $portfolio);

        $departement = $this->resolvePortfolioDepartement($portfolio);
        $grillesDisponibles = $departement !== null
            ? $this->grilleRepository->findVisibleForDepartement($departement)
            : [];

        return $this->render('evaluation/portfolio_index.html.twig', [
            'portfolio' => $portfolio,
            'evaluations' => $this->evaluationRepository->findByPortfolio($portfolio),
            'grillesDisponibles' => $grillesDisponibles,
            'peutEvaluer' => $this->isGranted(DepartementVoter::EVALUATE, $portfolio),
            'data_user' => $this->dataUserSession,
        ]);
    }

    /**
     * Démarre une nouvelle évaluation (en cours) sur un portfolio avec la grille choisie.
     */
    #[Route('/enseignant/portfolio/{id}/evaluer', name: 'app_evaluation_new', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function new(Request $request, Portfolio $portfolio): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $portfolio);

        if (!$this->isCsrfTokenValid('new_evaluation_' . $portfolio->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_evaluation_portfolio_index', ['id' => $portfolio->getId()]);
        }

        $grilleId = $request->request->getInt('grille_id');
        $grille = $this->grilleRepository->find($grilleId);
        if ($grille === null) {
            $this->addFlash('warning', 'Veuillez sélectionner une grille d\'évaluation valide.');

            return $this->redirectToRoute('app_evaluation_portfolio_index', ['id' => $portfolio->getId()]);
        }

        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $grille);

        $departement = $this->resolvePortfolioDepartement($portfolio);
        if ($departement === null) {
            $this->addFlash('danger', 'Impossible de déterminer le département de ce portfolio.');

            return $this->redirectToRoute('app_evaluation_portfolio_index', ['id' => $portfolio->getId()]);
        }

        $evaluation = new Evaluation();
        $evaluation->setPortfolio($portfolio);
        $evaluation->setEtudiant($portfolio->getEtudiant());
        $evaluation->setDepartement($departement);
        $evaluation->setGrilleEvaluation($grille);
        $evaluation->setStatut(EvaluationGrilleStatutEnum::EN_COURS);

        $user = $this->getUser();
        if ($user instanceof Users) {
            $evaluation->setEnseignant($user->getEnseignant());
        }

        $this->entityManager->persist($evaluation);
        $this->entityManager->flush();

        return $this->redirectToRoute('app_evaluation_edit', ['id' => $evaluation->getId()]);
    }

    /**
     * Remplissage en brouillon ou validation définitive d'une évaluation.
     */
    #[Route('/enseignant/evaluations/{id}/remplir', name: 'app_evaluation_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Evaluation $evaluation): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $evaluation);

        if ($evaluation->isValidee()) {
            $this->addFlash('info', 'Cette évaluation est déjà validée et ne peut plus être modifiée.');

            return $this->redirectToRoute('app_evaluation_show', ['id' => $evaluation->getId()]);
        }

        $grille = $evaluation->getGrilleEvaluation();
        if ($grille === null) {
            $this->addFlash('danger', 'La grille associée à cette évaluation n\'existe plus.');

            return $this->redirectToRoute('app_evaluation_show', ['id' => $evaluation->getId()]);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_evaluation_' . $evaluation->getId(), $request->request->getString('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_evaluation_edit', ['id' => $evaluation->getId()]);
            }

            // Extraction propre des réponses soumises par critère
            $rawReponses = $request->request->all('reponses');
            $niveauxValidesIds = [];
            foreach ($grille->getNiveaux() as $niveau) {
                if ($niveau->getId() !== null) {
                    $niveauxValidesIds[$niveau->getId()] = true;
                }
            }

            $reponsesPropres = [];
            foreach ($grille->getCriteres() as $critere) {
                $critereId = $critere->getId();
                if ($critereId === null) {
                    continue;
                }

                $entry = $rawReponses[$critereId] ?? $rawReponses[(string) $critereId] ?? [];
                $niveauId = isset($entry['niveauId']) && $entry['niveauId'] !== ''
                    ? (int) $entry['niveauId']
                    : null;

                if ($niveauId !== null && !isset($niveauxValidesIds[$niveauId])) {
                    $niveauId = null;
                }

                $commentaire = isset($entry['commentaire']) && trim((string) $entry['commentaire']) !== ''
                    ? trim((string) $entry['commentaire'])
                    : null;

                $reponsesPropres[$critereId] = [
                    'niveauId' => $niveauId,
                    'commentaire' => $commentaire,
                ];
            }

            $evaluation->setReponses($reponsesPropres);

            $commentaireGeneral = trim($request->request->getString('commentaire_general'));
            $evaluation->setCommentaireGeneral($commentaireGeneral !== '' ? $commentaireGeneral : null);

            $action = $request->request->getString('action', 'sauvegarder');

            if ($action === 'valider') {
                $this->snapshotService->valider($evaluation);
                $this->entityManager->flush();

                $this->addFlash('success', 'L\'évaluation a été validée définitivement et figée en lecture seule.');

                return $this->redirectToRoute('app_evaluation_show', ['id' => $evaluation->getId()]);
            }

            $evaluation->touch();
            $this->entityManager->flush();

            $this->addFlash('success', 'Brouillon d\'évaluation enregistré.');

            return $this->redirectToRoute('app_evaluation_edit', ['id' => $evaluation->getId()]);
        }

        return $this->render('evaluation/edit.html.twig', [
            'evaluation' => $evaluation,
            'grille' => $grille,
            'reponses' => $evaluation->getReponses(),
            'data_user' => $this->dataUserSession,
        ]);
    }

    /**
     * Consultation en lecture seule (enseignants du département + étudiant propriétaire si validée définitivement).
     */
    #[Route('/evaluations/{id}', name: 'app_evaluation_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Evaluation $evaluation): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $evaluation);

        $user = $this->getUser();
        $estEtudiant = $user instanceof Users && $user->getEtudiant() !== null && $user->getEnseignant() === null;

        return $this->render('evaluation/detail.html.twig', [
            'evaluation' => $evaluation,
            'donnees' => $this->snapshotService->getDonneesAffichage($evaluation),
            'peutEvaluer' => !$evaluation->isValidee() && $this->isGranted(DepartementVoter::EVALUATE, $evaluation),
            'estEtudiant' => $estEtudiant,
            'data_user' => $this->dataUserSession,
        ]);
    }

    /**
     * Supprime un brouillon d'évaluation (interdit si déjà validée, 
     * pour respecter l'immuabilité d'une évaluation validée définitivement).
     */
    #[Route('/enseignant/evaluations/{id}/supprimer', name: 'app_evaluation_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Evaluation $evaluation): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $evaluation);

        $portfolioId = $evaluation->getPortfolio()?->getId();

        if ($evaluation->isValidee()) {
            $this->addFlash('danger', 'Impossible de supprimer une évaluation déjà validée.');

            return $this->redirectToRoute('app_evaluation_show', ['id' => $evaluation->getId()]);
        }

        if ($this->isCsrfTokenValid('delete_evaluation_' . $evaluation->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($evaluation);
            $this->entityManager->flush();
            $this->addFlash('success', 'Le brouillon d\'évaluation a été supprimé.');
        }

        if ($portfolioId !== null) {
            return $this->redirectToRoute('app_evaluation_portfolio_index', ['id' => $portfolioId]);
        }

        return $this->redirectToRoute('app_dashboard');
    }

    /**
     * Liste des évaluations validées de l'étudiant connecté.
     */
    #[Route('/etudiant/evaluations', name: 'app_evaluation_etudiant_index', methods: ['GET'])]
    public function etudiantIndex(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof Users || $user->getEtudiant() === null) {
            throw $this->createAccessDeniedException();
        }

        $evaluations = $this->evaluationRepository->findValideesByEtudiant($user->getEtudiant());

        return $this->render('evaluation/etudiant_index.html.twig', [
            'evaluations' => $evaluations,
            'data_user' => $this->dataUserSession,
        ]);
    }

    private function resolvePortfolioDepartement(Portfolio $portfolio): ?Departement
    {
        return $portfolio->getEtudiant()?->getSemestre()?->getAnnee()?->getDiplome()?->getDepartement()
            ?? $portfolio->getAnnee()?->getDiplome()?->getDepartement()
            ?? $this->dataUserSession->getDepartement();
    }
}