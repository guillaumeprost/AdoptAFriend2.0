<?php

namespace App\Entity\AdoptionForm;

/** The kinds of question an association can ask. */
enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case YesNo = 'yesno';
    case Choice = 'choice';
    case MultipleChoice = 'multiple';
    case Number = 'number';
    case Date = 'date';
    case Phone = 'phone';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Texte court',
            self::Textarea => 'Texte long',
            self::YesNo => 'Oui / non',
            self::Choice => 'Liste déroulante (un choix)',
            self::MultipleChoice => 'Choix multiples',
            self::Number => 'Nombre',
            self::Date => 'Date',
            self::Phone => 'Téléphone',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::MultipleChoice;
    }
}
