<?php

namespace App\Form;

use App\Entity\ApcNiveau;
use App\Entity\Departement;
use App\Entity\TemplateSection;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TemplateSectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Departement $departement */
        $departement = $options['departement'];
        /** @var list<ApcNiveau>|null $niveauxChoices */
        $niveauxChoices = $options['niveaux_choices'];

        $competencesOptions = [
            'class' => ApcNiveau::class,
            'multiple' => true,
            'required' => false,
            'label' => 'Compétences / niveaux ciblés (optionnel)',
            'help' => 'Si vide, les compétences ciblées du modèle seront appliquées par défaut. '
                . 'Maintenez Ctrl (ou Cmd) pour sélectionner plusieurs niveaux.',
            'choice_label' => static fn (ApcNiveau $niveau): string => self::buildNiveauChoiceLabel($niveau),
            'group_by' => static fn (ApcNiveau $niveau): string => self::buildNiveauGroupLabel($niveau),
            'attr' => [
                'size' => 4,
            ],
        ];
        if (null !== $niveauxChoices) {
            $competencesOptions['choices'] = $niveauxChoices;
        } else {
            $competencesOptions['query_builder'] = static fn (EntityRepository $er): QueryBuilder =>
                self::createNiveauQueryBuilder($er, $departement);
        }

        $builder
            ->add('ordre', IntegerType::class, [
                'label' => 'Ordre',
                'attr' => [
                    'class' => 'section-ordre-input',
                    'min' => 1,
                ],
            ])
            ->add('titre', TextType::class, [
                'label' => 'Titre de la section',
                'attr' => [
                    'placeholder' => 'Ex. Analyse réflexive 1, Bilan de stage...',
                    'maxlength' => 100,
                ],
                'required' => true,
            ])
            ->add('consigne', TextareaType::class, [
                'label' => 'Consignes / description',
                'required' => false,
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'Attendus pédagogiques, nombre de traces conseillé, format...',
                ],
            ])
            ->add('questionReflexivePrompt', TextareaType::class, [
                'label' => 'Question réflexive (guide étudiant)',
                'required' => false,
                'help' => 'Optionnel : consigne réflexive affichée à l\'étudiant pour cette section.',
                'attr' => [
                    'rows' => 2,
                    'placeholder' => 'Ex. Quelle compétence avez-vous mobilisée et comment justifiez-vous votre démarche ?',
                ],
            ])
            ->add('competencesCibles', EntityType::class, $competencesOptions);
    }

    public static function buildNiveauChoiceLabel(ApcNiveau $niveau): string
    {
        $competence = $niveau->getCompetences();
        $competenceLabel = $competence?->getNomCourt() ?: ($competence?->getLibelle() ?: '');
        $ordre = $niveau->getOrdre();

        return trim(sprintf(
            '%s%s%s',
            '' !== $competenceLabel ? $competenceLabel . ' - ' : '',
            $niveau->getLibelle() ?? '',
            null !== $ordre ? sprintf(' (Niv. %d)', $ordre) : ''
        ));
    }

    public static function buildNiveauGroupLabel(ApcNiveau $niveau): string
    {
        $competence = $niveau->getCompetences();
        if (null === $competence) {
            return 'Autres';
        }

        $competenceLabel = $competence->getLibelle() ?: ($competence->getNomCourt() ?: 'Compétence');
        $referentiel = $competence->getReferentiel();
        if (null === $referentiel) {
            return $competenceLabel;
        }

        $anneePub = $referentiel->getAnneePublication();
        $refLabel = $referentiel->getLibelle() ?: 'Référentiel';

        return null !== $anneePub
            ? sprintf('%s (%s - %d)', $competenceLabel, $refLabel, $anneePub)
            : sprintf('%s (%s)', $competenceLabel, $refLabel);
    }

    public static function createNiveauQueryBuilder(
        EntityRepository $er,
        Departement $departement
    ): QueryBuilder {
        return $er->createQueryBuilder('n')
            ->leftJoin('n.competences', 'c')->addSelect('c')
            ->leftJoin('c.referentiel', 'r')->addSelect('r')
            ->andWhere('r.departement = :departement')
            ->setParameter('departement', $departement)
            ->orderBy('r.annee_publication', 'DESC')
            ->addOrderBy('c.libelle', 'ASC')
            ->addOrderBy('n.ordre', 'ASC');
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TemplateSection::class,
            'niveaux_choices' => null,
        ]);
        $resolver->setRequired('departement');
        $resolver->setAllowedTypes('departement', Departement::class);
        $resolver->setAllowedTypes('niveaux_choices', ['array', 'null']);
    }
}
