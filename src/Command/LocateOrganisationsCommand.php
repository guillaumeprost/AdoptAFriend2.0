<?php

namespace App\Command;

use App\Entity\Organisation;
use App\Service\OrganisationGeocoder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Geocodes the associations saved before #73 (or all of them with --all). */
#[AsCommand(name: 'app:organisations:locate', description: 'Place les associations sur la carte à partir de leur adresse')]
final class LocateOrganisationsCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OrganisationGeocoder $geocoder,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Recalculer aussi les associations déjà placées')] bool $all = false): int
    {
        $located = $notFound = 0;
        foreach ($this->em->getRepository(Organisation::class)->findAll() as $organisation) {
            if (!$all && $organisation->getLocation()->lat !== null) {
                continue;
            }
            if ($organisation->geocodingQuery() === null) {
                continue;
            }
            if ($this->geocoder->locate($organisation)) {
                ++$located;
            } else {
                ++$notFound;
                $io->warning(sprintf('Adresse introuvable pour %s (#%d).', $organisation->getName(), $organisation->getId()));
            }
            // Nominatim asks for at most one request per second (cached answers are free).
            usleep(1_000_000);
        }
        $this->em->flush();
        $io->success(sprintf('%d association(s) placée(s), %d adresse(s) introuvable(s).', $located, $notFound));

        return 0;
    }
}
