<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

class OrebutSyncType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('sigle', ChoiceType::class, [
                'label' => 'Département',
                'placeholder' => 'Choisir un département',
                'choices' => $options['sigles'],
                'constraints' => [new NotBlank(message: 'Veuillez choisir un département.')],
            ])
            ->add('annee', IntegerType::class, [
                'label' => 'Année du programme national',
                'help' => 'Exemple : 2021.',
                'constraints' => [
                    new NotBlank(message: 'Veuillez saisir une année.'),
                    new Range(min: 2000, max: 2100, notInRangeMessage: 'L\'année doit être comprise entre {{ min }} et {{ max }}.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('sigles');
        $resolver->setAllowedTypes('sigles', 'array');
    }
}
