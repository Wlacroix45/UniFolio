<?php

namespace App\Tests\Controller;

use App\Classes\DataUserSession;
use App\Entity\ApcNiveau;
use App\Entity\Competence;
use App\Entity\Departement;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\PortfolioTemplate;
use App\Entity\TemplateSection;
use App\Entity\Users;
use App\Enum\DepartementRoleEnum;
use App\Enum\PortfolioTemplateStatusEnum;
use App\Repository\AnneeRepository;
use App\Repository\ApcNiveauRepository;
use App\Repository\ApcParcoursRepository;
use App\Repository\ApcReferentielRepository;
use App\Repository\PortfolioTemplateRepository;
use App\Repository\UsersRepository;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\RequestStack;

class PortfolioTemplateControllerTest extends WebTestCase
{
    private Departement $deptInfo;
    private Departement $deptGea;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptInfo = (new Departement())->setId(1)->setLibelle('INFO');
        $this->deptGea = (new Departement())->setId(2)->setLibelle('GEA');
    }

    private function createTeacherUser(
        Departement $dept,
        DepartementRoleEnum $role,
        int $userId = 10
    ): Users {
        $enseignant = (new Enseignant())
            ->setNom('Martin')
            ->setPrenom('Alice')
            ->setUsername('alice.martin');
        $enseignant->addDepartement($dept, $role);

        $symfonyRole = DepartementRoleEnum::EDITEUR === $role ? 'ROLE_EDITEUR' : 'ROLE_EVALUATEUR';
        $user = (new Users())
            ->setUsername('alice.martin')
            ->setEmail('alice.martin@test.fr')
            ->setRoles([$symfonyRole])
            ->setIsVerified(true)
            ->setEnseignant($enseignant);

        (new \ReflectionProperty(Users::class, 'id'))->setValue($user, $userId);

        return $user;
    }

    private function createStudentUser(int $userId = 20): Users
    {
        $etudiant = (new Etudiant())
            ->setNom('Durand')
            ->setPrenom('Luc')
            ->setUsername('luc.durand');

        $user = (new Users())
            ->setUsername('luc.durand')
            ->setEmail('luc.durand@test.fr')
            ->setRoles(['ROLE_ETUDIANT'])
            ->setIsVerified(true)
            ->setEtudiant($etudiant);

        (new \ReflectionProperty(Users::class, 'id'))->setValue($user, $userId);

        return $user;
    }

    private function createTemplate(
        int $id,
        Departement $departement,
        PortfolioTemplateStatusEnum $statut = PortfolioTemplateStatusEnum::BROUILLON,
        bool $withSection = true,
    ): PortfolioTemplate {
        $template = (new PortfolioTemplate())
            ->setNom('Modèle ' . $id)
            ->setDescription('Description du modèle ' . $id)
            ->setDepartement($departement);

        (new \ReflectionProperty(PortfolioTemplate::class, 'id'))->setValue($template, $id);

        if ($withSection) {
            $section = (new TemplateSection())
                ->setOrdre(1)
                ->setTitre('Section 1')
                ->setConsigne('Consigne section 1');
            (new \ReflectionProperty(TemplateSection::class, 'id'))->setValue($section, $id * 10);
            $template->addSection($section);
        }

        if (PortfolioTemplateStatusEnum::PUBLIE === $statut) {
            $template->publish();
        } elseif (PortfolioTemplateStatusEnum::ARCHIVE === $statut) {
            $template->publish();
            $template->archive();
        }

        return $template;
    }

    private function configureEntityManagerStubOrMock(
        EntityManagerInterface $em,
        UsersRepository $usersRepo,
    ): void {
        $metadataFactory = $this->createStub(ClassMetadataFactory::class);
        $metadataFactory->method('isTransient')->willReturnCallback(
            static fn (string $className): bool => !str_starts_with($className, 'App\\Entity\\')
        );

        $classMetadataCallback = function (string $className): ClassMetadata {
            $metadata = $this->createStub(ClassMetadata::class);
            $metadata->method('getIdentifierFieldNames')->willReturn(['id']);
            $metadata->method('getTypeOfField')->willReturn('integer');
            $metadata->method('hasAssociation')->willReturn(false);
            $metadata->method('getIdentifierValues')->willReturnCallback(
                static function (object $entity): array {
                    if (method_exists($entity, 'getId')) {
                        return ['id' => $entity->getId()];
                    }

                    return ['id' => null];
                }
            );

            return $metadata;
        };
        $metadataFactory->method('getMetadataFor')->willReturnCallback($classMetadataCallback);

        $em->method('getMetadataFactory')->willReturn($metadataFactory);
        $em->method('getClassMetadata')->willReturnCallback($classMetadataCallback);
        $em->method('contains')->willReturn(true);
        $em->method('getRepository')->willReturnCallback(
            static function (string $className) use ($usersRepo): object {
                if (Users::class === $className) {
                    return $usersRepo;
                }

                throw new \LogicException(sprintf('Unexpected getRepository(%s) in database-free test.', $className));
            }
        );
    }

    private function createConfiguredEntityManagerStub(UsersRepository $usersRepo): EntityManagerInterface
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $this->configureEntityManagerStubOrMock($em, $usersRepo);
        $em->method('persist')->willReturnCallback(
            static function (object $entity): void {
                if ($entity instanceof PortfolioTemplate && null === $entity->getId()) {
                    (new \ReflectionProperty(PortfolioTemplate::class, 'id'))->setValue($entity, 99);
                }
            }
        );

        return $em;
    }

    /**
     * @return EntityManagerInterface&MockObject
     */
    private function createConfiguredEntityManagerMock(UsersRepository $usersRepo): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $this->configureEntityManagerStubOrMock($em, $usersRepo);

        return $em;
    }

    private function setupContainerAndLogin(
        KernelBrowser $client,
        Users $user,
        ?Departement $activeDepartement,
        PortfolioTemplateRepository $templateRepo,
        ?EntityManagerInterface $customEm = null,
        ?UsersRepository $customUsersRepo = null,
    ): void {
        $client->disableReboot();

        if (null === $customUsersRepo) {
            $usersRepo = $this->createStub(UsersRepository::class);
            $usersRepo->method('find')->willReturn($user);
        } else {
            $usersRepo = $customUsersRepo;
        }
        static::getContainer()->set(UsersRepository::class, $usersRepo);

        $em = $customEm ?? $this->createConfiguredEntityManagerStub($usersRepo);
        static::getContainer()->set(EntityManagerInterface::class, $em);

        $registry = $this->createStub(Registry::class);
        $registry->method('getManager')->willReturn($em);
        $registry->method('getManagerForClass')->willReturnCallback(
            static fn (string $className): ?EntityManagerInterface =>
                str_starts_with($className, 'App\\Entity\\') ? $em : null
        );
        $registry->method('getManagers')->willReturn(['default' => $em]);
        $registry->method('getRepository')->willReturnCallback(
            static fn (string $persistentObject): object => $em->getRepository($persistentObject)
        );
        static::getContainer()->set('doctrine', $registry);

        $enseignant = $user->getEnseignant();
        $isEditeur = null !== $enseignant
            && null !== $activeDepartement
            && DepartementRoleEnum::EDITEUR === $enseignant->getRoleForDepartement($activeDepartement);
        $isEvaluateur = null !== $enseignant
            && null !== $activeDepartement
            && null !== $enseignant->getRoleForDepartement($activeDepartement);

        $dataUserSession = $this->createStub(DataUserSession::class);
        $dataUserSession->method('getDepartement')->willReturn($activeDepartement);
        $dataUserSession->method('getUser')->willReturn($user);
        $dataUserSession->method('getEnseignant')->willReturn($enseignant);
        $dataUserSession->method('getEtudiant')->willReturn($user->getEtudiant());
        $dataUserSession->method('getNotifications')->willReturn([]);
        $dataUserSession->method('getAllDepartementsEnseignant')->willReturn(
            null !== $activeDepartement ? [$activeDepartement] : []
        );
        $dataUserSession->method('getEnseignantDepartements')->willReturn([]);
        $dataUserSession->method('getCurrentRoleLibelle')->willReturn(
            $isEditeur ? 'Éditeur' : ($isEvaluateur ? 'Évaluateur' : null)
        );
        $dataUserSession->method('isEditeur')->willReturn($isEditeur);
        $dataUserSession->method('isEvaluateur')->willReturn($isEvaluateur);
        static::getContainer()->set(DataUserSession::class, $dataUserSession);

        static::getContainer()->set(PortfolioTemplateRepository::class, $templateRepo);

        $refRepo = $this->createStub(ApcReferentielRepository::class);
        $refRepo->method('findByDepartement')->willReturn([]);
        static::getContainer()->set(ApcReferentielRepository::class, $refRepo);

        $anneeRepo = $this->createStub(AnneeRepository::class);
        $anneeRepo->method('findActivesByDepartement')->willReturn([]);
        static::getContainer()->set(AnneeRepository::class, $anneeRepo);

        $parcoursRepo = $this->createStub(ApcParcoursRepository::class);
        $parcoursRepo->method('findActifsByDepartement')->willReturn([]);
        static::getContainer()->set(ApcParcoursRepository::class, $parcoursRepo);

        $niveauRepo = $this->createStub(ApcNiveauRepository::class);
        $niveauRepo->method('findByDepartement')->willReturn([]);
        static::getContainer()->set(ApcNiveauRepository::class, $niveauRepo);

        $client->loginUser($user);
    }

    private function generateCsrfToken(KernelBrowser $client, string $tokenId): string
    {
        $request = $client->getRequest();
        /** @var RequestStack $requestStack */
        $requestStack = static::getContainer()->get('request_stack');
        $requestStack->push($request);

        try {
            $token = (string) static::getContainer()
                ->get('security.csrf.token_manager')
                ->getToken($tokenId)
                ->getValue();
            if ($request->hasSession()) {
                $request->getSession()->save();
            }

            return $token;
        } finally {
            $requestStack->pop();
        }
    }

    public function testIndexSuccessForEditorShowsDrafts(): void
    {
        $client = static::createClient();
        $user = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $draft = $this->createTemplate(1, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);
        $published = $this->createTemplate(2, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);

        $repo = $this->createMock(PortfolioTemplateRepository::class);
        $repo->expects($this->once())
            ->method('findByDepartement')
            ->with($this->deptInfo, null, true)
            ->willReturn([$draft, $published]);

        $this->setupContainerAndLogin($client, $user, $this->deptInfo, $repo);

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Modèle 1', (string) $client->getResponse()->getContent());
        $this->assertStringContainsString('Modèle 2', (string) $client->getResponse()->getContent());
        $this->assertGreaterThan(0, $crawler->filter('a[href$="statut=brouillon"]')->count());
        $this->assertGreaterThan(0, $crawler->filter('a[href="/enseignant/modeles-portfolio/nouveau"]')->count());
    }

    public function testIndexForEvaluatorHidesDraftsAndIgnoresDraftFilter(): void
    {
        $client = static::createClient();
        $user = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EVALUATEUR);

        $published = $this->createTemplate(2, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);

        $repo = $this->createMock(PortfolioTemplateRepository::class);
        $repo->expects($this->once())
            ->method('findByDepartement')
            ->with($this->deptInfo, null, false)
            ->willReturn([$published]);

        $this->setupContainerAndLogin($client, $user, $this->deptInfo, $repo);

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio?statut=brouillon');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Modèle 2', (string) $client->getResponse()->getContent());
        $this->assertSame(0, $crawler->filter('a[href$="statut=brouillon"]')->count());
        $this->assertSame(0, $crawler->filter('a[href="/enseignant/modeles-portfolio/nouveau"]')->count());
    }

    public function testIndexReturns403WithoutActiveDepartement(): void
    {
        $client = static::createClient();
        $user = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $this->setupContainerAndLogin($client, $user, null, $repo);

        $client->request('GET', '/enseignant/modeles-portfolio');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testIndexReturns403ForStudent(): void
    {
        $client = static::createClient();
        $student = $this->createStudentUser();

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $this->setupContainerAndLogin($client, $student, $this->deptInfo, $repo);

        $client->request('GET', '/enseignant/modeles-portfolio');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testNewForbiddenForEvaluator(): void
    {
        $client = static::createClient();
        $evaluator = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EVALUATEUR);

        $this->setupContainerAndLogin(
            $client,
            $evaluator,
            $this->deptInfo,
            $this->createStub(PortfolioTemplateRepository::class)
        );

        $client->request('GET', '/enseignant/modeles-portfolio/nouveau');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testNewCreateDraftSuccessfullyForEditor(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($editor);

        $em = $this->createConfiguredEntityManagerMock($usersRepo);
        $em->expects($this->once())->method('persist')->willReturnCallback(
            static function (object $entity): void {
                if ($entity instanceof PortfolioTemplate && null === $entity->getId()) {
                    (new \ReflectionProperty(PortfolioTemplate::class, 'id'))->setValue($entity, 99);
                }
            }
        );
        $em->expects($this->once())->method('flush');

        $this->setupContainerAndLogin(
            $client,
            $editor,
            $this->deptInfo,
            $this->createStub(PortfolioTemplateRepository::class),
            $em,
            $usersRepo
        );

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/nouveau');
        $this->assertResponseIsSuccessful();

        $csrfToken = $crawler->filter('input[name="portfolio_template[_token]"]')->attr('value');

        $client->request('POST', '/enseignant/modeles-portfolio/nouveau', [
            'portfolio_template' => [
                'nom' => 'Portfolio Stage BUT2',
                'description' => 'Description complète',
                '_token' => $csrfToken,
                'sections' => [
                    [
                        'ordre' => '1',
                        'titre' => 'Contexte',
                        'consigne' => 'Décrire la structure',
                        'questionReflexivePrompt' => 'Pourquoi ce stage ?',
                    ],
                ],
            ],
        ]);

        $this->assertResponseRedirects('/enseignant/modeles-portfolio/99');
    }

    public function testNewReturns422OnEmptySectionOrderAndTooLongName(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $this->setupContainerAndLogin(
            $client,
            $editor,
            $this->deptInfo,
            $this->createStub(PortfolioTemplateRepository::class)
        );

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/nouveau');
        $this->assertResponseIsSuccessful();
        $csrfToken = $crawler->filter('input[name="portfolio_template[_token]"]')->attr('value');

        // Soumission avec ordre="" -> 422 (aucun 500 InvalidTypeException)
        $client->request('POST', '/enseignant/modeles-portfolio/nouveau', [
            'portfolio_template' => [
                'nom' => 'Modèle valide',
                '_token' => $csrfToken,
                'sections' => [
                    [
                        'ordre' => '',
                        'titre' => 'Section sans ordre',
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString(
            'Veuillez renseigner un ordre.',
            (string) $client->getResponse()->getContent()
        );

        // Soumission avec nom > 100 caractères -> 422
        $client->request('POST', '/enseignant/modeles-portfolio/nouveau', [
            'portfolio_template' => [
                'nom' => str_repeat('x', 101),
                '_token' => $csrfToken,
                'sections' => [
                    [
                        'ordre' => '1',
                        'titre' => 'Section valide',
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString(
            'Le nom du modèle ne peut pas dépasser 100 caractères.',
            (string) $client->getResponse()->getContent()
        );
    }

    public function testShowAccessAndCrossDepartmentIsolation(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $compSansNomCourt = (new Competence())->setId(55)->setLibelle('Réaliser')->setNomCourt(null);
        $niveau = (new ApcNiveau())->setId(65)->setLibelle('Développer')->setOrdre(2)->setCompetences($compSansNomCourt);

        $publishedInfo = $this->createTemplate(5, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);
        $publishedInfo->addCompetenceCible($niveau);
        $publishedGea = $this->createTemplate(6, $this->deptGea, PortfolioTemplateStatusEnum::PUBLIE);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturnMap([
            [5, $publishedInfo],
            [6, $publishedGea],
        ]);

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo);

        // 200 même département + rendu badge compétence sans tiret orphelin ni bouton Supprimer
        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/5');
        $this->assertResponseIsSuccessful();
        $content = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('Réaliser - Développer (Niv. 2)', $content);
        $this->assertStringNotContainsString(' - Développer', str_replace('Réaliser - Développer', '', $content));
        $this->assertGreaterThan(0, $crawler->filter('form[action$="/5/archiver"]')->count());
        $this->assertSame(0, $crawler->filter('form[action$="/5/supprimer"]')->count());

        // 403 autre département (anti-IDOR)
        $client->request('GET', '/enseignant/modeles-portfolio/6');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testShowDraftForbiddenForEvaluator(): void
    {
        $client = static::createClient();
        $evaluator = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EVALUATEUR);

        $draftInfo = $this->createTemplate(7, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturnMap([
            [7, $draftInfo],
        ]);

        $this->setupContainerAndLogin($client, $evaluator, $this->deptInfo, $repo);

        $client->request('GET', '/enseignant/modeles-portfolio/7');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testEditBlocksArchivedReturns422WhenPublishedEmptiedAndForbidsCrossDept(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);
        $archived = $this->createTemplate(10, $this->deptInfo, PortfolioTemplateStatusEnum::ARCHIVE);
        $published = $this->createTemplate(11, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);
        $otherDept = $this->createTemplate(12, $this->deptGea, PortfolioTemplateStatusEnum::BROUILLON);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturnMap([
            [10, $archived],
            [11, $published],
            [12, $otherDept],
        ]);

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo);

        // 1. Modèle archivé -> redirection + flash danger
        $client->request('GET', '/enseignant/modeles-portfolio/10/modifier');
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/10');
        $crawler = $client->followRedirect();
        $this->assertStringContainsString(
            'Un modèle archivé ne peut plus être modifié.',
            $crawler->filter('.alert-danger')->text()
        );

        // 2. Cross-département -> 403
        $client->request('GET', '/enseignant/modeles-portfolio/12/modifier');
        $this->assertResponseStatusCodeSame(403);

        // 3. Modèle publié vidé de toutes ses sections -> 422
        $crawlerEdit = $client->request('GET', '/enseignant/modeles-portfolio/11/modifier');
        $this->assertResponseIsSuccessful();
        $csrfToken = $crawlerEdit->filter('input[name="portfolio_template[_token]"]')->attr('value');

        $client->request('POST', '/enseignant/modeles-portfolio/11/modifier', [
            'portfolio_template' => [
                'nom' => 'Modèle publié sans sections',
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString(
            'Un modèle publié doit conserver au moins une section.',
            (string) $client->getResponse()->getContent()
        );
    }

    public function testDeleteDraftWithValidCsrfCallsRemoveAndFlush(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);
        $draft = $this->createTemplate(21, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturn($draft);
        $repo->method('find')->willReturn($draft);

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($editor);

        $em = $this->createConfiguredEntityManagerMock($usersRepo);
        $em->expects($this->once())->method('remove')->with($draft);
        $em->expects($this->once())->method('flush');

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo, $em, $usersRepo);

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/21');
        $this->assertResponseIsSuccessful();
        $deleteCsrf = $crawler->filter('form[action$="/21/supprimer"] input[name="_token"]')->attr('value');

        $client->request('POST', '/enseignant/modeles-portfolio/21/supprimer', ['_token' => $deleteCsrf]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio');
    }

    public function testPublishArchiveAndDeleteRulesWithCsrfAndCrossDept(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);
        $draft = $this->createTemplate(25, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);
        $archived = $this->createTemplate(23, $this->deptInfo, PortfolioTemplateStatusEnum::ARCHIVE);
        $otherDept = $this->createTemplate(24, $this->deptGea, PortfolioTemplateStatusEnum::BROUILLON);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturnMap([
            [25, $draft],
            [23, $archived],
            [24, $otherDept],
        ]);
        $repo->method('find')->willReturnMap([
            [25, $draft],
            [23, $archived],
            [24, $otherDept],
        ]);

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo);

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/25');
        $this->assertResponseIsSuccessful();
        $pubToken = $crawler->filter('form[action$="/25/publier"] input[name="_token"]')->attr('value');
        $delToken = $crawler->filter('form[action$="/25/supprimer"] input[name="_token"]')->attr('value');

        // CSRF invalide sur publish -> flash danger, statut inchangé
        $client->request('POST', '/enseignant/modeles-portfolio/25/publier', ['_token' => 'invalid']);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/25');
        $crawlerBadCsrf = $client->followRedirect();
        $this->assertStringContainsString('Jeton CSRF invalide.', $crawlerBadCsrf->filter('.alert-danger')->text());
        $this->assertTrue($draft->isDraft());

        // Archiver refusé sur brouillon
        $archiveToken25 = $this->generateCsrfToken($client, 'archive_template_25');
        $client->request('POST', '/enseignant/modeles-portfolio/25/archiver', ['_token' => $archiveToken25]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/25');
        $crawlerArchiveDraft = $client->followRedirect();
        $this->assertStringContainsString(
            'Seul un modèle publié peut être archivé.',
            $crawlerArchiveDraft->filter('.alert-danger')->text()
        );
        $this->assertTrue($draft->isDraft());

        // Publier brouillon -> PUBLIE
        $client->request('POST', '/enseignant/modeles-portfolio/25/publier', ['_token' => $pubToken]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/25');
        $this->assertTrue($draft->isPublished());

        // Supprimer refusé sur PUBLIE
        $client->request('POST', '/enseignant/modeles-portfolio/25/supprimer', ['_token' => $delToken]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/25');
        $crawlerDelPublished = $client->followRedirect();
        $this->assertStringContainsString(
            'Seul un modèle en brouillon peut être supprimé.',
            $crawlerDelPublished->filter('.alert-danger')->text()
        );

        // Archiver PUBLIE -> ARCHIVE
        $archiveTokenAfterPub = $crawlerDelPublished
            ->filter('form[action$="/25/archiver"] input[name="_token"]')
            ->attr('value');
        $client->request('POST', '/enseignant/modeles-portfolio/25/archiver', [
            '_token' => $archiveTokenAfterPub,
        ]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/25');
        $this->assertTrue($draft->isArchived());

        // Supprimer refusé sur ARCHIVE
        $delToken23 = $this->generateCsrfToken($client, 'delete_template_23');
        $client->request('POST', '/enseignant/modeles-portfolio/23/supprimer', ['_token' => $delToken23]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/23');
        $crawlerDelArchived = $client->followRedirect();
        $this->assertStringContainsString(
            'Seul un modèle en brouillon peut être supprimé.',
            $crawlerDelArchived->filter('.alert-danger')->text()
        );

        // Cross-département -> 403
        $client->request('POST', '/enseignant/modeles-portfolio/24/publier', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/enseignant/modeles-portfolio/24/archiver', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/enseignant/modeles-portfolio/24/supprimer', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testInvalidCsrfAndForbiddenTransitionsNeverFlushOrRemove(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);
        $draft = $this->createTemplate(30, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);
        $published = $this->createTemplate(31, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturnMap([
            [30, $draft],
            [31, $published],
        ]);
        $repo->method('find')->willReturnMap([
            [30, $draft],
            [31, $published],
        ]);

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($editor);

        $em = $this->createConfiguredEntityManagerMock($usersRepo);
        $em->expects($this->never())->method('remove');
        $em->expects($this->never())->method('flush');

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo, $em, $usersRepo);

        // Initialise la session via GET
        $client->request('GET', '/enseignant/modeles-portfolio/30');
        $this->assertResponseIsSuccessful();

        $client->request('POST', '/enseignant/modeles-portfolio/30/publier', ['_token' => 'bad']);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/30');

        $client->request('POST', '/enseignant/modeles-portfolio/30/supprimer', ['_token' => 'bad']);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/30');

        $archiveDraftToken = $this->generateCsrfToken($client, 'archive_template_30');
        $client->request('POST', '/enseignant/modeles-portfolio/30/archiver', ['_token' => $archiveDraftToken]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/30');

        $deletePubToken = $this->generateCsrfToken($client, 'delete_template_31');
        $client->request('POST', '/enseignant/modeles-portfolio/31/supprimer', ['_token' => $deletePubToken]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/31');
    }

    public function testLifecycleActionsForbiddenForEvaluator(): void
    {
        $client = static::createClient();
        $evaluator = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EVALUATEUR);
        $published = $this->createTemplate(22, $this->deptInfo, PortfolioTemplateStatusEnum::PUBLIE);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturn($published);
        $repo->method('find')->willReturn($published);

        $this->setupContainerAndLogin($client, $evaluator, $this->deptInfo, $repo);

        $client->request('POST', '/enseignant/modeles-portfolio/22/publier', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/enseignant/modeles-portfolio/22/archiver', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/enseignant/modeles-portfolio/22/supprimer', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testAnonymousUserRedirectedToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/enseignant/modeles-portfolio');

        $this->assertResponseRedirects('/login');
    }

    public function testEditHappyPathNormalizesOrdersFlushesAndRedirects(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);
        $draft = $this->createTemplate(40, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturn($draft);

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($editor);

        $em = $this->createConfiguredEntityManagerMock($usersRepo);
        $em->expects($this->once())->method('flush');

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo, $em, $usersRepo);

        $crawler = $client->request('GET', '/enseignant/modeles-portfolio/40/modifier');
        $this->assertResponseIsSuccessful();
        $csrfToken = (string) $crawler->filter('input[name="portfolio_template[_token]"]')->attr('value');

        $client->request('POST', '/enseignant/modeles-portfolio/40/modifier', [
            'portfolio_template' => [
                'nom' => 'Modèle modifié',
                'description' => 'Nouvelle description',
                'sections' => [
                    [
                        'ordre' => '5',
                        'titre' => 'Seconde section',
                        'consigne' => 'Consigne B',
                    ],
                    [
                        'ordre' => '2',
                        'titre' => 'Première section',
                        'consigne' => 'Consigne A',
                    ],
                ],
                '_token' => $csrfToken,
            ],
        ]);

        $this->assertResponseRedirects('/enseignant/modeles-portfolio/40');
        $this->assertSame('Modèle modifié', $draft->getNom());
        $this->assertSame('Nouvelle description', $draft->getDescription());

        $orderedSections = $draft->getOrderedSections();
        $this->assertCount(2, $orderedSections);
        $this->assertSame(1, $orderedSections[0]->getOrdre());
        $this->assertSame('Première section', $orderedSections[0]->getTitre());
        $this->assertSame(2, $orderedSections[1]->getOrdre());
        $this->assertSame('Seconde section', $orderedSections[1]->getTitre());

        $showCrawler = $client->followRedirect();
        $this->assertStringContainsString(
            'Le modèle de portfolio a été mis à jour.',
            $showCrawler->filter('.alert-success')->text()
        );
    }

    public function testNotFoundReturns404OnAllSingleTemplateRoutes(): void
    {
        $client = static::createClient();
        $editor = $this->createTeacherUser($this->deptInfo, DepartementRoleEnum::EDITEUR);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturn(null);
        $repo->method('find')->willReturn(null);

        $this->setupContainerAndLogin($client, $editor, $this->deptInfo, $repo);

        $client->request('GET', '/enseignant/modeles-portfolio/999');
        $this->assertResponseStatusCodeSame(404);

        $client->request('GET', '/enseignant/modeles-portfolio/999/modifier');
        $this->assertResponseStatusCodeSame(404);

        $client->request('POST', '/enseignant/modeles-portfolio/999/publier', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(404);

        $client->request('POST', '/enseignant/modeles-portfolio/999/archiver', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(404);

        $client->request('POST', '/enseignant/modeles-portfolio/999/supprimer', ['_token' => 'x']);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAdminWithoutDepartementOnIndexAndPublishEmptyDraftRedirectsWithDanger(): void
    {
        $client = static::createClient();
        $admin = (new Users())
            ->setUsername('admin_nodept')
            ->setEmail('admin_nodept@univ.fr')
            ->setRoles(['ROLE_ADMIN'])
            ->setIsVerified(true);
        (new \ReflectionProperty(Users::class, 'id'))->setValue($admin, 900);

        $emptyDraft = $this->createTemplate(41, $this->deptInfo, PortfolioTemplateStatusEnum::BROUILLON, false);

        $repo = $this->createStub(PortfolioTemplateRepository::class);
        $repo->method('findOneWithDetails')->willReturn($emptyDraft);
        $repo->method('find')->willReturn($emptyDraft);

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($admin);

        $em = $this->createConfiguredEntityManagerMock($usersRepo);
        $em->expects($this->never())->method('flush');

        $this->setupContainerAndLogin($client, $admin, null, $repo, $em, $usersRepo);

        // 1. ROLE_ADMIN sans département actif -> 200 + alerte danger
        $crawler = $client->request('GET', '/enseignant/modeles-portfolio');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(
            'Aucun département actif trouvé pour afficher les modèles.',
            $crawler->filter('.alert-danger')->text()
        );

        // 2. Publication d'un brouillon vide avec CSRF valide -> redirection + flash danger, sans flush
        $publishToken = $this->generateCsrfToken($client, 'publish_template_41');
        $client->request('POST', '/enseignant/modeles-portfolio/41/publier', ['_token' => $publishToken]);
        $this->assertResponseRedirects('/enseignant/modeles-portfolio/41');

        $showCrawler = $client->followRedirect();
        $this->assertStringContainsString(
            'Un modèle doit contenir au moins une section avant d\'être publié.',
            $showCrawler->filter('.alert-danger')->text()
        );
    }
}
