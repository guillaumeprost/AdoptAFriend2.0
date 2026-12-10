<?php

namespace App\Form\Type\Animal;

use App\Entity\Animal\Animal;
use App\Form\ImageFields;
use App\Utils\Animal\Affinities;
use App\Utils\Animal\Color;
use App\Utils\Animal\Fur;
use App\Utils\Animal\Sex;
use App\Entity\Animal\IdentificationType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

abstract class AnimalType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('forAdoption', CheckboxType::class, [
                'label' => 'Cherche une famille adoptive',
                'required' => false,
                'row_attr' => ['class' => 'form-switch'],
            ]);
        // Not offered when the association does not place animals in foster families (#125).
        if ($options['offers_foster']) {
            $builder->add('forFoster', CheckboxType::class, [
                'label' => "Cherche une famille d'accueil",
                'required' => false,
                'row_attr' => ['class' => 'form-switch'],
            ]);
        }
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'required' => true
            ])
            ->add('sex', ChoiceType::class, [
                'label' => 'Sexe',
                'required' => false,
                'choices' => array_flip(Sex::$choices),
                'placeholder' => 'Sélectionne le sexe',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => true,
                'attr' => [
                    'rows' => 10,
                    'placeholder' => 'Âge, caractère, entente, habitudes…',
                ],
            ])
            ->add('birthDate', DateType::class, [
                'widget' => 'choice',
                'required' => false,
                'format' => 'dd M yyyy',
                'label' => 'Date de naissance'
            ])
            ->add('weight', NumberType::class, [
                'label' => 'Poids',
                'required' => false,
                'attr' => ['placeholder' => 'En kg']
            ])
            ->add('fur', ChoiceType::class, [
                'label' => 'Pelage',
                'required' => false,
                'choices' => array_flip(Fur::$types),
                'placeholder' => 'Non précisé'
            ])
            ->add('color', ChoiceType::class, [
                'label' => 'Couleur',
                'required' => false,
                'choices' => Color::$types,
                'placeholder' => 'Non précisée'
            ])
            ->add('identificationType', EnumType::class, [
                'label' => 'Identification',
                'class' => IdentificationType::class,
                'choice_label' => fn (IdentificationType $type) => $type->label(),
                'required' => false,
                'placeholder' => 'Je ne sais pas',
                'help' => 'Obligatoire en France pour céder un chien ou un chat.',
            ])
            ->add('identificationNumber', TextType::class, [
                'label' => 'Numéro d\'identification',
                'required' => false,
                'help' => 'Puce : 15 chiffres. Tatouage : 6 ou 7 caractères. Seuls les gestionnaires de l\'annonce le voient en entier.',
                'attr' => ['autocomplete' => 'off', 'inputmode' => 'text', 'maxlength' => 20],
            ])
            ->add('vaccination', CheckboxType::class, [
                'label' => 'Vacciné ?',
                'required' => false,
                'row_attr' => [
                    'class' => 'form-switch'
                ]
            ])
            ->add('sterilized', CheckboxType::class, [
                'label' => 'Stérilisé ?',
                'required' => false,
                'row_attr' => [
                    'class' => 'form-switch'
                ]
            ])
            ->add('dewormed', CheckboxType::class, [
                'label' => 'Vermifugé ?',
                'required' => false,
                'row_attr' => [
                    'class' => 'form-switch'
                ]
            ])
            ->add('price', MoneyType::class, [
                'label' => 'Compensation demandée',
                'required' => false
            ])
            ->add('childAffinities', ChoiceType::class, [
                'label' => 'Affinité avec les enfants',
                'required' => false,
                'choices' => Affinities::cases(),
                'placeholder' => 'Non précisé'
            ])
            ->add('catsAffinities', ChoiceType::class, [
                'label' => 'Affinité avec les chats',
                'required' => false,
                'choices' => Affinities::cases(),
                'placeholder' => 'Non précisé'
            ])
            ->add('dogsAffinities', ChoiceType::class, [
                'label' => 'Affinité avec les chiens',
                'required' => false,
                'choices' => Affinities::cases(),
                'placeholder' => 'Non précisé'
            ])
            // Adresse (Address embeddable)
            ->add('addressLine1', TextType::class, [
                'label' => 'Adresse',
                'property_path' => 'address.line1',
                'required' => true,
                'attr' => [
                    'autocomplete' => 'address-line1',
                    'placeholder' => 'Numéro et rue',
                ]
            ])
            ->add('addressLine2', TextType::class, [
                'label' => 'Complément',
                'property_path' => 'address.line2',
                'required' => false,
                'attr' => ['placeholder' => 'Bâtiment, étage, interphone…']
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'property_path' => 'address.postalCode',
                'required' => true,
                'attr' => [
                    'inputmode' => 'numeric',
                    'placeholder' => 'Ex. 01000',
                ]
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'property_path' => 'address.city',
                'required' => true,
                'attr' => ['placeholder' => 'Ex. Lyon']
            ])
            ->add('country', TextType::class, [
                'label' => 'Pays',
                'property_path' => 'address.country',
                'required' => true,
                'empty_data' => 'FR',
                'attr' => ['placeholder' => 'FR']
            ])
            // Coordonnées (GeoPoint embeddable)
            ->add('geoLat', HiddenType::class, [
                'property_path' => 'location.lat',
                'required' => false,
            ])
            ->add('geoLng', HiddenType::class, [
                'property_path' => 'location.lng',
                'required' => false,
            ])
        ;

        ImageFields::addImages(
            $builder,
            'Photos',
            fn (Animal $animal) => $animal->getImages(),
            'Ajoute plusieurs photos nettes (portrait + entier). JPG, PNG ou WebP, 8 Mo maximum.',
        );

        // Stored without spaces, upper case: "250 26…" and "250-26…" are the same chip (#48).
        $builder->get('identificationNumber')->addModelTransformer(new CallbackTransformer(
            fn (?string $number) => $number,
            function (?string $number): ?string {
                $number = strtoupper((string) preg_replace('/[\s.\-]+/', '', (string) $number));

                return $number === '' ? null : $number;
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Animal::class,
            'offers_foster' => true,
        ]);
        $resolver->setAllowedTypes('offers_foster', 'bool');
    }
}
