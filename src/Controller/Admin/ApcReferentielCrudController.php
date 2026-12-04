<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Trait\DupliquerTrait;
use App\Controller\Admin\Trait\VerrouOrebutTrait;
use App\Entity\ApcReferentiel;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ApcReferentielCrudController extends AbstractCrudController
{
    use DupliquerTrait;
    use VerrouOrebutTrait;

    public static function getEntityFqcn(): string
    {
        return ApcReferentiel::class;
    }


    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id'),
            $this->champNational(TextField::new('libelle')),
            $this->champNational(TextEditorField::new('description')),
            $this->champNational(IntegerField::new('annee_publication')),
            $this->champNational(AssociationField::new('departement')),
        ];
    }
}
