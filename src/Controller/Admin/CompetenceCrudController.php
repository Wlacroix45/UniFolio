<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Trait\DupliquerTrait;
use App\Controller\Admin\Trait\VerrouOrebutTrait;
use App\Entity\Competence;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ColorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class CompetenceCrudController extends AbstractCrudController
{
    use DupliquerTrait;
    use VerrouOrebutTrait;

    public static function getEntityFqcn(): string
    {
        return Competence::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id'),
            $this->champNational(TextField::new('libelle')),
            $this->champNational(TextField::new('nom_court')),
            $this->champNational(ColorField::new('couleur')),
            $this->champNational(AssociationField::new('referentiel')),
        ];
    }
}
