<?php

namespace App\Form\Type\Report;

use App\Entity\Report\Report;
use App\Entity\Report\ReportReason;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ReportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', EnumType::class, [
                'label' => 'Motif',
                'class' => ReportReason::class,
                'choice_label' => fn (ReportReason $reason) => $reason->label(),
                'expanded' => true,
                'placeholder' => false,
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Ce qui ne va pas',
                'empty_data' => '',
                'attr' => ['rows' => 4, 'maxlength' => 2000],
            ]);
        if ($options['anonymous']) {
            $builder->add('contactEmail', EmailType::class, [
                'label' => 'Ton e-mail (facultatif)',
                'required' => false,
                'help' => 'Seulement si tu veux qu\'on puisse te répondre.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Report::class, 'anonymous' => false, 'empty_data' => null]);
        $resolver->setAllowedTypes('anonymous', 'bool');
    }
}
