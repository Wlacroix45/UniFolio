<?php

namespace App\Form;

use App\Entity\GrilleEvaluation;
use App\Enum\GrilleVisibiliteEnum;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GrilleEvaluationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, [
                'label' => 'Titre de la grille',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex. Grille d\'évaluation Portfolio BUT2',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description (facultative)',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 3,
                ],
            ])
            ->add('visibilite', EnumType::class, [
                'class' => GrilleVisibiliteEnum::class,
                'choice_label' => static fn (GrilleVisibiliteEnum $choice): string => $choice->getLibelle(),
                'label' => 'Visibilité dans la bibliothèque',
                'attr' => ['class' => 'form-select'],
            ])
            ->add('niveaux', CollectionType::class, [
                'entry_type' => GrilleNiveauType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ])
            ->add('criteres', CollectionType::class, [
                'entry_type' => GrilleCritereType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => GrilleEvaluation::class,
        ]);
    }
}