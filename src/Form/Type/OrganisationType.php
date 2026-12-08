<?php

namespace App\Form\Type;

use App\Entity\Organisation;
use Symfony\Component\Form\AbstractType;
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
            ->add('logo', FileType::class, [
                'label' => 'Logo',
                'multiple' => false,
                'required' => false
            ])
            ->add('images', FileType::class, [
                'label' => 'Images',
                'multiple' => true,
                'required' => false
            ])
            ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Organisation::class
        ]);
    }
}
