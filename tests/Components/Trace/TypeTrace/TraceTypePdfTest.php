<?php

namespace App\Tests\Components\Trace\TypeTrace;

use App\Components\Trace\TraceRegistry;
use App\Components\Trace\TypeTrace\TraceTypePdf;
use App\Entity\Trace;
use App\Repository\TraceRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class TraceTypePdfTest extends TestCase
{
    private const MINIMAL_PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private string $uploadDir = '';

    /** @var string[] */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploadDir = sys_get_temp_dir() . '/unifolio_trace_pdf_' . bin2hex(random_bytes(8));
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
        $path = tempnam(sys_get_temp_dir(), 'trace_pdf_');
        if (false === $path) {
            $this->fail('Impossible de créer le fichier temporaire de test.');
        }

        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $filename, $mimeType, null, true);
    }

    public function testSaveDeplacePdfValideDansFilesDirectoryEtEnregistreChemin(): void
    {
        $traceRepo = $this->createMock(TraceRepository::class);
        $traceRepo->expects($this->once())->method('save');

        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypePdf($traceRepo, $params);

        $uploadedFile = $this->createTempUpload(self::MINIMAL_PDF, 'document.pdf', 'application/pdf');

        $trace = new Trace();
        $result = $service->save($this->createFormStub([$uploadedFile]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertSame(['success' => true], $result);
        $contenu = $trace->getContenu();
        $this->assertIsArray($contenu);
        $this->assertCount(1, $contenu);
        $this->assertStringStartsWith('/upload/files/', $contenu[0]);
        $this->assertStringEndsWith('.pdf', $contenu[0]);

        $movedFile = $this->uploadDir . '/' . basename($contenu[0]);
        $this->assertFileExists($movedFile);
        $this->assertStringEqualsFile($movedFile, self::MINIMAL_PDF);
    }

    public function testSaveRejetteFormatNonPdf(): void
    {
        $traceRepo = $this->createMock(TraceRepository::class);
        $traceRepo->expects($this->never())->method('save');

        $traceRegistry = $this->createStub(TraceRegistry::class);
        $params = new ParameterBag(['files_directory' => $this->uploadDir]);
        $service = new TraceTypePdf($traceRepo, $params);

        $uploadedFile = $this->createTempUpload('texte brut', 'note.txt', 'text/plain');

        $trace = new Trace();
        $result = $service->save($this->createFormStub([$uploadedFile]), $trace, $traceRepo, $traceRegistry, null);

        $this->assertFalse($result['success']);
        $this->assertSame('Le fichier n\'est pas au bon format', $result['error']);
    }
}
