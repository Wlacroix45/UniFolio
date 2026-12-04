<?php

/*
 * Copyright (c) 2023. | Cyndel Herolt | IUT de Troyes  - All Rights Reserved
 * @author cyndelherolt
 * @project UniFolio
 */

namespace App\Controller;

use App\Classes\DataUserSession;
use App\Entity\Commentaire;
use App\Entity\Departement;
use App\Entity\Portfolio;
use App\Event\CommentaireEvent;
use App\Form\CommentaireType;
use App\Form\PortfolioType;
use App\Repository\ApcNiveauRepository;
use App\Repository\CommentaireRepository;
use App\Repository\CompetenceRepository;
use App\Repository\DepartementRepository;
use App\Repository\EnseignantRepository;
use App\Repository\NotificationRepository;
use App\Repository\OrdrePageRepository;
use App\Repository\OrdreTraceRepository;
use App\Repository\PageRepository;
use App\Repository\PortfolioRepository;
use App\Repository\TraceRepository;
use App\Repository\ValidationRepository;
use App\Security\Voter\DepartementVoter;
use Dompdf\Dompdf;
use Knp\Snappy\Pdf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\Attribute\Required;

class PortfolioController extends BaseController
{
    private const ALLOWED_BANNIERE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
    private const DEFAULT_BANNIERE = '/files_directory/banniere.jpg';

    public function __construct(
        #[Required] public Security $security,
        DataUserSession $dataUserSession,
        private FormFactoryInterface $formFactory,
        #[Autowire('%files_directory%')] private readonly string $filesDirectory,
    ) {
    }

    #[Route('etudiant/portfolio', name: 'app_portfolio')]
    public function index(
        PortfolioRepository $portfolioRepository,
    ): Response {
        if ($this->isGranted('ROLE_ETUDIANT')) {
            $data_user = $this->dataUserSession;

            //Récupérer les portfolios de l'utilisateur connecté
            $etudiant = $this->security->getUser()->getEtudiant();
            $portfolios = $portfolioRepository->findBy(['etudiant' => $etudiant]);

            return $this->render('portfolio/index.html.twig', [
                'portfolios' => $portfolios,
                'data_user' => $data_user,
            ]);
        } else {
            return $this->render('security/accessDenied.html.twig');
        }
    }

