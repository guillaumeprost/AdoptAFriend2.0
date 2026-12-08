<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/** Moves an adoption request to one of the steps the user may choose. */
class AdoptionRequestMoveType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('to', EnumType::class, [
                'class' => AdoptionRequestStatus::class,
                'choices' => $options['steps'],
                'choice_label' => fn (AdoptionRequestStatus $step) => $step->actionLabel(),
                'expanded' => true,
                'label' => 'Prochaine étape',
                'constraints' => [new NotNull(message: 'Choisis une étape')],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'Message à l\'adoptant (facultatif)',
                'required' => false,
                'help' => 'Il apparaîtra dans l\'historique de la demande, visible par l\'adoptant.',
                'attr' => ['rows' => 2],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('steps');
        $resolver->setAllowedTypes('steps', AdoptionRequestStatus::class . '[]');
    }
}
