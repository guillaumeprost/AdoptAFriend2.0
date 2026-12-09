<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\RequestKind;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AdoptionRequestDemandType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('questionnaire', $options['kind'] === RequestKind::Foster ? FosterQuestionnaireType::class : QuestionnaireType::class, ['label' => false])
            ->add('description', TextareaType::class, [
                'label' => 'Ton message à l\'association',
                'attr' => ['rows' => 5, 'placeholder' => 'Présente-toi, dis pourquoi cet animal te plaît, comment tu imagines sa vie avec toi…'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AdoptionRequest::class, 'kind' => RequestKind::Adoption]);
        $resolver->setAllowedTypes('kind', RequestKind::class);
    }
}
