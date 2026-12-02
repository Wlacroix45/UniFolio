<?php

namespace App\Controller\Admin;

use App\Exception\ImportException;
use App\Form\OrebutSyncType;
use App\Repository\DepartementRepository;
use App\Service\Orebut\OrebutSynchronizer;
use App\Service\Orebut\ReferentielProvider;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[AdminRoute(path: '/orebut', name: 'orebut_sync')]
class OrebutSyncController extends AbstractController
{
    private const CACHE_SIGLES = 'orebut_sigles';
    private const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly OrebutSynchronizer $synchronizer,
        private readonly ReferentielProvider $provider,
        private readonly DepartementRepository $departementRepository,
        private readonly CacheInterface $cache,
    ) {
    }

    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(OrebutSyncType::class, null, ['sigles' => $this->sigles()]);
        $form->handleRequest($request);

        $rapport = null;
        $erreur = null;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $rapport = $this->synchronizer->synchroniser($form->get('sigle')->getData(), $form->get('annee')->getData());
            } catch (ImportException $e) {
                $erreur = $e->getMessage();
            }
        }

        $echec = null !== $erreur || ($form->isSubmitted() && !$form->isValid());

        return $this->render('Admin/orebut_sync.html.twig', [
            'form' => $form->createView(),
            'rapport' => $rapport,
            'erreur' => $erreur,
            'titre' => null === $rapport ? null : sprintf('%s - PN %d', $form->get('sigle')->getData(), $form->get('annee')->getData()),
        ], new Response(status: $echec ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @return array<string, string> libellé affiché => sigle
     */
    private function sigles(): array
    {
        $choix = [];
        $connus = [];
        foreach ($this->departementRepository->findBy([], ['libelle' => 'ASC']) as $departement) {
            $sigle = trim((string) $departement->getSigle());
            if ('' !== $sigle) {
                $choix[sprintf('%s (%s)', $departement->getLibelle(), $sigle)] = $sigle;
                $connus[$sigle] = true;
            }
        }

        try {
            $sigles = $this->cache->get(self::CACHE_SIGLES, function (ItemInterface $item) {
                $item->expiresAfter(self::CACHE_TTL_SECONDS);

                return $this->provider->sigles((int) date('Y'));
            });
        } catch (ImportException $e) {
            $this->addFlash('warning', $e->getMessage());
            $sigles = [];
        }

        foreach ($sigles as $sigle) {
            if (!isset($connus[$sigle])) {
                $choix[sprintf('%s (département à créer)', $sigle)] = $sigle;
            }
        }

        return $choix;
    }
}
