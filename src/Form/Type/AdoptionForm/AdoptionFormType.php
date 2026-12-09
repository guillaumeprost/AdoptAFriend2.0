<?php

namespace App\Form\Type\AdoptionForm;

use App\Entity\AdoptionForm\AdoptionForm;
use App\Entity\AdoptionForm\FormKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** The form editor of an association (#35). */
final class AdoptionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'Titre', 'empty_data' => '', 'attr' => ['placeholder' => 'Ex. : Questionnaire d\'adoption']])
            ->add('kind', EnumType::class, [
                'label' => 'Pour les demandes',
                'class' => FormKind::class,
                'choice_label' => fn (FormKind $kind) => $kind->label(),
                'expanded' => true,
            ])
            ->add('fields', CollectionType::class, [
                'label' => false,
                'entry_type' => FormFieldType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'error_bubbling' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AdoptionForm::class, 'empty_data' => null]);
    }
}
