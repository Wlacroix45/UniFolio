<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Entity\PortfolioTemplate;
use App\Entity\TemplateSection;
use App\Entity\Users;
use App\Enum\PortfolioTemplateStatusEnum;
use App\Form\PortfolioTemplateType;
use App\Repository\PortfolioTemplateRepository;
use App\Security\Voter\DepartementVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/enseignant/modeles-portfolio')]
class PortfolioTemplateController extends BaseController
{
    #[Route('', name: 'app_portfolio_template_index', methods: ['GET'])]
    public function index(
        Request $request,
        PortfolioTemplateRepository $portfolioTemplateRepository,
    ): Response {
        $departement = $this->getDepartement();
        if (null === $departement) {
            if ($this->isGranted('ROLE_ADMIN')) {
                $this->addFlash('danger', 'Aucun département actif trouvé pour afficher les modèles.');

                return $this->render('portfolio_template/index.html.twig', [
                    'templates' => [],
                    'departement' => null,
                    'currentStatut' => null,
                    'statuts' => PortfolioTemplateStatusEnum::cases(),
                    'canEdit' => false,
                    'data_user' => $this->dataUserSession,
                ]);
            }

            throw $this->createAccessDeniedException('Aucun département actif n\'est associé à votre session.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $departement);

        $canEdit = $this->isGranted(DepartementVoter::EDIT, $departement);
        $visibleStatuts = $canEdit
            ? PortfolioTemplateStatusEnum::cases()
            : [PortfolioTemplateStatusEnum::PUBLIE, PortfolioTemplateStatusEnum::ARCHIVE];

        $statutParam = $request->query->get('statut');
        $currentStatut = is_string($statutParam) && '' !== $statutParam
            ? PortfolioTemplateStatusEnum::tryFrom($statutParam)
            : null;
        if (!$canEdit && PortfolioTemplateStatusEnum::BROUILLON === $currentStatut) {
            $currentStatut = null;
        }

        $templates = $portfolioTemplateRepository->findByDepartement($departement, $currentStatut, $canEdit);

        return $this->render('portfolio_template/index.html.twig', [
            'templates' => $templates,
            'departement' => $departement,
            'currentStatut' => $currentStatut,
            'statuts' => $visibleStatuts,
            'canEdit' => $canEdit,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/nouveau', name: 'app_portfolio_template_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $departement = $this->requireActiveDepartement();
        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $departement);

        $template = new PortfolioTemplate();
        $template->setDepartement($departement);

        $user = $this->getUser();
        if ($user instanceof Users && null !== $user->getEnseignant()) {
            $template->setEnseignant($user->getEnseignant());
        }

        if ($request->isMethod('GET')) {
            $defaultSection = new TemplateSection();
            $defaultSection->setOrdre(1);
            $template->addSection($defaultSection);
        }

        $form = $this->createForm(PortfolioTemplateType::class, $template, [
            'departement' => $departement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->normalizeSectionOrders($template);
            $template->setUpdatedAt(new \DateTimeImmutable());

            $entityManager->persist($template);
            $entityManager->flush();

            $this->addFlash('success', 'Le modèle de portfolio a été créé en brouillon.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        return $this->render('portfolio_template/form.html.twig', [
            'form' => $form,
            'template' => $template,
            'departement' => $departement,
            'isEdit' => false,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route('/{id}', name: 'app_portfolio_template_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        PortfolioTemplateRepository $portfolioTemplateRepository,
    ): Response {
        $template = $portfolioTemplateRepository->findOneWithDetails($id);
        if (null === $template) {
            throw $this->createNotFoundException('Modèle de portfolio introuvable.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::VIEW, $template);

        $canEdit = $this->isGranted(DepartementVoter::EDIT, $template);
        if ($template->isDraft() && !$canEdit) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas consulter un modèle en brouillon.');
        }

        return $this->render('portfolio_template/show.html.twig', [
            'template' => $template,
            'canEdit' => $canEdit,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route(
        '/{id}/modifier',
        name: 'app_portfolio_template_edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        int $id,
        Request $request,
        PortfolioTemplateRepository $portfolioTemplateRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $template = $portfolioTemplateRepository->findOneWithDetails($id);
        if (null === $template) {
            throw $this->createNotFoundException('Modèle de portfolio introuvable.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $template);

        if ($template->isArchived()) {
            $this->addFlash('danger', 'Un modèle archivé ne peut plus être modifié.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        $departement = $template->getDepartement();
        if (null === $departement) {
            throw $this->createAccessDeniedException('Ce modèle n\'est rattaché à aucun département.');
        }

        $form = $this->createForm(PortfolioTemplateType::class, $template, [
            'departement' => $departement,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->normalizeSectionOrders($template);
            $template->setUpdatedAt(new \DateTimeImmutable());

            $entityManager->flush();

            $this->addFlash('success', 'Le modèle de portfolio a été mis à jour.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        return $this->render('portfolio_template/form.html.twig', [
            'form' => $form,
            'template' => $template,
            'departement' => $departement,
            'isEdit' => true,
            'data_user' => $this->dataUserSession,
        ]);
    }

    #[Route(
        '/{id}/publier',
        name: 'app_portfolio_template_publish',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function publish(
        int $id,
        Request $request,
        PortfolioTemplateRepository $portfolioTemplateRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $template = $portfolioTemplateRepository->findOneWithDetails($id);
        if (null === $template) {
            throw $this->createNotFoundException('Modèle de portfolio introuvable.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $template);

        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('publish_template_' . $template->getId(), $token)) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        try {
            $template->publish();
            $entityManager->flush();
            $this->addFlash('success', 'Le modèle a été publié et est désormais disponible pour les étudiants.');
        } catch (\LogicException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
    }

    #[Route(
        '/{id}/archiver',
        name: 'app_portfolio_template_archive',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function archive(
        int $id,
        Request $request,
        PortfolioTemplateRepository $portfolioTemplateRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $template = $portfolioTemplateRepository->find($id);
        if (null === $template) {
            throw $this->createNotFoundException('Modèle de portfolio introuvable.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $template);

        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('archive_template_' . $template->getId(), $token)) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        try {
            $template->archive();
            $entityManager->flush();
            $this->addFlash('success', 'Le modèle a été archivé. Les portfolios déjà démarrés restent intacts.');
        } catch (\LogicException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
    }

    #[Route(
        '/{id}/supprimer',
        name: 'app_portfolio_template_delete',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    public function delete(
        int $id,
        Request $request,
        PortfolioTemplateRepository $portfolioTemplateRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $template = $portfolioTemplateRepository->find($id);
        if (null === $template) {
            throw $this->createNotFoundException('Modèle de portfolio introuvable.');
        }

        $this->denyAccessUnlessGranted(DepartementVoter::EDIT, $template);

        $token = (string) $request->request->get('_token');
        if (!$this->isCsrfTokenValid('delete_template_' . $template->getId(), $token)) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        if (!$template->isDraft()) {
            $this->addFlash('danger', 'Seul un modèle en brouillon peut être supprimé.');

            return $this->redirectToRoute('app_portfolio_template_show', ['id' => $template->getId()]);
        }

        $entityManager->remove($template);
        $entityManager->flush();

        $this->addFlash('success', 'Le modèle en brouillon a été supprimé.');

        return $this->redirectToRoute('app_portfolio_template_index');
    }

    private function requireActiveDepartement(): Departement
    {
        $departement = $this->getDepartement();
        if (null === $departement) {
            throw $this->createAccessDeniedException('Aucun département actif n\'est associé à votre session.');
        }

        return $departement;
    }

    private function normalizeSectionOrders(PortfolioTemplate $template): void
    {
        $position = 1;
        foreach ($template->getOrderedSections() as $section) {
            $section->setOrdre($position);
            ++$position;
        }
    }
}
