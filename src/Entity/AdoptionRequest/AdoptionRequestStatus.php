<?php

namespace App\Entity\AdoptionRequest;

/**
 * The steps of an adoption request.
 *
 * Main path:  New → Reviewing → Meeting → Accepted → Adopted
 * Exits:      Refused (by the association), Cancelled (by the adopter)
 * Aside:      Waitlisted, while another family's request is accepted (#46)
 */
enum AdoptionRequestStatus: string
{
    case New = 'new';
    case Reviewing = 'reviewing';
    case Meeting = 'meeting';
    case Accepted = 'accepted';
    case Adopted = 'adopted';
    case Refused = 'refused';
    case Cancelled = 'cancelled';
    case Waitlisted = 'waitlisted';

    /** The steps shown in the progress bar, in order. */
    public const array MAIN_PATH = [self::New, self::Reviewing, self::Meeting, self::Accepted, self::Adopted];

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouvelle',
            self::Reviewing => 'En étude',
            self::Meeting => 'Rencontre prévue',
            self::Accepted => 'Acceptée',
            self::Adopted => 'Adopté !',
            self::Refused => 'Refusée',
            self::Cancelled => 'Annulée',
            self::Waitlisted => 'En liste d\'attente',
        };
    }

    /** Badge tone from the design system. */
    public function tone(): string
    {
        return match ($this) {
            self::New => 'brand',
            self::Reviewing => 'warning',
            self::Meeting => 'accent',
            self::Accepted => 'info',
            self::Adopted => 'success',
            self::Refused => 'danger',
            self::Cancelled => 'neutral',
            self::Waitlisted => 'warning',
        };
    }

    /** Label of the action that moves a request to this step. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::New => 'Remettre en nouvelle',
            self::Reviewing => 'Passer en étude',
            self::Meeting => 'Prévoir une rencontre',
            self::Accepted => 'Accepter la demande',
            self::Adopted => 'Confirmer l\'adoption',
            self::Refused => 'Refuser la demande',
            self::Cancelled => 'Annuler ma demande',
            self::Waitlisted => 'Mettre en liste d\'attente',
        };
    }

    /** Still being processed: neither adopted, refused nor cancelled. */
    public function isOpen(): bool
    {
        return !in_array($this, [self::Adopted, self::Refused, self::Cancelled], true);
    }

    /**
     * Steps the animal's managers can move the request to from this one.
     *
     * @return self[]
     */
    public function nextSteps(): array
    {
        return match ($this) {
            self::New => [self::Reviewing, self::Meeting, self::Waitlisted, self::Refused],
            self::Reviewing => [self::Meeting, self::Accepted, self::Waitlisted, self::Refused],
            self::Meeting => [self::Accepted, self::Reviewing, self::Waitlisted, self::Refused],
            // Reactivated when the accepted adoption falls through.
            self::Waitlisted => [self::Reviewing, self::Refused],
            self::Accepted => [self::Adopted, self::Meeting, self::Refused],
            // A refusal can be reconsidered; adopted and cancelled are final.
            self::Refused => [self::Reviewing],
            self::Adopted, self::Cancelled => [],
        };
    }

    /** @return self[] */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isOpen()));
    }
}
