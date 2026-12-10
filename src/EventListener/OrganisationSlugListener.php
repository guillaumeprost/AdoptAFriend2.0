<?php

namespace App\EventListener;

use App\Entity\Organisation;
use App\Service\OrganisationSlugger;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/** Every new association gets a readable address from its name (#71). */
#[AsEntityListener(event: Events::prePersist, entity: Organisation::class)]
final class OrganisationSlugListener
{
    public function __construct(private readonly OrganisationSlugger $slugger)
    {
    }

    public function prePersist(Organisation $organisation): void
    {
        if ($organisation->slug === null || $organisation->slug === '') {
            $organisation->slug = $this->slugger->slugFor($organisation->getName(), $organisation);
        }
    }
}
