<?php

namespace App\Form\Type\AdoptionForm;

use App\Entity\AdoptionForm\FieldType;
use App\Entity\AdoptionForm\FormField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** One question in the form editor. */
final class FormFieldType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'Question', 'empty_data' => '', 'attr' => ['placeholder' => 'Ex. : Avez-vous déjà eu un chien ?']])
            ->add('type', EnumType::class, [
                'label' => 'Type de réponse',
                'class' => FieldType::class,
                'choice_label' => fn (FieldType $type) => $type->label(),
                'attr' => ['data-action' => 'form-builder#typeChanged'],
            ])
            ->add('options', TextareaType::class, [
                'label' => 'Choix possibles (un par ligne)',
                'required' => false,
                'attr' => ['rows' => 3],
                'row_attr' => ['data-form-builder-target' => 'options'],
            ])
            ->add('help', TextType::class, ['label' => 'Aide (facultatif)', 'required' => false])
            ->add('required', CheckboxType::class, ['label' => 'Réponse obligatoire', 'required' => false])
            ->add('position', HiddenType::class, ['attr' => ['data-form-builder-target' => 'position']]);

        $builder->get('options')->addModelTransformer(new CallbackTransformer(
            fn (?array $options) => implode("\n", $options ?? []),
            fn (?string $text) => array_values(array_unique(array_filter(
                array_map('trim', preg_split('/\R/', (string) $text) ?: []),
                fn (string $line) => $line !== '',
            ))),
        ));
        $builder->get('position')->addModelTransformer(new CallbackTransformer(
            fn (?int $position) => (string) ($position ?? 0),
            fn (?string $position) => (int) $position,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => FormField::class, 'empty_data' => fn () => new FormField()]);
    }
}
