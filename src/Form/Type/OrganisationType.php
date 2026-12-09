<?php

namespace App\Form\Type;

use App\Entity\Organisation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use App\Form\ImageFields;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OrganisationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'required' => true
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false
            ])
            ->add('color', ColorType::class, [
                'label' => 'Couleur',
                'required' => false
            ])
            ->add('signature', TextareaType::class, [
                'label' => 'Signature',
                'required' => false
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
            ->add('country', TextType::class, [
                'label' => 'Pays',
                'property_path' => 'address.country',
                'required' => false,
                'empty_data' => 'FR',
                'attr' => ['placeholder' => 'FR']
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

        ImageFields::addImages($builder, 'Photos', fn (Organisation $organisation) => $organisation->getImages());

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
