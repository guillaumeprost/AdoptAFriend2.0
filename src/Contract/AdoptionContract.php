<?php

namespace App\Contract;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Environment;

/**
 * The adoption contract, pre-filled from the request (#44). Generated on the
 * fly from a Twig template, so it always shows the current data.
 */
final class AdoptionContract
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /**
     * A contract only makes sense once the request is accepted, or the animal adopted:
     * not while it is fostered (#33), but yes when the foster family adopts it.
     */
    public static function isAvailable(AdoptionRequest $request): bool
    {
        return in_array($request->status, [AdoptionRequestStatus::Accepted, AdoptionRequestStatus::Adopted], true);
    }

    public function html(AdoptionRequest $request, \DateTimeInterface $date = new \DateTimeImmutable()): string
    {
        return $this->twig->render('adoption-request/contract.pdf.twig', [
            'request' => $request,
            'animal' => $request->getAnimal(),
            'adopter' => $request->getAdopter(),
            'organisation' => $request->getAnimal()->getOrganisation(),
            'date' => $date,
        ]);
    }

    public function pdf(AdoptionRequest $request): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false); // no outside resources in the document
        $options->setDefaultFont('DejaVu Sans'); // accents
        $options->setChroot(sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($request), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function filename(AdoptionRequest $request): string
    {
        $slug = (new AsciiSlugger('fr'))->slug($request->getAnimal()->getName())->lower()->toString();

        return sprintf('contrat-adoption-%s-%d.pdf', $slug !== '' ? $slug : 'animal', $request->getId());
    }
}
