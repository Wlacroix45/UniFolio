<?php

namespace App\Tests\Controller\Admin;

use App\Controller\Admin\ApcNiveauCrudController;
use App\Controller\Admin\Trait\VerrouOrebutTrait;
use App\Entity\ApcNiveau;
use App\Entity\Departement;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class VerrouOrebutTraitTest extends TestCase
{
    public function testEstElementOrebut(): void
    {
        $this->assertFalse(VerrouOrebutTrait::estElementOrebut(null));
        $this->assertFalse(VerrouOrebutTrait::estElementOrebut(new Departement()));
        $this->assertFalse(VerrouOrebutTrait::estElementOrebut(new ApcNiveau()));
        $this->assertTrue(VerrouOrebutTrait::estElementOrebut((new ApcNiveau())->setOrebutId(42)));
    }

    public function testSuppressionRefuseePourElementOrebut(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('remove');

        $this->expectException(AccessDeniedHttpException::class);
        (new ApcNiveauCrudController())->deleteEntity($em, (new ApcNiveau())->setOrebutId(42));
    }

    public function testSuppressionAutoriseePourElementLocal(): void
    {
        $niveau = new ApcNiveau();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('remove')->with($niveau);
        $em->expects($this->once())->method('flush');

        (new ApcNiveauCrudController())->deleteEntity($em, $niveau);
    }
}
