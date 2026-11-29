<?php

namespace App\Form;

use App\Entity\Annee;
use App\Entity\ApcNiveau;
use App\Entity\ApcParcours;
use App\Entity\ApcReferentiel;
use App\Entity\Departement;
use App\Entity\PortfolioTemplate;
use App\Repository\AnneeRepository;
use App\Repository\ApcNiveauRepository;
use App\Repository\ApcParcoursRepository;
use App\Repository\ApcReferentielRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PortfolioTemplateType extends AbstractType
{
    public function __construct(
        private readonly ApcReferentielRepository $apcReferentielRepository,
        private readonly AnneeRepository $anneeRepository,
        private readonly ApcParcoursRepository $apcParcoursRepository,
        private readonly ApcNiveauRepository $apcNiveauRepository,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Departement $departement */
        $departement = $options['departement'];

        $referentiels = $this->apcReferentielRepository->findByDepartement($departement);
        $annees = $this->anneeRepository->findActivesByDepartement($departement);
        $parcours = $this->apcParcoursRepository->findActifsByDepartement($departement);
        $niveauxChoices = $this->apcNiveauRepository->findByDepartement($departement);

        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du modèle',
                'attr' => [
                    'placeholder' => 'Ex. Portfolio de stage BUT2',
                    'maxlength' => 100,
                ],
                'required' => true,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'Objectifs pédagogiques et contexte du portfolio guidé...',
                ],
            ])
            ->add('apcReferentiel', EntityType::class, [
                'class' => ApcReferentiel::class,
                'required' => false,
                'placeholder' => 'Sélectionner un référentiel (PN)',
                'label' => 'Référentiel (PN)',
                'choices' => $referentiels,
                'choice_label' => static function (ApcReferentiel $referentiel): string {
                    $anneePub = $referentiel->getAnneePublication();

                    return null !== $anneePub
                        ? sprintf('%s (%d)', $referentiel->getLibelle() ?? 'Référentiel', $anneePub)
                        : ($referentiel->getLibelle() ?? 'Référentiel');
                },
            ])
            ->add('annee', EntityType::class, [
                'class' => Annee::class,
                'required' => false,
                'placeholder' => 'Toutes les années',
                'label' => 'Année de BUT ciblée',
                'choices' => $annees,
                'choice_label' => static function (Annee $annee): string {
                    $anneeLabel = $annee->getLibelleLong()
                        ?: ($annee->getLibelle() ?: sprintf('Année #%d', $annee->getId() ?? 0));
                    $diplomeLabel = $annee->getDiplome()?->getSigle() ?: $annee->getDiplome()?->getLibelle();

                    return null !== $diplomeLabel && '' !== $diplomeLabel
                        ? sprintf('%s - %s', $diplomeLabel, $anneeLabel)
                        : $anneeLabel;
                },
            ])
            ->add('apcParcours', EntityType::class, [
                'class' => ApcParcours::class,
                'required' => false,
                'placeholder' => 'Tous les parcours (optionnel)',
                'label' => 'Parcours ciblé (optionnel)',
                'choices' => $parcours,
                'choice_label' => static function (ApcParcours $apcParcours): string {
                    $code = $apcParcours->getCode();

                    return null !== $code && '' !== $code
                        ? sprintf('%s (%s)', $apcParcours->getLibelle() ?? '', $code)
                        : ($apcParcours->getLibelle() ?? '');
                },
            ])
            ->add('competencesCibles', EntityType::class, [
                'class' => ApcNiveau::class,
                'multiple' => true,
                'required' => false,
                'label' => 'Compétences / niveaux ciblés',
                'help' => 'Maintenez Ctrl (ou Cmd) pour sélectionner plusieurs niveaux de compétence.',
                'choices' => $niveauxChoices,
                'choice_label' => static fn (ApcNiveau $niveau): string =>
                    TemplateSectionType::buildNiveauChoiceLabel($niveau),
                'group_by' => static fn (ApcNiveau $niveau): string =>
                    TemplateSectionType::buildNiveauGroupLabel($niveau),
                'attr' => [
                    'size' => 6,
                ],
            ])
            ->add('sections', CollectionType::class, [
                'entry_type' => TemplateSectionType::class,
                'entry_options' => [
                    'departement' => $departement,
                    'niveaux_choices' => $niveauxChoices,
                    'label' => false,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'label' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PortfolioTemplate::class,
        ]);
        $resolver->setRequired('departement');
        $resolver->setAllowedTypes('departement', Departement::class);
    }
}
