<?php

namespace App\Form\Type;

use App\Entity\Organisation;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use App\Entity\CaredSpecies;
use App\Entity\AssociationKind;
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
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Url;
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
            // Public showcase (#69)
            ->add('mission', TextType::class, [
                'label' => 'Votre mission en une phrase',
                'required' => false,
                'help' => 'Affichée sous le nom de l\'association, en haut de sa page.',
                'attr' => ['maxlength' => 160, 'placeholder' => 'Ex. Recueillir, soigner et faire adopter les chats abandonnés de la Drôme.'],
                'constraints' => [new Length(max: 160)],
            ])
            ->add('publicEmail', EmailType::class, [
                'label' => 'E-mail de contact',
                'required' => false,
                'help' => 'Affiché publiquement. Laisse vide pour ne pas en afficher.',
                'constraints' => [new Email(message: 'Cet e-mail n\'est pas valide.'), new Length(max: 180)],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'help' => 'Affiché publiquement. Laisse vide pour ne pas en afficher.',
                'attr' => ['placeholder' => 'Ex. 04 72 00 00 00'],
                'constraints' => [new Length(max: 30), new Regex(pattern: '/^\+?[0-9 .\-()]{6,30}$/', message: 'Ce numéro de téléphone n\'est pas valide.')],
            ])
            ->add('website', UrlType::class, [
                'label' => 'Site web',
                'required' => false,
                'default_protocol' => 'https',
                'attr' => ['placeholder' => 'https://…'],
                'constraints' => [new Url(message: 'Cette adresse n\'est pas valide.', protocols: ['http', 'https'], requireTld: true), new Length(max: 255)],
            ])
            ->add('facebook', UrlType::class, [
                'label' => 'Page Facebook',
                'required' => false,
                'default_protocol' => 'https',
                'attr' => ['placeholder' => 'https://www.facebook.com/…'],
                'constraints' => [new Url(protocols: ['http', 'https'], requireTld: true), new Length(max: 255),
                    new Regex(pattern: '~^https?://([a-z0-9-]+\.)?(facebook\.com|fb\.com)/~i', message: 'Indique l\'adresse de ta page Facebook.')],
            ])
            ->add('instagram', UrlType::class, [
                'label' => 'Compte Instagram',
                'required' => false,
                'default_protocol' => 'https',
                'attr' => ['placeholder' => 'https://www.instagram.com/…'],
                'constraints' => [new Url(protocols: ['http', 'https'], requireTld: true), new Length(max: 255),
                    new Regex(pattern: '~^https?://(www\.)?instagram\.com/~i', message: 'Indique l\'adresse de ton compte Instagram.')],
            ])
            ->add('interventionArea', TextType::class, [
                'label' => 'Zone d\'intervention',
                'required' => false,
                'attr' => ['maxlength' => 255, 'placeholder' => 'Ex. Lyon et sa métropole'],
                'constraints' => [new Length(max: 255)],
            ])
            ->add('openingHours', TextareaType::class, [
                'label' => 'Horaires d\'accueil',
                'required' => false,
                'attr' => ['rows' => 3, 'maxlength' => 1000, 'placeholder' => "Ex. Mercredi et samedi, 14 h – 18 h\nSur rendez-vous en semaine"],
                'constraints' => [new Length(max: 1000)],
            ])
            // Type and specialities (#72)
            ->add('kind', EnumType::class, [
                'class' => AssociationKind::class,
                'label' => 'Type d\'association',
                'required' => false,
                'placeholder' => 'Non précisé',
                'choice_label' => fn (AssociationKind $kind) => $kind->label(),
            ])
            ->add('caredSpecies', EnumType::class, [
                'class' => CaredSpecies::class,
                'label' => 'Animaux pris en charge',
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choice_label' => fn (CaredSpecies $species) => $species->label(),
                'help' => 'Affichés sur ta page et utilisés par la recherche d\'associations.',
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
            if (!$event->getForm()->has('useColor')) {
                return;
            }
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
            if ($organisation instanceof Organisation && $event->getForm()->has('useColor') && $event->getForm()->get('useColor')->getData() !== true) {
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

        if ($options['with_slug']) {
            $builder->add('slug', TextType::class, [
                'label' => 'Adresse de la page',
                'constraints' => [new \Symfony\Component\Validator\Constraints\NotBlank(message: 'Indique l\'adresse de la page.')],
                'help' => 'Ta page est à /organisation/… suivi de cette adresse. Les anciens liens continuent de mener à ta page.',
                'attr' => ['maxlength' => 80, 'pattern' => '[a-z0-9]+(-[a-z0-9]+)*', 'autocapitalize' => 'off', 'spellcheck' => 'false'],
            ]);
        }

        // Guided creation (#126): one step shows only some of the fields.
        $fields = $options['fields'];
        if ($fields !== null) {
            if (in_array('openToMembers', $fields, true)) {
                $builder->add('openToMembers', CheckboxType::class, [
                    'label' => 'Accepter les demandes d\'adhésion',
                    'required' => false,
                    'help' => 'Les bénévoles peuvent demander à rejoindre l\'association depuis sa page ; tu valides chaque demande. Sinon, tu invites toi-même les membres.',
                ]);
            }
            // Photos to remove come with the photos field.
            $keep = in_array('newImages', $fields, true) ? [...$fields, 'removeImages'] : $fields;
            $keep = in_array('logoFile', $fields, true) ? [...$keep, 'removeLogo'] : $keep;
            foreach (array_keys($builder->all()) as $name) {
                if (!in_array($name, $keep, true)) {
                    $builder->remove($name);
                }
            }
            // Also the fields added once the association is known.
            $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($keep): void {
                foreach ($event->getForm()->all() as $name => $child) {
                    if (!in_array($name, $keep, true)) {
                        $event->getForm()->remove($name);
                    }
                }
            }, -255);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Organisation::class,
            // The page's address (#71): given from the name on creation, editable afterwards.
            'with_slug' => false,
            // Only these fields (a step of the guided creation, #126); null for all of them.
            'fields' => null,
        ]);
        $resolver->setAllowedTypes('with_slug', 'bool');
        $resolver->setAllowedTypes('fields', ['null', 'string[]']);
    }
}
