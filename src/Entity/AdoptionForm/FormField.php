<?php

namespace App\Entity\AdoptionForm;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** One question of an association's form. */
#[ORM\Entity]
class FormField
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'fields')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public ?AdoptionForm $form = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Chaque question a besoin d\'un libellé.')]
    #[Assert\Length(max: 255)]
    public string $label = '';

    #[ORM\Column(enumType: FieldType::class)]
    public FieldType $type = FieldType::Text;

    #[ORM\Column]
    public bool $required = false;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $help = null;

    #[ORM\Column]
    public int $position = 0;

    /** @var list<string> choices of Choice / MultipleChoice */
    #[ORM\Column(type: 'json')]
    public array $options = [];

    #[Assert\Callback]
    public function validateOptions(ExecutionContextInterface $context): void
    {
        if ($this->type->hasOptions() && count($this->options) < 2) {
            $context->buildViolation('Indique au moins deux choix, un par ligne.')->atPath('options')->addViolation();
        }
    }

    public function copy(): self
    {
        $copy = new self();
        $copy->label = $this->label;
        $copy->type = $this->type;
        $copy->required = $this->required;
        $copy->help = $this->help;
        $copy->position = $this->position;
        $copy->options = $this->options;

        return $copy;
    }
}
