<?php

namespace App\Form\Type\Search;

use App\Animal\Species;
use App\Entity\Animal\Cat\Lifestyle;
use Symfony\Component\Form\Extension\Core\Type\EnumType;

use App\Model\SearchAnimal;
use App\Utils\Animal\Color;
use App\Utils\Animal\Dog\Size;
use App\Utils\Animal\Fur;
use App\Utils\Animal\Sex;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Animal search, submitted in GET with plain parameter names (?type=dog&name=rex),
 * so a search can be bookmarked or shared.
 */
class AnimalType extends AbstractType
{
    private const ANY = 'Peu importe';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $yesNo = ['Oui' => SearchAnimal::YES, 'Non' => SearchAnimal::NO];

        $builder
            ->add('listing', HiddenType::class)
            ->add('type', ChoiceType::class, [
                'label' => 'Espèce',
                'required' => false,
                'placeholder' => 'Tous les animaux',
                'choices' => Species::choices(),
            ])
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'required' => false,
            ])
            ->add('sex', ChoiceType::class, [
                'label' => 'Sexe',
                'required' => false,
                'placeholder' => self::ANY,
                'choices' => array_flip(Sex::$choices),
            ])
            ->add('size', ChoiceType::class, [
                'label' => 'Taille (chiens)',
                'required' => false,
                'placeholder' => self::ANY,
                'choices' => array_flip(Size::$types),
            ])
            ->add('lifestyle', EnumType::class, [
                'label' => 'Mode de vie (chats)',
                'required' => false,
                'placeholder' => self::ANY,
                'class' => Lifestyle::class,
                'choice_label' => fn (Lifestyle $lifestyle) => $lifestyle->label(),
            ])
            ->add('fur', ChoiceType::class, [
                'label' => 'Pelage',
                'required' => false,
                'placeholder' => self::ANY,
                'choices' => array_flip(Fur::$types),
            ])
            ->add('color', ChoiceType::class, [
                'label' => 'Couleur',
                'required' => false,
                'placeholder' => self::ANY,
                'choices' => Color::$types,
            ])
            ->add('vaccination', ChoiceType::class, ['label' => 'Vacciné', 'required' => false, 'placeholder' => self::ANY, 'choices' => $yesNo])
            ->add('sterilized', ChoiceType::class, ['label' => 'Stérilisé', 'required' => false, 'placeholder' => self::ANY, 'choices' => $yesNo])
            ->add('dewormed', ChoiceType::class, ['label' => 'Vermifugé', 'required' => false, 'placeholder' => self::ANY, 'choices' => $yesNo])
            ->add('provider', ChoiceType::class, [
                'label' => 'Proposé par',
                'required' => false,
                'placeholder' => self::ANY,
                'choices' => ['Une association' => SearchAnimal::PROVIDER_ORGANISATION, 'Un particulier' => SearchAnimal::PROVIDER_INDIVIDUAL],
            ])
            ->add('goodWith', ChoiceType::class, [
                'label' => "S'entend avec",
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => [
                    'Les enfants' => SearchAnimal::GOOD_WITH_CHILDREN,
                    'Les chats' => SearchAnimal::GOOD_WITH_CATS,
                    'Les chiens' => SearchAnimal::GOOD_WITH_DOGS,
                ],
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
                'choices' => array_combine(array_map(fn (int $km) => $km . ' km', SearchAnimal::RADII), SearchAnimal::RADII),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SearchAnimal::class,
            'method' => 'GET',
            'csrf_protection' => false,
            // ?page=… and ?pageSize=… live next to the criteria
            'allow_extra_fields' => true,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
