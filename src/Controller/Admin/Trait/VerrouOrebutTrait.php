<?php

namespace App\Controller\Admin\Trait;

use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Le référentiel national issu d'OréBUT doit rester intact (cahier des charges, section 6) :
 * sur un élément importé d'OréBUT, les champs synchronisés sont en lecture seule et l'élément
 * ne peut pas être supprimé. Les éléments créés à la main restent modifiables.
 */
trait VerrouOrebutTrait
{
    public static function estElementOrebut(?object $entite): bool
    {
        return null !== $entite && method_exists($entite, 'getOrebutId') && null !== $entite->getOrebutId();
    }

    /**
     * Champ alimenté par la synchro OréBUT : lecture seule si l'élément vient d'OréBUT.
     */
    protected function champNational(FieldInterface $champ): FieldInterface
    {
        if (self::estElementOrebut($this->getContext()?->getEntity()?->getInstance())) {
            $champ->setDisabled()->setHelp('Donnée nationale OréBUT, non modifiable.');
        }

        return $champ;
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if (self::estElementOrebut($entityInstance)) {
            throw new AccessDeniedHttpException('Élément national OréBUT : suppression impossible.');
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }
}
