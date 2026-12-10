<?php

namespace App\Contract;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Environment;

/**
 * The adoption contract (#44), or the foster agreement of a foster (#122),
 * pre-filled from the request. Frozen and stored by ContractArchive (#133), which
 * calls pdf() once per version.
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
        return in_array($request->status, [AdoptionRequestStatus::Accepted, AdoptionRequestStatus::Adopted], true)
            || self::isFosterAgreement($request);
    }

    /** During a foster, and kept afterwards for the records (#122); a foster family that adopts gets the contract. */
    public static function isFosterAgreement(AdoptionRequest $request): bool
    {
        return in_array($request->status, [AdoptionRequestStatus::Fostering, AdoptionRequestStatus::FosterEnded], true);
    }

    public static function title(AdoptionRequest $request): string
    {
        return self::isFosterAgreement($request) ? 'Convention d\'accueil' : 'Contrat d\'adoption';
    }

    public function html(AdoptionRequest $request, \DateTimeInterface $date = new \DateTimeImmutable(), ?int $version = null): string
    {
        $foster = self::isFosterAgreement($request);

        return $this->twig->render($foster ? 'adoption-request/foster-agreement.pdf.twig' : 'adoption-request/contract.pdf.twig', [
            'request' => $request,
            'animal' => $request->getAnimal(),
            'adopter' => $request->getAdopter(),
            'family' => $request->getAdopter(),
            'organisation' => $request->getAnimal()->getOrganisation(),
            'date' => $date,
            'version' => $version,
            // Where it is signed: the association's town, or the individual's (#133).
            'place' => $request->getAnimal()->getOrganisation()?->getAddress()->city ?: $request->getAnimal()->getAddress()->city,
        ]);
    }

    public function pdf(AdoptionRequest $request, \DateTimeInterface $date = new \DateTimeImmutable(), ?int $version = null): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false); // no outside resources in the document
        $options->setDefaultFont('DejaVu Sans'); // accents
        $options->setChroot(sys_get_temp_dir());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($request, $date, $version), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public static function filename(AdoptionRequest $request): string
    {
        $slug = (new AsciiSlugger('fr'))->slug($request->getAnimal()->getName())->lower()->toString();

        return sprintf('%s-%s-%d.pdf', self::isFosterAgreement($request) ? 'convention-accueil' : 'contrat-adoption', $slug !== '' ? $slug : 'animal', $request->getId());
    }
}