    #[Route('/portfolio/show', name: 'app_portfolio_index')]
    public function indexShow(
        Request $request,
        PortfolioRepository $portfolioRepository,
        CommentaireRepository $commentaireRepository,
        TraceRepository $traceRepository,
        NotificationRepository $notificationRepository,
        EventDispatcherInterface $eventDispatcher
    ): Response {
        $data_user = $this->dataUserSession;
        $id = $request->query->get('id');

        $user = $this->security->getUser();
        $portfolio = $portfolioRepository->findOneBy(['id' => $id]);

        if ($portfolio === null || !$this->isGranted(DepartementVoter::VIEW, $portfolio)) {
            return $this->render('security/accessDenied.html.twig');
        }

        $notificationId = $request->query->get('notification_id');

        if ($notificationId) {
            $notification = $notificationRepository->find($notificationId);
            if ($notification && !$notification->isLu()) {
                $notification->setLu(true);
                $notificationRepository->save($notification, true);
            }
        }


        if (
            $request->isMethod('GET')
            && $user->getEtudiant() === null
            && $portfolio->isVisibilite()
            && $this->isGranted(DepartementVoter::EVALUATE, $portfolio)
        ) {
            return $this->redirectToRoute('app_evaluation_portfolio', ['id' => $portfolio->getId()]);
        }

        if ($this->security->getUser()->getEnseignant()) {
            $enseignant = $this->security->getUser()->getEnseignant();

            //si un form en post est envoyé
            if ($_POST) {
                $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $portfolio);
                $data = $_POST;
                // vérifier que le form est un form de type CommentaireType
                if (isset($data['commentaire'])) {
                    // vérifier qu'aucun champ n'est vide
                    if (empty($data['commentaire']['contenu'])) {
                        $this->addFlash('error', 'Le champ commentaire ne peut pas être vide');
                        return $this->redirectToRoute('enseignant_dashboard');
                    } else {
                        $commentaire = new Commentaire();
                        $commentaire->setContenu(htmlspecialchars(htmlspecialchars($data['commentaire']['contenu'])));
                        $commentaire->setEnseignant($enseignant);
                        $commentaire->setVisibilite($data['commentaire']['visibilite']);
                        $commentaire->setDateCreation(new \DateTime());
                        $commentaire->setDateModification(new \DateTime());
                        if (isset($_POST['traceId'])) {
                            $trace = $traceRepository->find($_POST['traceId']);
                            $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $trace);
                            $commentaire->setTrace($trace);
                        } elseif (isset($_POST['portfolioId'])) {
                            $portfolio = $portfolioRepository->find($_POST['portfolioId']);
                            $this->denyAccessUnlessGranted(DepartementVoter::EVALUATE, $portfolio);
                            $commentaire->setPortfolio($portfolio);
                        }

                        $commentaireRepository->save($commentaire, true);

                        if ($commentaire->isVisibilite() == 1) {
                            $event = new CommentaireEvent($commentaire);
                            $eventDispatcher->dispatch($event, CommentaireEvent::COMMENTED);
                        }

                        $this->addFlash('success', 'Commentaire ajouté avec succès !');

                        return $this->redirectToRoute('app_portfolio_index', ['id' => $id]);
                    }
                }
            }
        }

        return $this->render('portfolio/show.html.twig', [
            'step' => 'portfolio',
            'id' => $id,
            'portfolio' => $portfolio,
            'user' => $user,
            'data_user' => $data_user,

        ]);
    }

    #[Route('/portfolio/show/{id}', name: 'app_portfolio_show')]
    public function show(
        PortfolioRepository $portfolioRepository,
        OrdrePageRepository $ordrePageRepository,
        PageRepository $pageRepository,
        OrdreTraceRepository $ordreTraceRepository,
        Request $request,
        DepartementRepository $departementRepository,
        CompetenceRepository $competenceRepository,
        ApcNiveauRepository $apcNiveauRepository,
        $id
    ): Response {
        $data_user = $this->dataUserSession;
        $step = $request->query->get('step', 'portfolio');

        //Récupérer le portfolio de l'utilisateur connecté
        $user = $this->security->getUser();
        $portfolio = $portfolioRepository->findOneBy(['id' => $id]);

        if (!$portfolio || !$this->isGranted(DepartementVoter::VIEW, $portfolio)) {
            return $this->render('security/accessDenied.html.twig');
        }

        switch ($step) {
            case 'portfolio':
                if ($this->isGranted(DepartementVoter::EVALUATE, $portfolio)) {
                    // Créez une instance de votre entité Commentaire
                    $commentaire = new Commentaire();

                    // Créez votre formulaire CommentaireType
                    $this->form = $this->formFactory->create(CommentaireType::class, $commentaire);
                    $this->commentForm = $this->form->createView();
                }
                if ($this->isGranted(DepartementVoter::VIEW, $portfolio)) {
                    //Récupérer les pages du portfolio
                    $ordrePages = $ordrePageRepository->findBy(['portfolio' => $portfolio], ['ordre' => 'ASC']);
                    $pages = [];
                    foreach ($ordrePages as $ordrePage) {
                        $pages[] = $ordrePage->getPage();
                    }

                    $traces = [];
                    foreach ($pages as $page) {
                        $ordreTraces = $ordreTraceRepository->findBy(['page' => $page], ['ordre' => 'ASC']);
                        foreach ($ordreTraces as $ordreTrace) {
                            $traces[] = $ordreTrace->getTrace();
                        }
                    }

                    $etudiant = $portfolio->getEtudiant();
                    $dept = $departementRepository->findOneBy(['id' => $etudiant->getDepartement()]);
                    $annee = $etudiant->getSemestre()->getAnnee();
                    $groupe = $etudiant->getGroupe();
                    foreach ($groupe as $g) {
                        if ($g->getTypeGroupe()->getType() === 'TD') {
                            $parcours = $g->getApcParcours();
                        }
                    }

                    if ($parcours === null) {
                        $referentiel = $dept->getApcReferentiels();

                        $competences = $competenceRepository->findBy(['referentiel' => $referentiel->first()]);
                        foreach ($competences as $competence) {
                            $niveaux[] = $apcNiveauRepository->findByAnnee($competence, $annee->getOrdre());
                            foreach ($niveaux as $niveau) {
                                foreach ($niveau as $niv) {
                                    $competencesNiveau[] = $niv;
                                }
                            }
                        }
                    } else {
                        $niveaux = $apcNiveauRepository->findByAnneeParcours($annee, $parcours);
                        foreach ($niveaux as $niveau) {
                            $competencesNiveau[] = $niveau;
                        }
                    }

                    // retire les doublons de la liste des compétences
                    $competencesNiveau = array_unique($competencesNiveau ?? [], SORT_REGULAR);
                    break;
                } else {
                    return $this->render('security/accessDenied.html.twig');
                }

            case 'page':
                if ($this->isGranted('ROLE_ETUDIANT') && $portfolio->getEtudiant() == $user->getEtudiant()) {
                    $page = $pageRepository->findOneBy(['id' => $request->query->get('page')]);

                    $ordreTraces = $ordreTraceRepository->findBy(['page' => $page], ['ordre' => 'ASC']);
                    $traces = [];
                    foreach ($ordreTraces as $ordreTrace) {
                        $traces[] = $ordreTrace->getTrace();
                    }
                } else {
                    return $this->render('security/accessDenied.html.twig');
                }

                break;

            case 'evalPage':
                if ($this->isGranted(DepartementVoter::EVALUATE, $portfolio)) {
                    $page = $pageRepository->findOneBy(['id' => $request->query->get('page')]);

                    $ordreTraces = $ordreTraceRepository->findBy(['page' => $page], ['ordre' => 'ASC']);
                    $traces = [];
                    foreach ($ordreTraces as $ordreTrace) {
                        $traces[] = $ordreTrace->getTrace();
                    }
                } else {
                    return $this->render('security/accessDenied.html.twig');
                }

                break;
        }

        return $this->render('portfolio/_step.html.twig', [
            'step' => $step ?? null,
            'user' => $user ?? null,
            'portfolio' => $portfolio,
            'pages' => $pages ?? null,
            'traces' => $traces ?? null,
            'validations' => $validations ?? null,
            'competences' => $competences ?? null,
            'page' => $page ?? null,
            'commentForm' => $this->commentForm ?? null,
            'data_user' => $data_user ?? null,
            'competencesNiveau' => $competencesNiveau ?? null,
        ]);
    }

    #[Route('/old/portfolio/show/{id}', name: 'app_old_portfolio_show')]
    public function oldShow(
        PortfolioRepository $portfolioRepository,
        $id
    ): Response {
        $portfolio = $portfolioRepository->findOneBy(['id' => $id]);

        if ($portfolio === null || !$this->isGranted(DepartementVoter::VIEW, $portfolio)) {
            return $this->render('security/accessDenied.html.twig');
        }

        return $this->render('portfolio/old_show.html.twig', [
            'portfolio' => $portfolio,
        ]);
    }

    #[Route('etudiant/portfolio/new', name: 'app_portfolio_new')]
    public function new(
        Request $request,
        PortfolioRepository $portfolioRepository,
        Security $security
    ): Response {

        if ($this->isGranted('ROLE_ETUDIANT')) {
            $data_user = $this->dataUserSession;
            $user = $security->getUser()->getEtudiant();
            $annee = $user->getSemestre()->getAnnee();
            $portfolio = new Portfolio();

            $form = $this->createForm(PortfolioType::class, $portfolio, ['user' => $user]);

            $form->handleRequest($request);
            if (
                $form->isSubmitted() && $form->isValid()
            ) {
                $portfolio->setEtudiant($user);

                /** @var ?UploadedFile $imageFile */
                $imageFile = $form->get('banniere')->getData();
                if (null !== $imageFile) {
                    $extension = $imageFile->guessExtension();
                    if (null === $extension || !in_array($extension, self::ALLOWED_BANNIERE_EXTENSIONS, true)) {
                        $this->addFlash('danger', 'L\'image doit être au format jpg, jpeg, png, gif, svg ou webp');

                        return $this->render('portfolio/formPortfolio.html.twig', [
                            'form' => $form->createView(),
                            'portfolio' => $portfolio,
                            'data_user' => $data_user,
                        ]);
                    }

                    $imageFileName = bin2hex(random_bytes(16)) . '.' . $extension;
                    try {
                        $imageFile->move($this->filesDirectory, $imageFileName);
                        $portfolio->setBanniere('/upload/files/' . $imageFileName);
                    } catch (FileException) {
                        $this->addFlash('danger', 'Impossible d\'enregistrer la bannière.');

                        return $this->render('portfolio/formPortfolio.html.twig', [
                            'form' => $form->createView(),
                            'portfolio' => $portfolio,
                            'data_user' => $data_user,
                        ]);
                    }
                }

                if ($form->get('optSearch')->getData() === true) {
                    $portfolio->setOptSearch(true);
                } elseif ($form->get('optSearch')->getData() === false) {
                    $portfolio->setOptSearch(false);
                }

                if ($form->get('visibilite')->getData() === true) {
                    $portfolios = $portfolioRepository->findBy(['annee' => $annee, 'etudiant' => $data_user->getUser()->getEtudiant()]);
                    foreach ($portfolios as $otherportfolio) {
                        $otherportfolio->setVisibilite(false);
                        $portfolioRepository->save($otherportfolio, true);
                    }
                    $portfolio->setVisibilite(true);
                } elseif ($form->get('visibilite')->getData() === false) {
                    $portfolio->setVisibilite(false);
                }

                $portfolio->setAnnee($annee);
                $portfolio->setDateModification(new \DateTime('now'));

                $portfolioRepository->save($portfolio, true);

                return $this->redirectToRoute('app_portfolio_process_index', ['id' => $portfolio->getId()]);
            }
        } else {
            return $this->render('security/accessDenied.html.twig');
        }

        return $this->render('portfolio/formPortfolio.html.twig', [
            'form' => $form->createView(),
            'portfolio' => $portfolio,
            'data_user' => $data_user,
        ]);
    }

    #[Route('etudiant/portfolio/delete/{id}', name: 'app_portfolio_delete')]
    public function delete(
        PortfolioRepository $portfolioRepository,
        int $id
    ): Response {
        $portfolio = $portfolioRepository->findOneBy(['id' => $id]);
        if (null === $portfolio) {
            throw $this->createNotFoundException('Portfolio introuvable.');
        }
        $user = $this->security->getUser()->getEtudiant();

        if ($this->isGranted('ROLE_ETUDIANT') && $portfolio->getEtudiant() == $user) {
            $document = $portfolio->getBanniere();
            $portfolioRepository->remove($portfolio, true);
            if (
                null !== $document
                && '' !== $document
                && self::DEFAULT_BANNIERE !== $document
                && 'banniere.jpg' !== basename($document)
            ) {
                $filePath = $this->filesDirectory . '/' . basename($document);
                if (is_file($filePath)) {
                    unlink($filePath);
                }
            }
            $this->addFlash('success', 'Le Portfolio a été supprimé avec succès');
            return $this->redirectToRoute('app_portfolio');
        } else {
            return $this->render('security/accessDenied.html.twig');
        }
    }

    #[Route('enseignant/portfolio/delete/{id}', name: 'app_delete_commentaire')]
    public function deleteComment(
        Request $request,
        CommentaireRepository $commentaireRepository
    ) {
        if ($this->isGranted('ROLE_ENSEIGNANT')) {
            $commentaireId = $request->get('id');
            $commentaire = $commentaireRepository->find($commentaireId);
            if ($commentaire === null) {
                throw $this->createNotFoundException('Commentaire introuvable.');
            }
            $this->denyAccessUnlessGranted(
                DepartementVoter::EVALUATE,
                $commentaire->getPortfolio() ?? $commentaire->getTrace()
            );
            $commentaireRepository->remove($commentaire, true);

            $this->addFlash('success', 'Commentaire supprimé avec succès !');

            // Si la requête venait d'une page de portfolio, on redirige vers cette page
            if ($request->headers->get('referer') && strpos($request->headers->get('referer'), 'portfolio/show')) {
                return $this->redirect($request->headers->get('referer'));
            } elseif ($request->headers->get('referer') && strpos($request->headers->get('referer'), 'enseignant/dashboard')) {
                return $this->redirect($request->headers->get('referer'));
            } else {
                return $this->redirectToRoute('enseignant_dashboard');
            }
        } else {
            return $this->render('security/accessDenied.html.twig');
        }
    }

    #[Route('portfolio/export/{id}', name: 'app_portfolio_export')]
    public function export(
        PortfolioRepository $portfolioRepository,
        int $id,
        OrdreTraceRepository $ordreTraceRepository
    ): Response {
        $portfolio = $portfolioRepository->findOneBy(['id' => $id]);
        if (null === $portfolio) {
            throw $this->createNotFoundException('Portfolio introuvable.');
        }
        $user = $this->security->getUser()->getEtudiant();

        if (!$this->isGranted('ROLE_ETUDIANT') || $portfolio->getEtudiant() != $user) {
            return $this->render('security/accessDenied.html.twig');
        }

        $competences = [];
        $pages = $portfolio->getPages();
        foreach ($pages as $page) {
            $ordreTraces = $ordreTraceRepository->findBy(['page' => $page], ['ordre' => 'ASC']);
            $traces = [];

            foreach ($ordreTraces as $ordreTrace) {
                $trace = $ordreTrace->getTrace();

                $validations = $trace->getValidations();
                foreach ($validations as $validation) {
                    // si la compétence n'est pas déjà dans le tableau
                    if (!in_array($validation->getApcNiveau(), $competences)) {
                        $competences[] = $validation->getApcNiveau();
                    }
                }
                // Convertir les images en base64
                if (null !== $trace->getTypeTrace() && str_contains($trace->getTypeTrace(), 'TraceTypeImage')) {
                    $imagesBase64 = [];
                    foreach ($trace->getContenu() ?? [] as $imagePath) {
                        // Construire le chemin absolu vers le fichier
                        $absolutePath = $this->filesDirectory . '/' . basename((string) $imagePath);

                        if (is_file($absolutePath)) {
                            $imageData = file_get_contents($absolutePath);
                            $mimeType = mime_content_type($absolutePath);
                            if (false !== $imageData && false !== $mimeType) {
                                $imagesBase64[] = 'data:' . $mimeType . ';base64,' . base64_encode($imageData);
                                continue;
                            }
                        }

                        // Garder le chemin original si le fichier n'est pas trouvé ou illisible
                        $imagesBase64[] = $imagePath;
                    }
                    $trace->contenuBase64 = $imagesBase64;
                }

                $traces[] = $trace;
            }

            $page->traces = $traces;
        }

        $html = $this->renderView('portfolio/export.html.twig', [
            'portfolio' => $portfolio,
            'competences' => $competences,
        ]);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return new Response(
            $dompdf->output(),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="portfolio.pdf"',
            ]
        );
    }
}
