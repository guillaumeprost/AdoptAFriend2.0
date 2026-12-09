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
    public const string WAITLISTED_BECAUSE_ACCEPTED = 'Une autre demande a été acceptée pour cet animal. Ta demande est gardée en liste d\'attente : si l\'adoption ne se fait pas, nous reviendrons vers toi.';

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
            $steps = $request->status->nextSteps();
            // Once the animal is adopted (through another request), only refusing makes sense.
            if ($request->getAnimal()->status === Animal::STATUS_ADOPTED) {
                $steps = array_values(array_filter($steps, fn ($step) => $step === AdoptionRequestStatus::Refused));
            }

            return $steps;
        }

        if ($request->getAdopter() === $user && $request->isOpen()) {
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

        if ($to === AdoptionRequestStatus::Accepted) {
            $this->onAccepted($request);
        }
        if ($to === AdoptionRequestStatus::Adopted) {
            $this->onAdopted($request);
        }

        $this->em->flush();
    }

    /** @return list<AdoptionRequest> the animal's waiting list, oldest request first */
    public function waitingList(Animal $animal): array
    {
        return $this->requests->findWaitlisted($animal);
    }

    /**
     * A family is accepted: the other requests still in progress go on the waiting
     * list instead of being refused, so they can be reactivated if it falls through (#46).
     */
    private function onAccepted(AdoptionRequest $accepted): void
    {
        foreach ($this->requests->findOpenForAnimal($accepted->getAnimal()) as $other) {
            if ($other !== $accepted && in_array($other->status, [AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing, AdoptionRequestStatus::Meeting], true)) {
                $other->moveTo(AdoptionRequestStatus::Waitlisted, null, self::WAITLISTED_BECAUSE_ACCEPTED);
            }
        }
    }

    /** The animal is adopted: mark it, and close every other open request for it (the waiting list too). */
    private function onAdopted(AdoptionRequest $adopted): void
    {
        $animal = $adopted->getAnimal();
        $animal->setStatus(Animal::STATUS_ADOPTED);

        foreach ($this->requests->findOpenForAnimal($animal) as $other) {
            if ($other !== $adopted) {
                $other->moveTo(AdoptionRequestStatus::Refused, null, self::CLOSED_BECAUSE_ADOPTED);
            }
        }
    }
}
