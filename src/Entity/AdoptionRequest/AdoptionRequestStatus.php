<?php

namespace App\Entity\AdoptionRequest;

/**
 * The steps of a request.
 *
 * Adoption:  New → Reviewing → Meeting → Accepted → Adopted
 * Foster:    New → Reviewing → Meeting → Fostering → FosterEnded (or Adopted, by the foster family itself)
 * Exits:     Refused (by the association), Cancelled (by the person who asked)
 * Aside:     Waitlisted, adoption requests waiting while another family is accepted (#46)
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
    case Fostering = 'fostering';
    case FosterEnded = 'foster_ended';
    case Waitlisted = 'waitlisted';

    /** The steps shown in the progress bar of an adoption request, in order. */
    public const array MAIN_PATH = [self::New, self::Reviewing, self::Meeting, self::Accepted, self::Adopted];
    /** The same for a foster request (#33). */
    public const array FOSTER_PATH = [self::New, self::Reviewing, self::Meeting, self::Fostering, self::FosterEnded];

    /** @return list<self> */
    public static function mainPath(RequestKind $kind): array
    {
        return $kind === RequestKind::Foster ? self::FOSTER_PATH : self::MAIN_PATH;
    }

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
            self::Fostering => 'Accueil en cours',
            self::FosterEnded => 'Accueil terminé',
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
            self::Fostering => 'success',
            self::FosterEnded => 'neutral',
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
            self::Fostering => 'Démarrer l\'accueil',
            self::FosterEnded => 'Terminer l\'accueil',
            self::Waitlisted => 'Mettre en liste d\'attente',
        };
    }

    /** Still going on: neither adopted, refused, cancelled nor a finished foster. */
    public function isOpen(): bool
    {
        return !in_array($this, [self::Adopted, self::Refused, self::Cancelled, self::FosterEnded], true);
    }

    /**
     * Steps the animal's managers can move the request to from this one.
     *
     * @return self[]
     */
    public function nextSteps(RequestKind $kind = RequestKind::Adoption): array
    {
        if ($kind === RequestKind::Foster) {
            return match ($this) {
                self::New => [self::Reviewing, self::Meeting, self::Refused],
                self::Reviewing => [self::Meeting, self::Fostering, self::Refused],
                self::Meeting => [self::Fostering, self::Reviewing, self::Refused],
                // The foster family often ends up adopting: no new request needed.
                self::Fostering => [self::FosterEnded, self::Adopted],
                // Ended by mistake: the association reopens it (#121).
                self::FosterEnded => [self::Fostering],
                self::Refused => [self::Reviewing],
                default => [],
            };
        }

        return match ($this) {
            self::New => [self::Reviewing, self::Meeting, self::Waitlisted, self::Refused],
            self::Reviewing => [self::Meeting, self::Accepted, self::Waitlisted, self::Refused],
            self::Meeting => [self::Accepted, self::Reviewing, self::Waitlisted, self::Refused],
            // Reactivated when the accepted adoption falls through.
            self::Waitlisted => [self::Reviewing, self::Refused],
            self::Accepted => [self::Adopted, self::Meeting, self::Refused],
            // A refusal can be reconsidered; adopted and cancelled are final.
            self::Refused => [self::Reviewing],
            default => [],
        };
    }

    /** @return self[] */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isOpen()));
    }
}
