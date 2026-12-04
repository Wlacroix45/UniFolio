<?php

namespace App\Controller\Admin;

use App\Controller\Admin\Trait\DupliquerTrait;
use App\Controller\Admin\Trait\VerrouOrebutTrait;
use App\Entity\ApcApprentissageCritique;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ApcApprentissageCritiqueCrudController extends AbstractCrudController
{
    use DupliquerTrait;
    use VerrouOrebutTrait;

    public static function getEntityFqcn(): string
    {
        return ApcApprentissageCritique::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id'),
            $this->champNational(TextEditorField::new('libelle')),
            $this->champNational(TextField::new('code')),
            $this->champNational(AssociationField::new('niveaux')),
        ];
    }
}
