<?php

namespace App\Service;

use App\Contract\AdoptionContract;
use App\Contract\ContractArchive;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\ContractSnapshot;
use App\Entity\AdoptionRequest\IdentityDocument;
use App\Entity\ValueObject\Address;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Repository\UserRepository;
use App\Notification\NotificationCenter;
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
    public const string REACTIVATED_BECAUSE_ACCEPTANCE_FELL = 'L\'adoption prévue ne se fait pas : ta demande est de nouveau à l\'étude. L\'association va revenir vers toi.';
    public const string CLOSED_BECAUSE_FOSTERED = 'L\'animal a trouvé une famille d\'accueil. Merci pour ta proposition !';
    public const string WAITLISTED_BECAUSE_ACCEPTED = 'Une autre demande a été acceptée pour cet animal. Ta demande est gardée en liste d\'attente : si l\'adoption ne se fait pas, nous reviendrons vers toi.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdoptionRequestRepository $requests,
        private readonly NotificationCenter $notifications,
        private readonly UserRepository $users,
        private readonly ContractArchive $contracts,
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

        // A foster offer is announced as such, not as an adoption (#118).
        $foster = $request->kind === RequestKind::Foster;
        $this->notifications->notify(
            $this->managersOf($animal),
            sprintf($foster ? 'Nouvelle demande d\'accueil pour %s' : 'Nouvelle demande d\'adoption pour %s', $animal->getName()),
            'adoption-request_display',
            ['id' => $request->getId()],
            sprintf($foster ? '%s %s propose d\'accueillir %s.' : '%s %s souhaite adopter %s.', $adopter->firstName, $adopter->name, $animal->getName()),
            $adopter,
        );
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
            // One accepted family at a time (#132).
            if ($this->acceptedElsewhere($request) !== null) {
                $steps = array_values(array_filter($steps, fn ($step) => $step !== AdoptionRequestStatus::Accepted));
            }
            // Reopening a foster (#121) only while no other one has started.
            $current = $request->getAnimal()->currentFoster();
            if ($request->status === AdoptionRequestStatus::FosterEnded && $current !== null && $current !== $request) {
                $steps = array_values(array_filter($steps, fn ($step) => $step !== AdoptionRequestStatus::Fostering));
            }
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
        if ($to === AdoptionRequestStatus::Accepted && ($other = $this->acceptedElsewhere($request)) !== null) {
            throw new \DomainException(sprintf(
                'La demande de %s %s est déjà acceptée pour %s : refuse-la ou reviens à l\'étape « Rencontre » avant d\'en accepter une autre.',
                $other->getAdopter()->firstName,
                $other->getAdopter()->name,
                $request->getAnimal()->getName(),
            ));
        }
        if (!in_array($to, $this->availableSteps($request, $user), true)) {
            throw new \DomainException(sprintf('Impossible de passer de « %s » à « %s ».', $request->status->label(), $to->label()));
        }
        if ($request->getAnimal()->isDeleted() && $to !== AdoptionRequestStatus::Refused && $to !== AdoptionRequestStatus::Cancelled) {
            throw new \DomainException('Cette annonce a été supprimée : la demande peut seulement être refusée ou annulée.');
        }

        $note = $note !== null && trim($note) !== '' ? trim($note) : null;
        $from = $request->status;
        $request->moveTo($to, $user, $note);

        if ($to === AdoptionRequestStatus::Accepted) {
            $this->onAccepted($request);
        }
        if ($from === AdoptionRequestStatus::Accepted && $to !== AdoptionRequestStatus::Adopted) {
            $this->onAcceptanceWithdrawn($request);
        }
        if ($to === AdoptionRequestStatus::Adopted) {
            $this->onAdopted($request);
        }
        if ($to === AdoptionRequestStatus::Fostering) {
            $this->onFostering($request);
        }
        // The contract is frozen as it stands at these steps (#133).
        if (in_array($to, [AdoptionRequestStatus::Accepted, AdoptionRequestStatus::Adopted, AdoptionRequestStatus::Fostering], true)) {
            $this->contracts->freeze($request, $user);
        }
        $this->notifyMove($request, $to, $user, $note);

        $this->em->flush();
    }

    /**
     * The association plans (or cancels) the meeting with the family, who hears about it (#134).
     *
     * @throws \DomainException outside the "Rencontre" step, or for a date already past
     */
    public function planMeeting(AdoptionRequest $request, ?\DateTimeImmutable $at, User $user): void
    {
        if (!AnimalVoter::canManage($user, $request->getAnimal())) {
            throw new \DomainException('Seule l\'association peut planifier la rencontre.');
        }
        if ($request->status !== AdoptionRequestStatus::Meeting) {
            throw new \DomainException('La date de rencontre se fixe à l\'étape « Rencontre ».');
        }
        if ($at !== null && $at <= new \DateTimeImmutable()) {
            throw new \DomainException('Choisis une date à venir.');
        }

        $request->planMeeting($at);
        $animal = $request->getAnimal();
        $this->notifications->notify(
            [$request->getAdopter()],
            $at !== null
                ? sprintf('Rencontre avec %s le %s', $animal->getName(), self::formatMeeting($at))
                : sprintf('La rencontre avec %s est à replanifier', $animal->getName()),
            'adoption-request_display',
            ['id' => $request->getId()],
            null,
            $user,
        );
        $this->em->flush();
    }

    /**
     * Daily reminders (#134): the association hears about requests left without an
     * answer (again each week while they stay so), and both sides about tomorrow's meetings.
     *
     * @return array{dormant: int, meetings: int}
     */
    public function sendReminders(\DateTimeImmutable $now): array
    {
        $dormant = 0;
        $before = $now->modify(sprintf('-%d days', AdoptionRequest::DORMANT_AFTER_DAYS));
        foreach ($this->requests->findDormant($before, $before) as $request) {
            $adopter = $request->getAdopter();
            $this->notifications->notify(
                $this->managersOf($request->getAnimal()),
                sprintf('La demande de %s %s pour %s attend une réponse depuis %d jours', $adopter->firstName, $adopter->name, $request->getAnimal()->getName(), $request->dormantDays($now)),
                'adoption-request_display',
                ['id' => $request->getId()],
                'Un message ou un changement d\'étape suffit à rassurer la famille.',
            );
            $request->remindedAt = $now;
            ++$dormant;
        }

        $meetings = 0;
        foreach ($this->requests->findMeetingsToRemind($now, $now->modify('+1 day')) as $request) {
            $animal = $request->getAnimal();
            $when = self::formatMeeting($request->meetingAt ?? $now);
            $this->notifications->notify(
                [$request->getAdopter()],
                sprintf('Rappel : rencontre avec %s le %s', $animal->getName(), $when),
                'adoption-request_display',
                ['id' => $request->getId()],
            );
            $this->notifications->notify(
                $this->managersOf($animal),
                sprintf('Rappel : rencontre avec %s %s pour %s le %s', $request->getAdopter()->firstName, $request->getAdopter()->name, $animal->getName(), $when),
                'adoption-request_display',
                ['id' => $request->getId()],
            );
            $request->meetingRemindedAt = $now;
            ++$meetings;
        }
        $this->em->flush();

        return ['dormant' => $dormant, 'meetings' => $meetings];
    }

    private static function formatMeeting(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d/m/Y à H\hi');
    }

    /**
     * The adopter gives their postal address for the contract, which gets a new version (#133).
     *
     * @throws \DomainException
     */
    public function giveAddress(AdoptionRequest $request, Address $address, User $user): ContractSnapshot
    {
        $this->assertContractParty($request, $user);
        foreach (['line1' => 'l\'adresse', 'postalCode' => 'le code postal', 'city' => 'la ville'] as $field => $label) {
            if (trim((string) $address->$field) === '') {
                throw new \DomainException(sprintf('Indique %s.', $label));
            }
        }
        $request->adopterAddress->line1 = trim((string) $address->line1);
        $request->adopterAddress->line2 = trim((string) $address->line2) ?: null;
        $request->adopterAddress->postalCode = trim((string) $address->postalCode);
        $request->adopterAddress->city = trim((string) $address->city);
        $snapshot = $this->contracts->freeze($request, $user);
        $this->em->flush();

        return $snapshot;
    }

    /**
     * The association notes the identity document it checked (type only), or clears it;
     * the contract gets a new version (#133).
     *
     * @throws \DomainException
     */
    public function checkIdentity(AdoptionRequest $request, ?IdentityDocument $document, User $user): ContractSnapshot
    {
        $this->assertContractManager($request, $user);
        $request->checkIdentity($document);
        $snapshot = $this->contracts->freeze($request, $user);
        $this->em->flush();

        return $snapshot;
    }

    /**
     * The association regenerates the contract, e.g. after correcting the animal's details (#133).
     *
     * @throws \DomainException
     */
    public function refreshContract(AdoptionRequest $request, User $user): ContractSnapshot
    {
        $this->assertContractManager($request, $user);
        $snapshot = $this->contracts->freeze($request, $user);
        $this->em->flush();

        return $snapshot;
    }

    /**
     * The adopter agrees online to the latest version of the contract, the one
     * they read: an older version cannot be agreed to (#133).
     *
     * @throws \DomainException
     */
    public function agreeToContract(AdoptionRequest $request, int $version, User $user, string $ip): ContractSnapshot
    {
        $this->assertContractParty($request, $user);
        $latest = $request->latestContract(AdoptionContract::title($request));
        if ($latest === null || $latest->version !== $version) {
            throw new \DomainException('Le contrat a changé depuis que tu l\'as ouvert : relis la dernière version avant de t\'engager.');
        }
        if (!$request->hasAdopterAddress()) {
            throw new \DomainException('Indique d\'abord ton adresse : elle figure au contrat.');
        }
        if ($latest->agreedAt !== null) {
            return $latest;
        }
        $latest->agree($ip);
        $animal = $request->getAnimal();
        $this->notifications->notify(
            $this->managersOf($animal),
            sprintf('%s %s a accepté %s de %s', $user->firstName, $user->name, mb_strtolower(mb_substr($latest->title, 0, 1)) . mb_substr($latest->title, 1), $animal->getName()),
            'adoption-request_display',
            ['id' => $request->getId()],
            sprintf('Version %d, acceptée en ligne le %s.', $latest->version, $latest->agreedAt?->format('d/m/Y à H\hi')),
            $user,
        );
        $this->em->flush();

        return $latest;
    }

    private function assertContractParty(AdoptionRequest $request, User $user): void
    {
        if ($request->getAdopter() !== $user) {
            throw new \DomainException('Seul l\'adoptant peut faire cela.');
        }
        if (!AdoptionContract::isAvailable($request)) {
            throw new \DomainException('Le contrat n\'est pas encore disponible pour cette demande.');
        }
    }

    private function assertContractManager(AdoptionRequest $request, User $user): void
    {
        if (!AnimalVoter::canManage($user, $request->getAnimal())) {
            throw new \DomainException('Seule l\'association peut faire cela.');
        }
        if (!AdoptionContract::isAvailable($request)) {
            throw new \DomainException('Le contrat n\'est pas encore disponible pour cette demande.');
        }
    }

    /** The other adoption request already accepted for the same animal, if any (#132). */
    public function acceptedElsewhere(AdoptionRequest $request): ?AdoptionRequest
    {
        foreach ($this->requests->findOpenForAnimal($request->getAnimal()) as $other) {
            if ($other !== $request && $other->status === AdoptionRequestStatus::Accepted) {
                return $other;
            }
        }

        return null;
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
        $animal = $accepted->getAnimal();
        foreach ($this->requests->findOpenForAnimal($animal) as $other) {
            // Adoption requests only: the foster path (#33) has no waiting list.
            if ($other === $accepted || $other->kind !== RequestKind::Adoption
                || !in_array($other->status, [AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing, AdoptionRequestStatus::Meeting], true)) {
                continue;
            }
            $other->moveTo(AdoptionRequestStatus::Waitlisted, null, self::WAITLISTED_BECAUSE_ACCEPTED);
            $this->notifications->notify(
                [$other->getAdopter()],
                sprintf('Ta demande pour %s est en liste d\'attente', $animal->getName()),
                'adoption-request_display',
                ['id' => $other->getId()],
                self::WAITLISTED_BECAUSE_ACCEPTED,
            );
        }
    }

    /**
     * The accepted family will not adopt after all (refused, cancelled, back to a
     * meeting): the waiting list is studied again, as promised to those families (#131).
     */
    private function onAcceptanceWithdrawn(AdoptionRequest $withdrawn): void
    {
        $animal = $withdrawn->getAnimal();
        $reactivated = 0;
        foreach ($this->requests->findWaitlisted($animal) as $waiting) {
            if ($waiting === $withdrawn) {
                continue;
            }
            $waiting->moveTo(AdoptionRequestStatus::Reviewing, null, self::REACTIVATED_BECAUSE_ACCEPTANCE_FELL);
            $this->notifications->notify(
                [$waiting->getAdopter()],
                sprintf('Ta demande pour %s est de nouveau à l\'étude', $animal->getName()),
                'adoption-request_display',
                ['id' => $waiting->getId()],
                self::REACTIVATED_BECAUSE_ACCEPTANCE_FELL,
            );
            ++$reactivated;
        }
        if ($reactivated > 0) {
            $this->notifications->notify(
                $this->managersOf($animal),
                sprintf('%s cherche de nouveau une famille : %d demande%s de la liste d\'attente à étudier', $animal->getName(), $reactivated, $reactivated > 1 ? 's' : ''),
                'adoption-request_received',
                ['animal' => $animal->getId(), 'step' => AdoptionRequestStatus::Reviewing->value],
            );
        }
    }

    /**
     * A foster starts: the animal has one foster family, so the other foster offers
     * still open are closed, each family told why (#123). Adoption requests go on.
     */
    private function onFostering(AdoptionRequest $fostering): void
    {
        $animal = $fostering->getAnimal();
        foreach ($this->requests->findOpenForAnimal($animal) as $other) {
            if ($other === $fostering || $other->kind !== RequestKind::Foster) {
                continue;
            }
            $other->moveTo(AdoptionRequestStatus::Refused, null, self::CLOSED_BECAUSE_FOSTERED);
            $this->notifications->notify(
                [$other->getAdopter()],
                sprintf('%s a trouvé une famille d\'accueil', $animal->getName()),
                'adoption-request_display',
                ['id' => $other->getId()],
                self::CLOSED_BECAUSE_FOSTERED,
            );
        }
    }

    /** The animal is adopted: mark it, and close every other open request for it (the waiting list too). */
    private function onAdopted(AdoptionRequest $adopted): void
    {
        $animal = $adopted->getAnimal();
        $animal->setStatus(Animal::STATUS_ADOPTED);
        // No longer offered: the listing must not say otherwise (#135).
        $animal->setForAdoption(false)->setForFoster(false);

        foreach ($this->requests->findOpenForAnimal($animal) as $other) {
            if ($other === $adopted) {
                continue;
            }
            // Adoption ends the foster in progress (#33), and closes the other requests.
            $fostering = $other->status === AdoptionRequestStatus::Fostering;
            $note = $fostering ? self::FOSTER_ENDED_BECAUSE_ADOPTED : self::CLOSED_BECAUSE_ADOPTED;
            $other->moveTo($fostering ? AdoptionRequestStatus::FosterEnded : AdoptionRequestStatus::Refused, null, $note);
            $this->notifications->notify(
                [$other->getAdopter()],
                sprintf('%s a été adopté', $animal->getName()),
                'adoption-request_display',
                ['id' => $other->getId()],
                $note,
            );
        }
    }

    /**
     * A message on the request reaches the other side. Internal notes stay
     * between the association's members and notify nobody.
     */
    public function notifyMessage(AdoptionRequest $request, string $content, User $author, bool $internal): void
    {
        if ($internal) {
            return;
        }
        $animal = $request->getAnimal();
        $excerpt = mb_strlen($content) > 300 ? mb_substr($content, 0, 300) . '…' : $content;
        $fromAdopter = $author === $request->getAdopter();

        $this->notifications->notify(
            $fromAdopter ? $this->managersOf($animal) : [$request->getAdopter()],
            $fromAdopter
                ? sprintf('Nouveau message de %s %s à propos de %s', $author->firstName, $author->name, $animal->getName())
                : sprintf('Nouveau message de l\'association à propos de %s', $animal->getName()),
            'adoption-request_display',
            ['id' => $request->getId()],
            $excerpt,
            $author,
        );
    }

    /** The other side of the request hears about the move. */
    private function notifyMove(AdoptionRequest $request, AdoptionRequestStatus $to, User $actor, ?string $note): void
    {
        $animal = $request->getAnimal();
        $link = ['id' => $request->getId()];

        if ($to === AdoptionRequestStatus::Cancelled) {
            $adopter = $request->getAdopter();
            $this->notifications->notify(
                $this->managersOf($animal),
                sprintf('%s %s a annulé sa demande pour %s', $adopter->firstName, $adopter->name, $animal->getName()),
                'adoption-request_display',
                $link,
                $note,
                $actor,
            );

            return;
        }

        $title = match ($to) {
            AdoptionRequestStatus::Reviewing => sprintf('Ta demande pour %s est en cours d\'étude', $animal->getName()),
            AdoptionRequestStatus::Meeting => sprintf('Une rencontre avec %s est prévue', $animal->getName()),
            AdoptionRequestStatus::Accepted => sprintf('Bonne nouvelle : ta demande pour %s est acceptée !', $animal->getName()),
            AdoptionRequestStatus::Adopted => sprintf('Félicitations, %s fait maintenant partie de ta famille !', $animal->getName()),
            AdoptionRequestStatus::Refused => sprintf('Ta demande pour %s n\'a pas été retenue', $animal->getName()),
            // The two big moments of a foster (#119).
            AdoptionRequestStatus::Fostering => $request->lastChange()?->from === AdoptionRequestStatus::FosterEnded
                ? sprintf('L\'accueil de %s reprend', $animal->getName())
                : sprintf('C\'est parti : l\'accueil de %s démarre !', $animal->getName()),
            AdoptionRequestStatus::FosterEnded => sprintf('L\'accueil de %s est terminé : merci pour tout !', $animal->getName()),
            default => sprintf('Ta demande pour %s : %s', $animal->getName(), $to->label()),
        };
        $this->notifications->notify([$request->getAdopter()], $title, 'adoption-request_display', $link, $note, $actor);
    }

    /**
     * Who manages the animal: its manager and its organisation's members.
     *
     * @return list<User>
     */
    private function managersOf(Animal $animal): array
    {
        $managers = [$animal->getManager()];
        foreach ($animal->getOrganisation()?->getUsers() ?? [] as $member) {
            $managers[] = $member;
        }

        // Same rule as the voter (#11): an association's animal is followed by its
        // current members only, not by a member who published it and has left.
        $managers = array_values(array_unique(array_filter($managers, fn ($user) => $user instanceof User && AnimalVoter::canManage($user, $animal)), SORT_REGULAR));

        // Nobody left to follow the animal (association without members): the
        // platform team hears about it instead of nobody (#135).
        return $managers !== [] ? $managers : $this->users->findPlatformAdmins();
    }
}
