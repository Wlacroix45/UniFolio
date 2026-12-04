<?php

namespace App\Tests\Twig;

use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

class AppExtensionTest extends KernelTestCase
{
    private function nettoyer(string $html): string
    {
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        return $twig->createTemplate("{{ html|sanitize_html('texte_etudiant') }}")->render(['html' => $html]);
    }

    public function testLeTexteEtudiantPerdScriptsEtAttributs(): void
    {
        $html = $this->nettoyer(
            '<p onclick="x()">Été <strong>réussi</strong></p><script>alert(1)</script><img src=x onerror=alert(1)>'
        );

        $this->assertStringContainsString('<p>Été <strong>réussi</strong></p>', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('onerror', $html);
    }

    public function testSeulsLesLiensSursSontConserves(): void
    {
        $extension = new AppExtension();

        $this->assertNull($extension->urlSure('javascript:alert(1)'));
        $this->assertNull($extension->urlSure('data:text/html,x'));
        $this->assertSame('https://www.example.org', $extension->urlSure('www.example.org'));
        $this->assertSame('files-directory/a.png', $extension->urlSure('files-directory/a.png'));
        $this->assertStringNotContainsString('javascript', $this->nettoyer('<a href="javascript:alert(1)">x</a>'));
    }
}
