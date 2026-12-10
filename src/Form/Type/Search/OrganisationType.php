<?php

namespace App\Form\Type\Search;

use App\Entity\AssociationKind;
use App\Entity\CaredSpecies;
use App\Model\SearchOrganisation;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** The associations search (#73): a GET form, so results can be shared and paginated. */
class OrganisationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'attr' => ['placeholder' => 'Ex. : refuge, SPA…'],
            ])
            ->add('place', TextType::class, [
                'label' => 'Ville ou adresse',
                'required' => false,
                'attr' => ['placeholder' => 'Ex. : Lyon, 69002', 'autocomplete' => 'address-level2'],
            ])
            ->add('radiusKm', ChoiceType::class, [
                'label' => 'Dans un rayon de',
                'empty_data' => '50',
                'required' => false,
                'placeholder' => false,
                'choices' => array_combine(array_map(fn (int $km) => $km . ' km', SearchOrganisation::RADII), SearchOrganisation::RADII),
            ])
            // What they do (#74)
            ->add('species', EnumType::class, [
                'class' => CaredSpecies::class,
                'label' => 'Animaux pris en charge',
                'required' => false,
                'placeholder' => 'Tous',
                'choice_label' => fn (CaredSpecies $species) => $species->label(),
            ])
            ->add('kind', EnumType::class, [
                'class' => AssociationKind::class,
                'label' => 'Type d\'association',
                'required' => false,
                'placeholder' => 'Tous',
                'choice_label' => fn (AssociationKind $kind) => $kind->label(),
            ])
            ->add('offersFoster', CheckboxType::class, ['label' => 'Propose des familles d\'accueil', 'required' => false])
            ->add('hasAnimals', CheckboxType::class, ['label' => 'A des animaux à l\'adoption', 'required' => false])
            ->add('recruiting', CheckboxType::class, ['label' => 'Recrute des bénévoles', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchOrganisation::class,
            'method' => 'GET',
            'csrf_protection' => false,
            'allow_extra_fields' => true,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
