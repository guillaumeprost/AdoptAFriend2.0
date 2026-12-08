<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionRequest\Questionnaire\Children;
use App\Entity\AdoptionRequest\Questionnaire\HoursAlone;
use App\Entity\AdoptionRequest\Questionnaire\Housing;
use App\Entity\AdoptionRequest\Questionnaire\Questionnaire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class QuestionnaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $label = fn (Housing|Children|HoursAlone $choice) => $choice->label();

        $builder
            ->add('housing', EnumType::class, [
                'class' => Housing::class,
                'choice_label' => $label,
                'label' => 'Ton logement',
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('garden', ChoiceType::class, [
                'label' => 'As-tu un jardin ou un extérieur clos ?',
                'choices' => ['Oui' => true, 'Non' => false],
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('children', EnumType::class, [
                'class' => Children::class,
                'choice_label' => $label,
                'label' => 'Enfants au foyer',
                'placeholder' => 'Choisis…',
            ])
            ->add('hoursAlone', EnumType::class, [
                'class' => HoursAlone::class,
                'choice_label' => $label,
                'label' => 'Combien de temps l\'animal resterait-il seul dans une journée ?',
                'placeholder' => 'Choisis…',
            ])
            ->add('otherPets', TextareaType::class, [
                'label' => 'Autres animaux à la maison',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'Ex. : un chat de 5 ans, très sociable'],
            ])
            ->add('experience', TextareaType::class, [
                'label' => 'Ton expérience avec les animaux',
                'required' => false,
                'attr' => ['rows' => 2],
            ])
            ->add('availability', TextareaType::class, [
                'label' => 'Tes disponibilités pour une rencontre',
                'required' => false,
                'attr' => ['rows' => 2, 'placeholder' => 'Ex. : en semaine après 18 h, le samedi matin'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'help' => 'Facultatif : l\'association pourra t\'appeler pour organiser une rencontre.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Questionnaire::class]);
    }
}
