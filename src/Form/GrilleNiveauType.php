<?php

namespace App\Form;

use App\Entity\GrilleNiveau;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class GrilleNiveauType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, [
                'label' => 'Libellé du niveau',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Ex. Satisfaisant',
                ],
            ])
            ->add('valeur', IntegerType::class, [
                'label' => 'Points (facultatif)',
                'required' => false,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('ordre', IntegerType::class, [
                'label' => 'Ordre',
                'attr' => ['class' => 'form-control', 'min' => 0],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => GrilleNiveau::class,
        ]);
    }
}