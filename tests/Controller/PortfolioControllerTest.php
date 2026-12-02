<?php

namespace App\Tests\Controller;

use App\Classes\DataUserSession;
use App\Components\Trace\TypeTrace\TraceTypeImage;
use App\Entity\Annee;
use App\Entity\Departement;
use App\Entity\Diplome;
use App\Entity\Etudiant;
use App\Entity\OrdreTrace;
use App\Entity\Page;
use App\Entity\Portfolio;
use App\Entity\Semestre;
use App\Entity\Trace;
use App\Entity\Users;
use App\Repository\OrdreTraceRepository;
use App\Repository\PortfolioRepository;
use App\Repository\UsersRepository;
use Doctrine\Bundle\DoctrineBundle\Registry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PortfolioControllerTest extends WebTestCase
{
    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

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

        static::getContainer()->set(PortfolioRepository::class, $portfolioRepository);

        $this->filesDirectory = (string) static::getContainer()->getParameter('files_directory');

        $client->loginUser($user);

        return $client;
    }

    private function createTempUpload(string $content, string $filename, string $mimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'portfolio_banniere_');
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
    private function buildValidFormData(
        KernelBrowser $client,
        bool $visibilite = false,
        bool $optSearch = false,
    ): array {
        $crawler = $client->request('GET', '/etudiant/portfolio/new');
        $this->assertResponseIsSuccessful();

        $visibiliteValue = $visibilite ? '1' : '0';
        $optSearchValue = $optSearch ? '1' : '0';

        $this->assertSame(
            1,
            $crawler->filter(sprintf('input[name="portfolio[visibilite]"][value="%s"]', $visibiliteValue))->count()
        );
        $this->assertSame(
            1,
            $crawler->filter(sprintf('input[name="portfolio[optSearch]"][value="%s"]', $optSearchValue))->count()
        );

        $csrfToken = (string) $crawler->filter('input[name="portfolio[_token]"]')->attr('value');

        return [
            'intitule' => 'Mon portfolio de test',
            'description' => 'Description de test',
            'visibilite' => $visibiliteValue,
            'optSearch' => $optSearchValue,
            '_token' => $csrfToken,
        ];
    }

    public function testCreationPortfolioSansBanniereConserveBanniereParDefaut(): void
    {
        $savedPortfolio = null;
        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Portfolio $portfolio, bool $flush) use (&$savedPortfolio): void {
                $this->assertTrue($flush);
                (new \ReflectionProperty(Portfolio::class, 'id'))->setValue($portfolio, 99);
                $savedPortfolio = $portfolio;
            });

        $client = $this->setupStudentClient($portfolioRepo);
        $formData = $this->buildValidFormData($client);

        $client->request('POST', '/etudiant/portfolio/new', [
            'portfolio' => $formData,
        ]);

        $this->assertInstanceOf(Portfolio::class, $savedPortfolio);
        $this->assertSame('/files_directory/banniere.jpg', $savedPortfolio->getBanniere());
        $this->assertResponseRedirects('/etudiant/portfolio/process/?id=99');
    }

    public function testCreationPortfolioAvecBanniereValideDeplaceFichierEtEnregistreChemin(): void
    {
        $savedPortfolio = null;
        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Portfolio $portfolio, bool $flush) use (&$savedPortfolio): void {
                $banniere = $portfolio->getBanniere();
                if (is_string($banniere) && str_starts_with($banniere, '/upload/files/') && null !== $this->filesDirectory) {
                    $this->uploadedFiles[] = $this->filesDirectory . '/' . basename($banniere);
                }

                $this->assertTrue($flush);
                (new \ReflectionProperty(Portfolio::class, 'id'))->setValue($portfolio, 100);
                $savedPortfolio = $portfolio;
            });

        $client = $this->setupStudentClient($portfolioRepo);
        $formData = $this->buildValidFormData($client);

        $pngContent = base64_decode(self::VALID_PNG_BASE64, true);
        $this->assertIsString($pngContent);
        $uploadedFile = $this->createTempUpload($pngContent, 'banniere.png', 'image/png');

        $client->request(
            'POST',
            '/etudiant/portfolio/new',
            ['portfolio' => $formData],
            ['portfolio' => ['banniere' => $uploadedFile]]
        );

        $this->assertInstanceOf(Portfolio::class, $savedPortfolio);
        $banniere = $savedPortfolio->getBanniere();
        $this->assertIsString($banniere);
        $this->assertStringStartsWith('/upload/files/', $banniere);
        $this->assertStringEndsWith('.png', $banniere);

        $movedFilePath = $this->filesDirectory . '/' . basename($banniere);
        $this->assertFileExists($movedFilePath);
        $this->assertStringEqualsFile($movedFilePath, $pngContent);

        $this->assertResponseRedirects('/etudiant/portfolio/process/?id=100');
    }

    public function testCreationPortfolioAvecBanniereInvalideBloqueEnregistrement(): void
    {
        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->expects($this->never())->method('save');

        $client = $this->setupStudentClient($portfolioRepo);
        $formData = $this->buildValidFormData($client);
        $filesBefore = $this->listFilesDirectory();

        $uploadedFile = $this->createTempUpload('contenu texte non image', 'document.txt', 'text/plain');

        $client->request(
            'POST',
            '/etudiant/portfolio/new',
            ['portfolio' => $formData],
            ['portfolio' => ['banniere' => $uploadedFile]]
        );

        $this->assertResponseStatusCodeSame(200);
        $this->assertSelectorTextContains(
            '.alert-danger',
            'L\'image doit être au format jpg, jpeg, png, gif, svg ou webp'
        );
        $this->assertSame($filesBefore, $this->listFilesDirectory());
    }

    private function createOwnedPortfolio(Users $user, int $id, string $banniere): Portfolio
    {
        $portfolio = (new Portfolio())
            ->setEtudiant($user->getEtudiant())
            ->setIntitule('Portfolio existant')
            ->setBanniere($banniere);
        (new \ReflectionProperty(Portfolio::class, 'id'))->setValue($portfolio, $id);

        return $portfolio;
    }

    private function ensureFilesDirectory(): string
    {
        $directory = (string) static::getContainer()->getParameter('files_directory');
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        return $directory;
    }

    public function testSuppressionPortfolioAvecBannierePersonnaliseeSupprimeFichierEtRedirige(): void
    {
        $user = $this->createStudentUser();
        $filename = bin2hex(random_bytes(8)) . '.png';
        $portfolio = $this->createOwnedPortfolio($user, 10, '/upload/files/' . $filename);

        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);
        $portfolioRepo->expects($this->once())->method('remove')->with($portfolio, true);

        $client = $this->setupStudentClient($portfolioRepo);
        $filePath = $this->ensureFilesDirectory() . '/' . $filename;
        $this->uploadedFiles[] = $filePath;
        file_put_contents($filePath, 'contenu image');

        $client->request('GET', '/etudiant/portfolio/delete/10');

        $this->assertFileDoesNotExist($filePath);
        $this->assertResponseRedirects('/etudiant/portfolio');
    }

    public function testSuppressionPortfolioAvecBanniereParDefautNePlantePas(): void
    {
        $user = $this->createStudentUser();
        $portfolio = $this->createOwnedPortfolio($user, 11, '/files_directory/banniere.jpg');

        $portfolioRepo = $this->createMock(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);
        $portfolioRepo->expects($this->once())->method('remove')->with($portfolio, true);

        $client = $this->setupStudentClient($portfolioRepo);

        $client->request('GET', '/etudiant/portfolio/delete/11');

        $this->assertResponseRedirects('/etudiant/portfolio');
    }

    public function testExportPortfolioAvecTraceImageEncodeImageDepuisFilesDirectory(): void
    {
        $user = $this->createStudentUser();
        $portfolio = $this->createOwnedPortfolio($user, 12, '/files_directory/banniere.jpg');

        $filename = bin2hex(random_bytes(8)) . '.svg';
        $trace = (new Trace())
            ->setTitre('Trace image')
            ->setLegende('Légende')
            ->setTypeTrace(TraceTypeImage::class)
            ->setContenu(['/upload/files/' . $filename]);

        $page = (new Page())->setIntitule('Page 1');
        $portfolio->addPage($page);

        $ordreTrace = (new OrdreTrace())->setTrace($trace)->setPage($page);

        $portfolioRepo = $this->createStub(PortfolioRepository::class);
        $portfolioRepo->method('findOneBy')->willReturn($portfolio);

        $ordreTraceRepo = $this->createStub(OrdreTraceRepository::class);
        $ordreTraceRepo->method('findBy')->willReturn([$ordreTrace]);

        $client = $this->setupStudentClient($portfolioRepo);
        static::getContainer()->set(OrdreTraceRepository::class, $ordreTraceRepo);

        $filePath = $this->ensureFilesDirectory() . '/' . $filename;
        $this->uploadedFiles[] = $filePath;
        $svgContent = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10">'
            . '<rect width="10" height="10" fill="#965da2"/></svg>';
        file_put_contents($filePath, $svgContent);

        $client->request('GET', '/portfolio/export/12');

        $this->assertResponseStatusCodeSame(200);
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->assertIsArray($trace->contenuBase64);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $trace->contenuBase64[0]);
        $this->assertSame($svgContent, base64_decode(substr($trace->contenuBase64[0], strlen('data:image/svg+xml;base64,')), true));
    }
}
