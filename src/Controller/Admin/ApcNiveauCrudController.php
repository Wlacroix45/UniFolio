<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Trait\DupliquerTrait;
use App\Controller\Admin\Trait\VerrouOrebutTrait;
use App\Entity\ApcNiveau;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ApcNiveauCrudController extends AbstractCrudController
{
    use DupliquerTrait;
    use VerrouOrebutTrait;

    public static function getEntityFqcn(): string
    {
        return ApcNiveau::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id'),
            $this->champNational(TextField::new('libelle')),
            $this->champNational(IntegerField::new('ordre')),
            AssociationField::new('annees'),
            $this->champNational(AssociationField::new('competences')),
            $this->champNational(AssociationField::new('apcParcours')),
        ];
    }
}
