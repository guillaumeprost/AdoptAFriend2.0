<?php

namespace App\Form\Type\AdoptionRequest;

use App\Entity\AdoptionForm\AdoptionForm;
use App\Entity\AdoptionForm\FieldType;
use App\Entity\AdoptionForm\FormField;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * The request form when the association wrote its own questions (#35): its
 * fields, then the message. Not bound to AdoptionRequest (whose standard
 * questionnaire would then fail validation); the controller copies the data.
 * Each question is the field "f<id>".
 */
final class CustomDemandType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var AdoptionForm $form */
        $form = $options['adoption_form'];
        foreach ($form->getFields() as $field) {
            $builder->add('f' . $field->id, ...$this->fieldFor($field));
        }

        $builder->add('description', TextareaType::class, [
            'label' => 'Ton message à l\'association',
            'attr' => ['rows' => 5, 'placeholder' => 'Présente-toi, dis pourquoi cet animal te plaît, comment tu imagines sa vie avec toi…'],
            'constraints' => [new NotBlank(message: 'Veuillez ajouter une description'), new Length(max: 5000)],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('adoption_form');
        $resolver->setAllowedTypes('adoption_form', AdoptionForm::class);
    }

    /**
     * Turns the answers into a snapshot kept on the request, so editing the
     * form later never changes what an adopter answered.
     *
     * @param array<string, mixed> $data
     *
     * @return list<array{label: string, type: string, value: string|list<string>|null}>
     */
    public static function snapshot(AdoptionForm $form, array $data): array
    {
        $answers = [];
        foreach ($form->getFields() as $field) {
            $value = $data['f' . $field->id] ?? null;
            $answers[] = [
                'label' => $field->label,
                'type' => $field->type->value,
                'value' => match (true) {
                    $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
                    $value === true => 'Oui',
                    $value === false => 'Non',
                    is_array($value) => array_values(array_map('strval', $value)),
                    $value === null || $value === '' => null,
                    is_float($value) => rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ','),
                    default => trim((string) $value),
                },
            ];
        }

        return $answers;
    }

    /** @return array{0: class-string, 1: array<string, mixed>} */
    private function fieldFor(FormField $field): array
    {
        $options = [
            'label' => $field->label,
            'required' => $field->required,
            'help' => $field->help,
            'constraints' => [],
        ];
        $choices = array_combine($field->options, $field->options);

        [$type, $extra] = match ($field->type) {
            FieldType::Text => [TextType::class, ['constraints' => [new Length(max: 255)]]],
            FieldType::Textarea => [TextareaType::class, ['attr' => ['rows' => 3], 'constraints' => [new Length(max: 5000)]]],
            FieldType::YesNo => [ChoiceType::class, ['choices' => ['Oui' => true, 'Non' => false], 'expanded' => true, 'placeholder' => false]],
            FieldType::Choice => [ChoiceType::class, ['choices' => $choices, 'placeholder' => 'Choisis…']],
            FieldType::MultipleChoice => [ChoiceType::class, ['choices' => $choices, 'multiple' => true, 'expanded' => true]],
            FieldType::Number => [NumberType::class, ['html5' => true, 'scale' => 2]],
            FieldType::Date => [DateType::class, ['widget' => 'single_text']],
            FieldType::Phone => [TelType::class, ['attr' => ['autocomplete' => 'tel'], 'constraints' => [new Length(max: 20)]]],
        };
        $options = array_merge($options, $extra);

        if ($field->required) {
            $options['constraints'][] = match ($field->type) {
                FieldType::MultipleChoice => new Count(min: 1, minMessage: 'Choisis au moins une réponse.'),
                FieldType::YesNo => new NotNull(message: 'Réponds par oui ou par non.'),
                default => new NotBlank(message: 'Cette question est obligatoire.'),
            };
        }

        return [$type, $options];
    }
}
