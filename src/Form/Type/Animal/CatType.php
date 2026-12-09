<?php

namespace App\Form\Type\Animal;

use App\Entity\Animal\Cat;
use App\Entity\Animal\Cat\Lifestyle;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;

class CatType extends AnimalType
{
    const RELATED_ENTITY = Cat::class;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);
        $builder
            ->add('lifestyle', EnumType::class, [
                'label' => 'Mode de vie',
                'class' => Lifestyle::class,
                'choice_label' => fn (Lifestyle $lifestyle) => $lifestyle->label(),
                'required' => false,
                'placeholder' => 'Je ne sais pas',
            ])
            ->add('fivFelvTested', ChoiceType::class, [
                'label' => 'Testé FIV / FeLV',
                'required' => false,
                'placeholder' => 'Je ne sais pas',
                'choices' => ['Oui, négatif' => true, 'Non testé' => false],
            ]);
    }

    public function getBlockPrefix(): string
    {
        return 'cat';
    }
}
