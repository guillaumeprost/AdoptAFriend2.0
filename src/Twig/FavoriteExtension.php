<?php

namespace App\Twig;

use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Repository\FavoriteRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * is_favorite(animal) in templates. The current user's favorite ids are loaded
 * once per request, so a page of cards costs one query, not one per card.
 */
final class FavoriteExtension implements ResetInterface
{
    /** @var array<int, true>|null */
    private ?array $ids = null;

    public function __construct(
        private readonly Security $security,
        private readonly FavoriteRepository $favorites,
    ) {
    }

    #[AsTwigFunction('is_favorite')]
    public function isFavorite(Animal $animal): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $this->ids ??= $this->favorites->findAnimalIdsOf($user);

        return isset($this->ids[$animal->getId()]);
    }

    /** Called when favorites change during the request, and between requests. */
    public function reset(): void
    {
        $this->ids = null;
    }
}
