<?php

namespace App\Tests\Command;

use App\Command\CreateAdminCommand;
use App\Entity\Users;
use App\Repository\UsersRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class CreateAdminCommandTest extends TestCase
{
    private function tester(UsersRepository $repository): CommandTester
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(static fn (Users $u, string $p): string => 'hash:' . $p);

        return new CommandTester(new CreateAdminCommand($repository, $hasher));
    }

    public function testCreeAdmin(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $saved = null;
        $repository->expects($this->once())->method('save')
            ->willReturnCallback(function (Users $u, bool $flush) use (&$saved): void {
                $this->assertTrue($flush);
                $saved = $u;
            });

        $tester = $this->tester($repository);
        $tester->setInputs(['motdepasse-solide', 'motdepasse-solide']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => ' admin ', '--email' => 'admin@x.fr']));
        $this->assertInstanceOf(Users::class, $saved);
        $this->assertSame('admin', $saved->getUsername());
        $this->assertSame('admin@x.fr', $saved->getEmail());
        $this->assertContains('ROLE_ADMIN', $saved->getRoles());
        $this->assertTrue($saved->getIsVerified());
        $this->assertSame('hash:motdepasse-solide', $saved->getPassword());
        $this->assertNull($saved->getEnseignant());
    }

    public function testMotDePasseTropCourtRedemande(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $repository->expects($this->once())->method('save');

        $tester = $this->tester($repository);
        $tester->setInputs(['court', 'motdepasse-solide', 'motdepasse-solide']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => 'admin']));
        $this->assertStringContainsString('12 caractères minimum', $tester->getDisplay());
    }

    public function testConfirmationDifferente(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $tester = $this->tester($repository);
        $tester->setInputs(['motdepasse-solide', 'autre-motdepasse']);

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'admin']));
        $this->assertStringContainsString('ne correspondent pas', $tester->getDisplay());
    }

    public function testCompteExistant(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->with(['username' => 'admin'])->willReturn(new Users());
        $repository->expects($this->never())->method('save');

        $tester = $this->tester($repository);

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'admin']));
        $this->assertStringContainsString('existe déjà', $tester->getDisplay());
    }

    public function testEmailInvalide(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->expects($this->never())->method('save');

        $tester = $this->tester($repository);

        $this->assertSame(Command::INVALID, $tester->execute(['username' => 'admin', '--email' => 'pas-un-mail']));
    }

    public function testNonInteractifLitLaVariable(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $saved = null;
        $repository->expects($this->once())->method('save')
            ->willReturnCallback(function (Users $u) use (&$saved): void {
                $saved = $u;
            });

        putenv('ADMIN_PASSWORD=motdepasse-solide');
        try {
            $code = $this->tester($repository)->execute(['username' => 'admin'], ['interactive' => false]);
        } finally {
            putenv('ADMIN_PASSWORD');
        }

        $this->assertSame(Command::SUCCESS, $code);
        $this->assertSame('hash:motdepasse-solide', $saved->getPassword());
    }

    public function testNonInteractifSansVariable(): void
    {
        $repository = $this->createMock(UsersRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $repository->expects($this->never())->method('save');

        putenv('ADMIN_PASSWORD');
        $tester = $this->tester($repository);

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'admin'], ['interactive' => false]));
        $this->assertStringContainsString('Mot de passe trop court', $tester->getDisplay());
    }
}
