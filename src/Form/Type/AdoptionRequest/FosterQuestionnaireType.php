<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionRequest\Questionnaire\FosterDuration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\NotNull;

/** The household questions, plus those of a foster request (#33). */
final class FosterQuestionnaireType extends AbstractType
{
    public function getParent(): string
    {
        return QuestionnaireType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fosterDuration', EnumType::class, [
                'label' => 'Combien de temps peux-tu l\'accueillir ?',
                'class' => FosterDuration::class,
                'choice_label' => fn (FosterDuration $duration) => $duration->label(),
                'expanded' => true,
                'constraints' => [new NotNull(message: 'Indique combien de temps tu peux l\'accueillir')],
            ])
            ->add('fosterFrom', DateType::class, [
                'label' => 'Disponible à partir du',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [
                    new NotNull(message: 'Indique à partir de quand tu es disponible'),
                    new GreaterThanOrEqual('today', message: 'Choisis une date à venir'),
                ],
            ])
            ->add('canTravel', ChoiceType::class, [
                'label' => 'Peux-tu l\'emmener chez le vétérinaire ou à des rencontres avec des adoptants ?',
                'choices' => ['Oui' => true, 'Non' => false],
                'expanded' => true,
                'placeholder' => false,
                'constraints' => [new NotNull(message: 'Réponds par oui ou par non')],
            ])
            ->add('fosterExperience', TextareaType::class, [
                'label' => 'As-tu déjà été famille d\'accueil ?',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'Pour quelle association, quels animaux…'],
            ]);
    }
}
