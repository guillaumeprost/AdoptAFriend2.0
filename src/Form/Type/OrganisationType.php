<?php

namespace App\Form\Type;

use App\Entity\Organisation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use App\Form\ImageFields;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OrganisationType extends AbstractType
{
    /** The site's sage (--sage), shown by the color picker until the association picks its own. */
    public const string DEFAULT_COLOR = '#4f6f55';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'required' => true,
                // Emptied: "" rather than null, which the entity's string name refuses (500).
                'empty_data' => '',
                'attr' => ['placeholder' => 'Ex. Refuge des Collines', 'maxlength' => 255],
                'constraints' => [
                    new NotBlank(message: 'Donne un nom à ton association.'),
                    new Length(max: 255),
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'help' => 'Présente ton association : son histoire, les animaux que vous accueillez, comment se passe une adoption.',
                'attr' => ['rows' => 7, 'maxlength' => 5000],
                'constraints' => [new Length(max: 5000)],
            ])
            // A color input always sends a value (#000000 when untouched): the
            // "useColor" box says whether the association wants one at all.
            ->add('useColor', CheckboxType::class, [
                'label' => 'Colorer ma fiche avec ma couleur',
                'mapped' => false,
                'required' => false,
            ])
            ->add('color', ColorType::class, [
                'label' => 'Couleur',
                'required' => false,
                'help' => 'La couleur de ton association, celle de ton logo par exemple : elle colore le bandeau, le logo et les boutons de ta fiche.',
                'constraints' => [new Regex(pattern: '/^#[0-9a-fA-F]{6}$/', message: 'Choisis une couleur.')],
            ])
            ->add('offersFoster', CheckboxType::class, [
                'label' => 'Nous proposons l\'accueil en famille d\'accueil',
                'required' => false,
                'row_attr' => ['class' => 'form-switch'],
                'help' => 'Décoché, tes annonces ne proposent plus l\'accueil : ni case « Famille d\'accueil », ni bouton « Proposer un accueil ». Les accueils en cours continuent.',
            ])
            ->add('signature', TextareaType::class, [
                'label' => 'Signature des contrats',
                'required' => false,
                'help' => 'Ajoutée au bas des contrats d\'adoption en PDF : nom de la personne qui signe, fonction, numéro RNA ou SIRET…',
                'attr' => ['rows' => 3, 'placeholder' => "Ex. Marie Dupont, présidente\nAssociation loi 1901 – RNA W691234567", 'maxlength' => 1000],
                'constraints' => [new Length(max: 1000)],
            ])
            ->add('addressLine1', TextType::class, [
                'label' => 'Adresse',
                'property_path' => 'address.line1',
                'required' => false,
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
                'required' => false,
                'attr' => [
                    'inputmode' => 'numeric',
                    'placeholder' => 'Ex. 01000',
                ]
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'property_path' => 'address.city',
                'required' => false,
                'attr' => ['placeholder' => 'Ex. Lyon']
            ])
            ->add('country', CountryType::class, [
                'label' => 'Pays',
                'property_path' => 'address.country',
                'required' => false,
                'placeholder' => false,
                'empty_data' => 'FR',
                'preferred_choices' => ['FR', 'BE', 'CH', 'LU'],
                'choice_translation_locale' => 'fr',
            ])
            ->add('logoFile', FileType::class, [
                'label' => 'Logo',
                'mapped' => false,
                'required' => false,
                'help' => 'Carré de préférence. JPG, PNG ou WebP, 8 Mo maximum.',
                'attr' => ['accept' => 'image/*'],
                'constraints' => [ImageFields::image()],
            ])
            ;

        ImageFields::addImages(
            $builder,
            'Ajouter des photos',
            fn (Organisation $organisation) => $organisation->getImages(),
            'La première photo sert de bannière à ta fiche. JPG, PNG ou WebP, 8 Mo maximum par photo.',
        );

        $builder->addEventListener(FormEvents::POST_SET_DATA, function (FormEvent $event): void {
            $organisation = $event->getData();
            $color = $organisation instanceof Organisation ? $organisation->getColor() : null;
            $event->getForm()->get('useColor')->setData($color !== null);
            if ($color === null) {
                // What the picker shows until a color is chosen: the site's sage.
                $event->getForm()->get('color')->setData(self::DEFAULT_COLOR);
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $organisation = $event->getData();
            if ($organisation instanceof Organisation && $event->getForm()->get('useColor')->getData() !== true) {
                $organisation->setColor(null);
            }
        });

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $organisation = $event->getData();
            if ($organisation instanceof Organisation && $organisation->getLogo() !== null) {
                $event->getForm()->add('removeLogo', CheckboxType::class, [
                    'label' => 'Retirer le logo actuel',
                    'mapped' => false,
                    'required' => false,
                ]);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Organisation::class
        ]);
    }
}
