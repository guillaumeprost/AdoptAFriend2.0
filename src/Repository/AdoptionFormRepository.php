<?php

namespace App\Repository;

use SortDirection;
use App\Entity\AdoptionForm\AdoptionForm;
use App\Entity\AdoptionForm\FormKind;
use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AdoptionForm> */
class AdoptionFormRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdoptionForm::class);
    }

    public function findActive(?Organisation $organisation, FormKind $kind): ?AdoptionForm
    {
        if ($organisation === null) {
            return null;
        }

        return $this->findOneBy(['organisation' => $organisation, 'kind' => $kind, 'active' => true]);
    }

    /** @return AdoptionForm[] */
    public function findForOrganisation(Organisation $organisation): array
    {
        return $this->findBy(['organisation' => $organisation], ['kind' => SortDirection::Ascending, 'active' => SortDirection::Descending, 'updatedAt' => SortDirection::Descending]);
    }

    /** Activates $form and deactivates the organisation's other forms of the same kind. */
    public function activate(AdoptionForm $form): void
    {
        foreach ($this->findBy(['organisation' => $form->organisation, 'kind' => $form->kind, 'active' => true]) as $other) {
            if ($other !== $form) {
                $other->setActive(false);
            }
        }
        $form->setActive(true);
    }
}
