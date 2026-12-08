<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionRequest\Comment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CommentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => 'Ton message',
            'attr' => ['rows' => 3, 'placeholder' => 'Écris ton message ici…'],
        ]);

        if ($options['allow_internal']) {
            $builder->add('internal', CheckboxType::class, [
                'label' => 'Note interne (visible uniquement par toi et ton association)',
                'required' => false,
                'row_attr' => ['class' => 'form-switch'],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Comment::class,
            'allow_internal' => false,
        ]);
        $resolver->setAllowedTypes('allow_internal', 'bool');
    }
}
