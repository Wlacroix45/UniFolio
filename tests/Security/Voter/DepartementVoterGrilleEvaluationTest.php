<?php

namespace App\Tests\Security\Voter;

use App\Classes\DataUserSession;
use App\Entity\Departement;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Evaluation;
use App\Entity\GrilleEvaluation;
use App\Entity\Users;
use App\Enum\DepartementRoleEnum;
use App\Enum\EvaluationGrilleStatutEnum;
use App\Security\Voter\DepartementVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class DepartementVoterGrilleEvaluationTest extends TestCase
{
    private DepartementVoter $voter;

    protected function setUp(): void
    {
        $dataUserSession = $this->createStub(DataUserSession::class);
        $this->voter = new DepartementVoter($dataUserSession);
    }

    public function testAdminATousLesDroitsSurGrilleEtEvaluation(): void
    {
        $admin = $this->createStub(Users::class);
        $admin->method('getRoles')->willReturn(['ROLE_ADMIN']);

        $grille = new GrilleEvaluation();
        $evaluation = new Evaluation();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, DepartementVoter::EDIT, $grille));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, DepartementVoter::EVALUATE, $evaluation));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($admin, DepartementVoter::VIEW, $evaluation));
    }

    public function testEditeurPeutEditerGrilleDeSonDepartementMaisPasAutreDepartement(): void
    {
        $deptA = $this->creerDepartement(1);
        $deptB = $this->creerDepartement(2);

        $editeur = $this->creerEnseignantUser($deptA, DepartementRoleEnum::EDITEUR);

        $grilleA = $this->creerGrille($deptA, false);
        $grilleB = $this->creerGrille($deptB, false);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($editeur, DepartementVoter::EDIT, $grilleA));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($editeur, DepartementVoter::EDIT, $grilleB));
    }

    public function testEvaluateurPeutEvaluerMaisPasEditerUneGrille(): void
    {
        $deptA = $this->creerDepartement(1);
        $evaluateur = $this->creerEnseignantUser($deptA, DepartementRoleEnum::EVALUATEUR);

        $grille = $this->creerGrille($deptA, false);
        $evaluation = (new Evaluation())->setDepartement($deptA);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($evaluateur, DepartementVoter::EVALUATE, $evaluation));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($evaluateur, DepartementVoter::VIEW, $grille));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($evaluateur, DepartementVoter::EDIT, $grille));
    }

    public function testGrillePubliqueVisibleParToutEnseignantMaisNonEditableHorsDepartement(): void
    {
        $deptA = $this->creerDepartement(1);
        $deptB = $this->creerDepartement(2);

        $enseignantDeptB = $this->creerEnseignantUser($deptB, DepartementRoleEnum::EDITEUR);
        $grillePubliqueDeptA = $this->creerGrille($deptA, true);
        $grillePriveeDeptA = $this->creerGrille($deptA, false);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($enseignantDeptB, DepartementVoter::VIEW, $grillePubliqueDeptA));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($enseignantDeptB, DepartementVoter::EDIT, $grillePubliqueDeptA));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($enseignantDeptB, DepartementVoter::VIEW, $grillePriveeDeptA));
    }

    public function testEtudiantNePeutJamaisVoirUneGrilleMemePublique(): void
    {
        $deptA = $this->creerDepartement(1);
        $etudiant = $this->creerEtudiant(10);
        $userEtudiant = $this->creerEtudiantUser($etudiant);

        $grillePublique = $this->creerGrille($deptA, true);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($userEtudiant, DepartementVoter::VIEW, $grillePublique));
    }

    public function testEtudiantVoitUniquementSesPropresEvaluationsValidees(): void
    {
        $deptA = $this->creerDepartement(1);
        $etudiant1 = $this->creerEtudiant(10);
        $etudiant2 = $this->creerEtudiant(20);
        $userEtudiant1 = $this->creerEtudiantUser($etudiant1);

        $evalValidee = (new Evaluation())
            ->setDepartement($deptA)
            ->setEtudiant($etudiant1)
            ->setStatut(EvaluationGrilleStatutEnum::VALIDEE);

        $evalBrouillon = (new Evaluation())
            ->setDepartement($deptA)
            ->setEtudiant($etudiant1)
            ->setStatut(EvaluationGrilleStatutEnum::EN_COURS);

        $evalAutreEtudiant = (new Evaluation())
            ->setDepartement($deptA)
            ->setEtudiant($etudiant2)
            ->setStatut(EvaluationGrilleStatutEnum::VALIDEE);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($userEtudiant1, DepartementVoter::VIEW, $evalValidee));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($userEtudiant1, DepartementVoter::VIEW, $evalBrouillon));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($userEtudiant1, DepartementVoter::VIEW, $evalAutreEtudiant));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($userEtudiant1, DepartementVoter::EVALUATE, $evalValidee));
    }

    private function vote(Users $user, string $attribute, mixed $subject): int
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $this->voter->vote($token, $subject, [$attribute]);
    }

    private function creerDepartement(int $id): Departement
    {
        $dept = $this->createStub(Departement::class);
        $dept->method('getId')->willReturn($id);

        return $dept;
    }

    private function creerEtudiant(int $id): Etudiant
    {
        $etudiant = $this->createStub(Etudiant::class);
        $etudiant->method('getId')->willReturn($id);

        return $etudiant;
    }

    private function creerGrille(Departement $dept, bool $publique): GrilleEvaluation
    {
        $grille = $this->createStub(GrilleEvaluation::class);
        $grille->method('getDepartement')->willReturn($dept);
        $grille->method('isPublique')->willReturn($publique);

        return $grille;
    }

    private function creerEnseignantUser(Departement $deptAutorise, DepartementRoleEnum $role): Users
    {
        $user = $this->createStub(Users::class);
        $user->method('getRoles')->willReturn(['ROLE_ENSEIGNANT']);
        $user->method('getEnseignant')->willReturn($this->createStub(Enseignant::class));
        $user->method('getEtudiant')->willReturn(null);

        $user->method('getRoleForDepartement')->willReturnCallback(
            static fn (Departement $d): ?DepartementRoleEnum => $d->getId() === $deptAutorise->getId() ? $role : null
        );

        $user->method('hasRoleInDepartement')->willReturnCallback(
            static function (Departement $d, DepartementRoleEnum $requis) use ($deptAutorise, $role): bool {
                if ($d->getId() !== $deptAutorise->getId()) {
                    return false;
                }

                return $role === DepartementRoleEnum::EDITEUR || $role === $requis;
            }
        );

        return $user;
    }

    private function creerEtudiantUser(Etudiant $etudiant): Users
    {
        $user = $this->createStub(Users::class);
        $user->method('getRoles')->willReturn(['ROLE_ETUDIANT']);
        $user->method('getEtudiant')->willReturn($etudiant);
        $user->method('getEnseignant')->willReturn(null);
        $user->method('getDepartements')->willReturn([]);
        $user->method('hasRoleInDepartement')->willReturn(false);

        return $user;
    }
}