<?php

namespace App\Form\Type\Membership;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Asking to join an association (#111): a few required questions and the
 * volunteer's commitment, so that associations get considered requests.
 */
class MembershipApplicationType extends AbstractType
{
    /** Field => label, in the order the association reads them. */
    public const QUESTIONS = [
        'motivation' => 'Pourquoi veux-tu rejoindre cette association ?',
        'availability' => 'Tes disponibilités',
        'experience' => 'Ton expérience avec les animaux',
        'area' => 'Où habites-tu ?',
        'canTravel' => 'Peux-tu te déplacer jusqu\'à l\'association ?',
        'phone' => 'Téléphone',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $required = fn (string $message) => new NotBlank(message: $message);
        $builder
            ->add('motivation', TextareaType::class, [
                'label' => self::QUESTIONS['motivation'],
                'help' => 'Ce qui te donne envie de t\'engager, ce que tu aimerais faire (soins, promenades, transport, communication…).',
                'attr' => ['rows' => 5, 'maxlength' => 2000],
                'constraints' => [$required('Explique ta motivation.'), new Length(min: 30, max: 2000, minMessage: 'Dis-en un peu plus (30 caractères au moins).')],
            ])
            ->add('availability', TextareaType::class, [
                'label' => self::QUESTIONS['availability'],
                'help' => 'Jours, créneaux et régularité. Ex. : le samedi matin, deux fois par mois.',
                'attr' => ['rows' => 2, 'maxlength' => 1000],
                'constraints' => [$required('Indique tes disponibilités.'), new Length(max: 1000)],
            ])
            ->add('experience', TextareaType::class, [
                'label' => self::QUESTIONS['experience'],
                'help' => 'Animaux que tu as eus, bénévolat, formation… « Aucune » est une réponse valable.',
                'attr' => ['rows' => 3, 'maxlength' => 1000],
                'constraints' => [$required('Décris ton expérience, même si elle est courte.'), new Length(max: 1000)],
            ])
            ->add('area', TextType::class, [
                'label' => self::QUESTIONS['area'],
                'attr' => ['maxlength' => 255, 'placeholder' => 'Ex. : Villeurbanne (69)'],
                'constraints' => [$required('Indique ta ville.'), new Length(max: 255)],
            ])
            ->add('canTravel', ChoiceType::class, [
                'label' => self::QUESTIONS['canTravel'],
                'expanded' => true,
                'choices' => ['Oui' => 'Oui', 'Parfois' => 'Parfois', 'Non' => 'Non'],
                'constraints' => [$required('Choisis une réponse.')],
            ])
            ->add('phone', TelType::class, [
                'label' => self::QUESTIONS['phone'],
                'help' => 'Seuls les administrateurs de l\'association le verront, pour te rappeler.',
                'attr' => ['placeholder' => 'Ex. 06 12 34 56 78'],
                'constraints' => [$required('Indique ton téléphone.'), new Regex(pattern: '/^\+?[0-9 .\-()]{6,30}$/', message: 'Ce numéro de téléphone n\'est pas valide.')],
            ])
            ->add('commitment', CheckboxType::class, [
                'label' => 'J\'ai compris le rôle d\'un bénévole et je m\'engage à le respecter',
                'mapped' => false,
                'constraints' => [new IsTrue(message: 'Coche cette case pour confirmer ton engagement.')],
            ]);
    }
}
