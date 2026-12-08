<?php

namespace App\Model;

use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use Symfony\Component\HttpFoundation\Request;

/** Filters of the "Demandes reçues" page, read from the query string. */
final class ReceivedRequestsFilter
{
    public const string OPEN = 'open';
    public const string ALL = 'all';

    public function __construct(
        /** 'open', 'all', or an AdoptionRequestStatus value. */
        public readonly string $step = self::OPEN,
        public readonly ?int $animalId = null,
        public readonly bool $oldestFirst = false,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $step = $request->query->getString('step', self::OPEN);
        if (!in_array($step, [self::OPEN, self::ALL], true) && AdoptionRequestStatus::tryFrom($step) === null) {
            $step = self::OPEN;
        }
        $animalId = $request->query->getInt('animal');

        return new self($step, $animalId > 0 ? $animalId : null, $request->query->getString('sort') === 'oldest');
    }

    /** @return AdoptionRequestStatus[]|null null = no filter on the step */
    public function statuses(): ?array
    {
        return match ($this->step) {
            self::ALL => null,
            self::OPEN => AdoptionRequestStatus::open(),
            default => [AdoptionRequestStatus::from($this->step)],
        };
    }

    /** @return array<string, string|int> query parameters, to build links that keep the other filters */
    public function toQuery(): array
    {
        return array_filter([
            'step' => $this->step === self::OPEN ? null : $this->step,
            'animal' => $this->animalId,
            'sort' => $this->oldestFirst ? 'oldest' : null,
        ], fn ($value) => $value !== null);
    }
}
