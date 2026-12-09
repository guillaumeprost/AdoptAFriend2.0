<?php

namespace App\Entity\AdoptionForm;

use SortDirection;
use App\Entity\Organisation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A questionnaire an association writes for its requests (#35). At most one
 * active form per organisation and kind; without one, the standard
 * questionnaire is used.
 */
#[ORM\Entity(repositoryClass: \App\Repository\AdoptionFormRepository::class)]
class AdoptionForm
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donne un titre à ton formulaire.')]
    #[Assert\Length(max: 120)]
    public string $title = '';

    #[ORM\Column(enumType: FormKind::class)]
    public FormKind $kind = FormKind::Adoption;

    /** Active forms are the ones shown to adopters; the others are drafts. */
    #[ORM\Column]
    public private(set) bool $active = false;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $updatedAt;

    /** @var Collection<int, FormField> */
    #[ORM\OneToMany(targetEntity: FormField::class, mappedBy: 'form', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'Ajoute au moins une question.')]
    private Collection $fields;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Organisation $organisation,
    ) {
        $this->fields = new ArrayCollection();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @return Collection<int, FormField> */
    public function getFields(): Collection
    {
        return $this->fields;
    }

    public function addField(FormField $field): void
    {
        if (!$this->fields->contains($field)) {
            $field->form = $this;
            $this->fields->add($field);
        }
    }

    public function removeField(FormField $field): void
    {
        $this->fields->removeElement($field);
    }

    /** Renumbers the fields 0, 1, 2… following their current positions. */
    public function normalizePositions(): void
    {
        $fields = $this->fields->toArray();
        usort($fields, fn (FormField $a, FormField $b) => $a->position <=> $b->position);
        foreach ($fields as $i => $field) {
            $field->position = $i;
        }
        $this->touch();
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function duplicate(): self
    {
        $copy = new self($this->organisation);
        $copy->title = $this->title . ' (copie)';
        $copy->kind = $this->kind;
        foreach ($this->fields as $field) {
            $copy->addField($field->copy());
        }

        return $copy;
    }
}
