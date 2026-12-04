<?php

namespace App\Tests\Repository;

use App\Entity\Departement;
use App\Exception\ImportErrorType;
use App\Exception\ImportException;
use App\Repository\DepartementRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DepartementRepositoryTest extends TestCase
{
    private DepartementRepository&MockObject $repository;

    protected function setUp(): void
    {
        $this->repository = $this->createPartialMock(DepartementRepository::class, ['find', 'findOneBy', 'findBy']);
    }

    public function testValeurVide(): void
    {
        $this->repository->expects($this->never())->method('findOneBy');

        $this->assertNull($this->repository->findOneByIdentifiant('  '));
    }

    public function testParId(): void
    {
        $departement = new Departement();
        $this->repository->expects($this->once())->method('find')->with(12)->willReturn($departement);
        $this->repository->expects($this->never())->method('findOneBy');

        $this->assertSame($departement, $this->repository->findOneByIdentifiant('12'));
    }

    public function testIdInconnuNeChercheNiSigleNiLibelle(): void
    {
        $this->repository->method('find')->willReturn(null);
        $this->repository->expects($this->never())->method('findOneBy');
        $this->repository->expects($this->never())->method('findBy');

        $this->assertNull($this->repository->findOneByIdentifiant('99'));
    }

    public function testParSigle(): void
    {
        $departement = (new Departement())->setSigle('MMI')->setLibelle('Métiers du multimédia et de l\'Internet');
        $this->repository->expects($this->once())->method('findOneBy')->with(['sigle' => 'MMI'])->willReturn($departement);
        $this->repository->expects($this->never())->method('findBy');

        $this->assertSame($departement, $this->repository->findOneByIdentifiant(' MMI '));
    }

    public function testParLibelle(): void
    {
        $departement = (new Departement())->setSigle('MMI')->setLibelle('Métiers du multimédia et de l\'Internet');
        $this->repository->method('findOneBy')->willReturn(null);
        $this->repository->expects($this->once())->method('findBy')
            ->with(['libelle' => 'Métiers du multimédia et de l\'Internet'])
            ->willReturn([$departement]);

        $this->assertSame($departement, $this->repository->findOneByIdentifiant('Métiers du multimédia et de l\'Internet'));
    }

    public function testLibelleEnDouble(): void
    {
        $this->repository->method('findOneBy')->willReturn(null);
        $this->repository->method('findBy')->willReturn([new Departement(), new Departement()]);

        try {
            $this->repository->findOneByIdentifiant('Informatique');
            $this->fail('exception attendue');
        } catch (ImportException $e) {
            $this->assertSame(ImportErrorType::DonneesInvalides, $e->getType());
        }
    }

    public function testIntrouvable(): void
    {
        $this->repository->method('findOneBy')->willReturn(null);
        $this->repository->method('findBy')->willReturn([]);

        $this->assertNull($this->repository->findOneByIdentifiant('INCONNU'));
    }
}
