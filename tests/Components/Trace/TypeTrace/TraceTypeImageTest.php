<?php

namespace App\Tests\Components\Trace\TypeTrace;

use App\Components\Trace\TraceRegistry;
use App\Components\Trace\TypeTrace\TraceTypeImage;
use App\Entity\Trace;
use App\Repository\TraceRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class TraceTypeImageTest extends TestCase
{
    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private string $uploadDir = '';

    /** @var string[] */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploadDir = sys_get_temp_dir() . '/unifolio_trace_image_' . bin2hex(random_bytes(8));
        mkdir($this->uploadDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        if ('' !== $this->uploadDir && is_dir($this->uploadDir)) {
            $entries = scandir($this->uploadDir);
            if (false !== $entries) {
                foreach ($entries as $entry) {
                    if ('.' === $entry || '..' === $entry) {
                        continue;
                    }
                    @unlink($this->uploadDir . '/' . $entry);
                }
            }
            @rmdir($this->uploadDir);
        }

        parent::tearDown();
    }

    /**
     * @param UploadedFile[]|null $files
     */
    private function createFormStub(?array $files): FormInterface
    {
        $contenuField = $this->createStub(FormInterface::class);
        $contenuField->method('getData')->willReturn($files);

        $form = $this->createStub(FormInterface::class);
        $form->method('offsetGet')->willReturn($contenuField);

        return $form;
    }

    private function createTempUpload(string $content, string $filename, string $mimeType): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'trace_img_');
        if (false === $path) {
            $this->fail('Impossible de créer le fichier temporaire de test.');
        }

        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $filename, $mimeType, null, true);
    }

    public function testSaveDeplaceImageValideDansFilesDirectoryEtEnregistreChemin(): void
    {
        $traceRepo = $this->createStub(TraceRepository::class);
        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypeImage($traceRepo, $params);

        $pngContent = base64_decode(self::VALID_PNG_BASE64, true);
        $this->assertIsString($pngContent);
        $uploadedFile = $this->createTempUpload($pngContent, 'photo.png', 'image/png');

        $trace = new Trace();
        $result = $service->save($this->createFormStub([$uploadedFile]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertSame(['success' => true], $result);
        $contenu = $trace->getContenu();
        $this->assertIsArray($contenu);
        $this->assertCount(1, $contenu);
        $this->assertStringStartsWith('/upload/files/', $contenu[0]);
        $this->assertStringEndsWith('.png', $contenu[0]);

        $movedFile = $this->uploadDir . '/' . basename($contenu[0]);
        $this->assertFileExists($movedFile);
        $this->assertStringEqualsFile($movedFile, $pngContent);
    }

    public function testSaveRejetteExtensionInvalide(): void
    {
        $traceRepo = $this->createStub(TraceRepository::class);
        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypeImage($traceRepo, $params);

        $uploadedFile = $this->createTempUpload('texte brut', 'note.txt', 'text/plain');

        $trace = new Trace();
        $result = $service->save($this->createFormStub([$uploadedFile]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('bon format', $result['error']);
    }

    public function testSaveRejetteFichierSuperieurA2Mo(): void
    {
        $traceRepo = $this->createStub(TraceRepository::class);
        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypeImage($traceRepo, $params);

        $largeFile = $this->createStub(UploadedFile::class);
        $largeFile->method('getSize')->willReturn(3 * 1024 * 1024);

        $trace = new Trace();
        $result = $service->save($this->createFormStub([$largeFile]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertFalse($result['success']);
        $this->assertSame('Le fichier doit faire 2mo maximum', $result['error']);
    }

    public function testSaveRejetteContenuVide(): void
    {
        $traceRepo = $this->createStub(TraceRepository::class);
        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypeImage($traceRepo, $params);

        $trace = new Trace();
        $result = $service->save($this->createFormStub([]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertFalse($result['success']);
        $this->assertSame('Veuillez ajouter un fichier', $result['error']);
    }
}
