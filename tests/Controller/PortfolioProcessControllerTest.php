<?php

namespace App\Tests\Controller;

use App\Classes\DataUserSession;
use App\Entity\Annee;
use App\Entity\Departement;
use App\Entity\Diplome;
use App\Entity\Etudiant;
use App\Entity\Portfolio;
use App\Entity\Semestre;
use App\Entity\Users;
use App\Repository\CvRepository;
use App\Repository\OrdrePageRepository;
use App\Repository\PortfolioRepository;
use App\Repository\UsersRepository;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PortfolioProcessControllerTest extends WebTestCase
{
    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
    private const PORTFOLIO_ID = 42;

    /** @var string[] */
    private array $tempFiles = [];

    /** @var string[] */
    private array $uploadedFiles = [];

    private bool $uploadDirExisted = false;
    private bool $filesDirExisted = false;
    private ?string $filesDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();

        $projectDir = dirname(__DIR__, 2);
        $this->uploadDirExisted = is_dir($projectDir . '/public/upload');
        $this->filesDirExisted = is_dir($projectDir . '/public/upload/files');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->tempFiles = [];

        foreach ($this->uploadedFiles as $file) {
            @unlink($file);
        }
        $this->uploadedFiles = [];

        if (null !== $this->filesDirectory) {
            clearstatcache(true, $this->filesDirectory);
            if (!$this->filesDirExisted && is_dir($this->filesDirectory)) {
                @rmdir($this->filesDirectory);
            }
            $uploadDir = dirname($this->filesDirectory);
            clearstatcache(true, $uploadDir);
            if (!$this->uploadDirExisted && is_dir($uploadDir)) {
                @rmdir($uploadDir);
            }
        }
        $this->filesDirectory = null;

        parent::tearDown();
    }

    private function createStudentUser(): Users
    {
        $departement = (new Departement())
            ->setId(1)
            ->setLibelle('INFO');

        $diplome = (new Diplome())
            ->setId(1)
            ->setLibelle('BUT Informatique');
        $diplome->setDepartement($departement);

        $annee = (new Annee())
            ->setId(1)
            ->setLibelle('BUT1')
            ->setDiplome($diplome);

        $semestre = (new Semestre())
            ->setId(1)
            ->setLibelle('S1')
            ->setAnnee($annee);

        $etudiant = (new Etudiant())
            ->setNom('Durand')
            ->setPrenom('Luc')
            ->setUsername('luc.durand');
        $etudiant->setId(1);
        $etudiant->setSemestre($semestre);

        $user = (new Users())
            ->setUsername('luc.durand')
            ->setEmail('luc.durand@test.fr')
            ->setRoles(['ROLE_ETUDIANT'])
            ->setIsVerified(true)
            ->setEtudiant($etudiant);
        (new \ReflectionProperty(Users::class, 'id'))->setValue($user, 20);

        return $user;
    }

    private function createPortfolio(Etudiant $etudiant): Portfolio
    {
        $portfolio = (new Portfolio())
            ->setEtudiant($etudiant)
            ->setIntitule('Portfolio existant')
            ->setDescription('Description existante')
            ->setBanniere('/files_directory/banniere.jpg')
            ->setVisibilite(false)
            ->setOptSearch(false);
        (new \ReflectionProperty(Portfolio::class, 'id'))->setValue($portfolio, self::PORTFOLIO_ID);

        return $portfolio;
    }

    private function setupStudentClient(PortfolioRepository $portfolioRepository): KernelBrowser
    {
        $client = static::createClient();
        $user = $this->createStudentUser();
        $etudiant = $user->getEtudiant();
        $departement = $etudiant?->getSemestre()?->getAnnee()?->getDiplome()?->getDepartement();

        $client->disableReboot();

        $usersRepo = $this->createStub(UsersRepository::class);
        $usersRepo->method('find')->willReturn($user);
        static::getContainer()->set(UsersRepository::class, $usersRepo);

        $metadataFactory = $this->createStub(ClassMetadataFactory::class);
        $metadataFactory->method('isTransient')->willReturnCallback(
            static fn (string $className): bool => !str_starts_with($className, 'App\\Entity\\')
        );
        $classMetadataCallback = function (): ClassMetadata {
            $metadata = $this->createStub(ClassMetadata::class);
            $metadata->method('getIdentifierFieldNames')->willReturn(['id']);
            $metadata->method('getTypeOfField')->willReturn('integer');
            $metadata->method('hasAssociation')->willReturn(false);
            $metadata->method('getIdentifierValues')->willReturnCallback(
                static fn (object $entity): array => [
                    'id' => method_exists($entity, 'getId') ? $entity->getId() : null,
                ]
            );

            return $metadata;
        };
        $metadataFactory->method('getMetadataFor')->willReturnCallback($classMetadataCallback);

        $em = $this->createStub(EntityManagerInterface::class);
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

        $dataUserSession = $this->createStub(DataUserSession::class);
        $dataUserSession->method('getDepartement')->willReturn($departement);
        $dataUserSession->method('getUser')->willReturn($user);
        $dataUserSession->method('getEtudiant')->willReturn($etudiant);
        $dataUserSession->method('getNotifications')->willReturn([]);
        static::getContainer()->set(DataUserSession::class, $dataUserSession);

        $ordrePageRepository = $this->createStub(OrdrePageRepository::class);
        $ordrePageRepository->method('findBy')->willReturn([]);
        static::getContainer()->set(OrdrePageRepository::class, $ordrePageRepository);

        $cvRepository = $this->createStub(CvRepository::class);
        $cvRepository->method('findBy')->willReturn([]);
        static::getContainer()->set(CvRepository::class, $cvRepository);

        static::getContainer()->set(PortfolioRepository::class, $portfolioRepository);

        $this->filesDirectory = (string) static::getContainer()->getParameter('files_directory');

        $client->loginUser($user);

        return $client;
    }

    private function createTempUpload(string $content, string $filename, string $mimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'process_banniere_');
        if (false === $path) {
            $this->fail('Impossible de créer le fichier temporaire de test.');
        }

        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $filename, $mimeType, null, true);
    }

    /**
     * @return string[]
     */
    private function listFilesDirectory(): array
    {
        if (null === $this->filesDirectory || !is_dir($this->filesDirectory)) {
            return [];
        }

        $entries = scandir($this->filesDirectory);
        if (false === $entries) {
            return [];
        }

        $files = array_values(array_diff($entries, ['.', '..']));
        sort($files);

        return $files;
    }

    /**
     * @return array<string, string>
     */
    private function buildValidFormData(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', '/etudiant/portfolio/process/step/' . self::PORTFOLIO_ID . '?step=portfolio');
        $this->assertResponseIsSuccessful();

        $csrfToken = (string) $crawler->filter('input[name="portfolio[_token]"]')->attr('value');

        return [
            'intitule' => 'Portfolio modifié',
            'description' => 'Description modifiée',
            'visibilite' => '0',
            'optSearch' => '0',
            '_token' => $csrfToken,
        ];
    }

    public function testSavePortfolioAvecBanniereInvalideRetourneJson500SansSauvegarder(): void
    {
        $user = $this->createStudentUser();
        $portfolio = $this->createPortfolio($user->getEtudiant());
        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);
        $portfolioRepo->method('findBy')->willReturn([]);
        $portfolioRepo->expects($this->never())->method('save');

        $client = $this->setupStudentClient($portfolioRepo);
        $formData = $this->buildValidFormData($client);
        $filesBefore = $this->listFilesDirectory();

        $uploadedFile = $this->createTempUpload('contenu texte non image', 'document.txt', 'text/plain');

        $client->request(
            'POST',
            '/etudiant/portfolio/process/step/' . self::PORTFOLIO_ID . '?step=savePortfolio',
            ['portfolio' => $formData],
            ['portfolio' => ['banniere' => $uploadedFile]]
        );

        $this->assertResponseStatusCodeSame(500);
        $response = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertIsArray($response);
        $this->assertFalse($response['success']);
        $this->assertSame('banniere', $response['errors'][0]['field']);
        $this->assertSame(
            'L\'image doit être au format jpg, jpeg, png, gif, svg ou webp',
            $response['errors'][0]['message']
        );
        $this->assertSame('/files_directory/banniere.jpg', $portfolio->getBanniere());
        $this->assertSame($filesBefore, $this->listFilesDirectory());
    }

    public function testSavePortfolioAvecBanniereValideDeplaceFichierEtSauvegarde(): void
    {
        $user = $this->createStudentUser();
        $portfolio = $this->createPortfolio($user->getEtudiant());

        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);
        $portfolioRepo->method('findBy')->willReturn([]);
        $portfolioRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Portfolio $savedPortfolio, bool $flush): void {
                $banniere = $savedPortfolio->getBanniere();
                if (is_string($banniere) && str_starts_with($banniere, '/upload/files/') && null !== $this->filesDirectory) {
                    $this->uploadedFiles[] = $this->filesDirectory . '/' . basename($banniere);
                }

                $this->assertTrue($flush);
            });

        $client = $this->setupStudentClient($portfolioRepo);
        $formData = $this->buildValidFormData($client);

        $pngContent = base64_decode(self::VALID_PNG_BASE64, true);
        $this->assertIsString($pngContent);
        $uploadedFile = $this->createTempUpload($pngContent, 'banniere.png', 'image/png');

        $client->request(
            'POST',
            '/etudiant/portfolio/process/step/' . self::PORTFOLIO_ID . '?step=savePortfolio',
            ['portfolio' => $formData],
            ['portfolio' => ['banniere' => $uploadedFile]]
        );

        $banniere = $portfolio->getBanniere();
        $this->assertIsString($banniere);
        $this->assertStringStartsWith('/upload/files/', $banniere);
        $this->assertStringEndsWith('.png', $banniere);

        $movedFilePath = $this->filesDirectory . '/' . basename($banniere);
        $this->assertFileExists($movedFilePath);
        $this->assertStringEqualsFile($movedFilePath, $pngContent);

        $this->assertResponseRedirects();
        $this->assertStringContainsString('step=portfolio', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testDeleteBanniereNeSupprimePasBanniereParDefautLegacy(): void
    {
        $user = $this->createStudentUser();
        $portfolio = $this->createPortfolio($user->getEtudiant());
        $portfolio->setBanniere('/upload/files/banniere.jpg');

        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);
        $portfolioRepo->method('findBy')->willReturn([]);
        $portfolioRepo->expects($this->once())->method('save')->with($portfolio, true);

        $client = $this->setupStudentClient($portfolioRepo);
        $this->assertNotNull($this->filesDirectory);

        if (!is_dir($this->filesDirectory)) {
            mkdir($this->filesDirectory, 0777, true);
        }

        $defaultBannerPath = $this->filesDirectory . '/banniere.jpg';
        $createdTempDefaultBanner = false;
        if (!is_file($defaultBannerPath)) {
            file_put_contents($defaultBannerPath, 'default-banner');
            $this->uploadedFiles[] = $defaultBannerPath;
            $createdTempDefaultBanner = true;
        }

        $client->request('GET', '/etudiant/portfolio/process/step/' . self::PORTFOLIO_ID . '?step=deleteBanniere');

        $this->assertResponseRedirects();
        $this->assertSame('/files_directory/banniere.jpg', $portfolio->getBanniere());
        $this->assertFileExists($defaultBannerPath);
        if ($createdTempDefaultBanner) {
            $this->assertStringEqualsFile($defaultBannerPath, 'default-banner');
        }
    }
}
