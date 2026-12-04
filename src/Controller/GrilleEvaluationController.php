<?php

namespace App\Controller;

use App\Classes\DataUserSession;
use App\Entity\GrilleCritere;
use App\Entity\GrilleEvaluation;
use App\Entity\GrilleNiveau;
use App\Entity\Users;
use App\Enum\GrilleVisibiliteEnum;
use App\Form\GrilleEvaluationType;
use App\Repository\GrilleEvaluationRepository;
use App\Security\Voter\DepartementVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/enseignant/grilles')]
class GrilleEvaluationController extends AbstractController
{
    public function __construct(
        private readonly DataUserSession $dataUserSession,
        private readonly GrilleEvaluationRepository $grilleRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'app_grille_evaluation_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if (!$this->isGranted('ROLE_ENSEIGNANT') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $departement = $this->dataUserSession->getDepartement();
        if ($departement === null) {
            $this->addFlash('warning', 'Veuillez sélectionner un département actif.');

            return $this->redirectToRoute('app_dashboard');
        }

        $filtre = $request->query->getString('filtre', 'toutes');

        $grilles = match ($filtre) {
            'departement' => $this->grilleRepository->findByDepartement($departement),
            'publiques' => $this->grilleRepository->findPubliques(),
            default => $this->grilleRepository->findVisibleForDepartement($departement),
        };

        return $this->render('grille_evaluation/index.html.twig', [
            'grilles' => $grilles,
            'filtre' => $filtre,
            'departement' => $departement,
            'peutEditer' => $this->isGranted(DepartementVoter::EDIT, $departement),
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/nouvelle', name: 'app_grille_evaluation_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $departement = $this->dataUserSession->getDepartement();
        if ($departement === null) {
            $this->addFlash('warning', 'Veuillez sélectionner un département actif.');

            return $this->redirectToRoute('app_dashboard');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $departement);

        $grille = new GrilleEvaluation();
        $grille->setDepartement($departement);

        $user = $this->getUser();
        if ($user instanceof Users) {
            $grille->setAuteur($user->getEnseignant());
        }

        // Pré-remplissage par défaut pour guider l'éditeur (modifiable librement)
        if ($request->isMethod('GET')) {
            $niveauxDefaut = [
                ['libelle' => 'Insuffisant', 'valeur' => 1, 'ordre' => 1],
                ['libelle' => 'Satisfaisant', 'valeur' => 2, 'ordre' => 2],
                ['libelle' => 'Très satisfaisant', 'valeur' => 3, 'ordre' => 3],
            ];
            foreach ($niveauxDefaut as $item) {
                $niveau = (new GrilleNiveau())
                    ->setLibelle($item['libelle'])
                    ->setValeur($item['valeur'])
                    ->setOrdre($item['ordre']);
                $grille->addNiveau($niveau);
            }

            $grille->addCritere((new GrilleCritere())->setOrdre(1));
        }

        $form = $this->createForm(GrilleEvaluationType::class, $grille);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $grille->touch();
            $this->entityManager->persist($grille);
            $this->entityManager->flush();

            $this->addFlash('success', 'La grille d\'évaluation a été créée avec succès.');

            return $this->redirectToRoute('app_grille_evaluation_show', ['id' => $grille->getId()]);
        }

        return $this->render('grille_evaluation/form.html.twig', [
            'grille' => $grille,
            'form' => $form,
            'isEdit' => false,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/{id}', name: 'app_grille_evaluation_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(GrilleEvaluation $grille): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $grille);

        $departement = $this->dataUserSession->getDepartement();

        return $this->render('grille_evaluation/show.html.twig', [
            'grille' => $grille,
            'peutEditer' => $this->isGranted(DepartementVoter::EDIT, $grille),
            'peutDupliquer' => $departement !== null && $this->isGranted(DepartementVoter::EDIT, $departement),
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_grille_evaluation_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, GrilleEvaluation $grille): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $grille);

        $form = $this->createForm(GrilleEvaluationType::class, $grille);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $grille->touch();
            $this->entityManager->flush();

            $this->addFlash('success', 'La grille d\'évaluation a été mise à jour.');

            return $this->redirectToRoute('app_grille_evaluation_show', ['id' => $grille->getId()]);
        }

        return $this->render('grille_evaluation/form.html.twig', [
            'grille' => $grille,
            'form' => $form,
            'isEdit' => true,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/{id}/dupliquer', name: 'app_grille_evaluation_dupliquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dupliquer(Request $request, GrilleEvaluation $grille): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $grille);

        $departement = $this->dataUserSession->getDepartement();
        if ($departement === null) {
            $this->addFlash('warning', 'Veuillez sélectionner un département actif.');

            return $this->redirectToRoute('app_grille_evaluation_index');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $departement);

        if (!$this->isCsrfTokenValid('dupliquer_grille_' . $grille->getId(), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_grille_evaluation_index');
        }

        $copie = new GrilleEvaluation();
        $copie->setTitre($grille->getTitre() . ' (copie)');
        $copie->setDescription($grille->getDescription());
        $copie->setVisibilite(GrilleVisibiliteEnum::PRIVEE);
        $copie->setDepartement($departement);

        $user = $this->getUser();
        if ($user instanceof Users) {
            $copie->setAuteur($user->getEnseignant());
        }

        foreach ($grille->getNiveaux() as $niveau) {
            $copie->addNiveau(
                (new GrilleNiveau())
                    ->setLibelle($niveau->getLibelle())
                    ->setValeur($niveau->getValeur())
                    ->setOrdre($niveau->getOrdre())
            );
        }

        foreach ($grille->getCriteres() as $critere) {
            $copie->addCritere(
                (new GrilleCritere())
                    ->setLibelle($critere->getLibelle())
                    ->setDescription($critere->getDescription())
                    ->setOrdre($critere->getOrdre())
            );
        }

        $this->entityManager->persist($copie);
        $this->entityManager->flush();

        $this->addFlash('success', 'La grille a été dupliquée dans votre département.');

        return $this->redirectToRoute('app_grille_evaluation_edit', ['id' => $copie->getId()]);
    }

    #[Route('/{id}/supprimer', name: 'app_grille_evaluation_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, GrilleEvaluation $grille): Response
    {
        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $grille);

        if ($this->isCsrfTokenValid('delete_grille_' . $grille->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($grille);
            $this->entityManager->flush();
            $this->addFlash('success', 'La grille d\'évaluation a été supprimée.');
        }

        return $this->redirectToRoute('app_grille_evaluation_index');
    }
}