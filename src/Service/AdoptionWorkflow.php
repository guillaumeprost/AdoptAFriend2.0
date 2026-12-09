<?php

namespace App\Service;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Security\Voter\AnimalVoter;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Every change of step of an adoption request goes through here: it checks the
 * move is allowed for this user, records it in the history and applies side effects.
 */
final class AdoptionWorkflow
{
    public const string CLOSED_BECAUSE_ADOPTED = 'L\'animal a été adopté par une autre famille. Merci pour ta demande !';
    public const string FOSTER_ENDED_BECAUSE_ADOPTED = 'L\'animal a été adopté : l\'accueil se termine. Merci pour tout !';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdoptionRequestRepository $requests,
    ) {
    }

    /** Records a new request sent by the adopter. */
    public function submit(AdoptionRequest $request, User $adopter, Animal $animal): void
    {
        $request->setAdopter($adopter);
        $animal->addAdoptionRequest($request);
        $request->moveTo(AdoptionRequestStatus::New, $adopter);

        $this->em->persist($request);
        $this->em->flush();
    }

    /**
     * Steps this user may move the request to: the next steps for whoever manages
     * the animal, "cancel" for the adopter while the request is open.
     *
     * @return AdoptionRequestStatus[]
     */
    public function availableSteps(AdoptionRequest $request, User $user): array
    {
        if (AnimalVoter::canManage($user, $request->getAnimal())) {
            $steps = $request->status->nextSteps($request->kind);
            // Once the animal is adopted (through another request), only closing makes sense.
            if ($request->getAnimal()->status === Animal::STATUS_ADOPTED) {
                $steps = array_values(array_filter($steps, fn ($step) => in_array($step, [AdoptionRequestStatus::Refused, AdoptionRequestStatus::FosterEnded], true)));
            }

            return $steps;
        }

        // A foster in progress is ended by the association, not cancelled.
        if ($request->getAdopter() === $user && $request->isOpen() && $request->status !== AdoptionRequestStatus::Fostering) {
            return [AdoptionRequestStatus::Cancelled];
        }

        return [];
    }

    /**
     * @throws \DomainException when the move is not allowed for this user
     */
    public function move(AdoptionRequest $request, AdoptionRequestStatus $to, User $user, ?string $note = null): void
    {
        if (!in_array($to, $this->availableSteps($request, $user), true)) {
            throw new \DomainException(sprintf('Impossible de passer de « %s » à « %s ».', $request->status->label(), $to->label()));
        }
        if ($request->getAnimal()->isDeleted() && $to !== AdoptionRequestStatus::Refused && $to !== AdoptionRequestStatus::Cancelled) {
            throw new \DomainException('Cette annonce a été supprimée : la demande peut seulement être refusée ou annulée.');
        }

        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $request->moveTo($to, $user, $note);

        if ($to === AdoptionRequestStatus::Adopted) {
            $this->onAdopted($request);
        }

        $this->em->flush();
    }

    /** The animal is adopted: mark it, and close every other open request for it. */
    private function onAdopted(AdoptionRequest $adopted): void
    {
        $animal = $adopted->getAnimal();
        $animal->setStatus(Animal::STATUS_ADOPTED);

        foreach ($this->requests->findOpenForAnimal($animal) as $other) {
            if ($other === $adopted) {
                continue;
            }
            // Adoption ends the foster in progress (#33), and closes the other requests.
            $other->status === AdoptionRequestStatus::Fostering
                ? $other->moveTo(AdoptionRequestStatus::FosterEnded, null, self::FOSTER_ENDED_BECAUSE_ADOPTED)
                : $other->moveTo(AdoptionRequestStatus::Refused, null, self::CLOSED_BECAUSE_ADOPTED);
        }
    }
}
