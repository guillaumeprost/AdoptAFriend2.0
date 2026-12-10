<?php

namespace App\Contract;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\ContractSnapshot;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Frozen contracts (#133): each version is generated once, stored outside the
 * public directory, and served unchanged afterwards (its SHA-256 is checked).
 */
final class ContractArchive
{
    private readonly Filesystem $files;

    public function __construct(
        private readonly AdoptionContract $contract,
        private readonly EntityManagerInterface $em,
        #[Autowire(param: 'app.contract_dir')]
        private readonly string $directory,
    ) {
        $this->files = new Filesystem();
    }

    /** Generates and stores a new version of the request's current document (in the caller's flush). */
    public function freeze(AdoptionRequest $request, ?User $by = null): ContractSnapshot
    {
        $title = AdoptionContract::title($request);
        $version = 1 + max([0, ...array_map(fn (ContractSnapshot $c) => $c->version, $request->getContracts()->toArray())]);
        $now = new \DateTimeImmutable();
        $pdf = $this->contract->pdf($request, $now, $version);

        $snapshot = new ContractSnapshot($request, $version, $title, $request->status, hash('sha256', $pdf), $by);
        $this->files->dumpFile($this->absolute($snapshot), $pdf);
        $request->addContract($snapshot);
        $this->em->persist($snapshot);

        return $snapshot;
    }

    /** The current document: its latest version, frozen now if it never was (requests from before #133). */
    public function current(AdoptionRequest $request, ?User $by = null): ContractSnapshot
    {
        $latest = $request->latestContract(AdoptionContract::title($request));
        if ($latest !== null) {
            return $latest;
        }
        $snapshot = $this->freeze($request, $by);
        $this->em->flush();

        return $snapshot;
    }

    /**
     * @throws \RuntimeException when the stored file is missing or was altered
     */
    public function content(ContractSnapshot $snapshot): string
    {
        $path = $this->absolute($snapshot);
        $pdf = is_file($path) ? (string) file_get_contents($path) : null;
        if ($pdf === null || !hash_equals($snapshot->sha256, hash('sha256', $pdf))) {
            throw new \RuntimeException(sprintf('Le contrat %s (version %d) est introuvable ou a été modifié.', $snapshot->path(), $snapshot->version));
        }

        return $pdf;
    }

    private function absolute(ContractSnapshot $snapshot): string
    {
        return rtrim($this->directory, '/') . '/' . $snapshot->path();
    }
}
