<?php

namespace App\Controller;

use App\Entity\Animal\Animal;
use App\Entity\Favorite;
use App\Entity\User;
use App\Repository\FavoriteRepository;
use App\Twig\FavoriteExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Favorites: logged-in users save animals to find them later in "Mes favoris". */
final class FavoriteController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'favorite';

    public function __construct(
        private readonly FavoriteRepository $favorites,
        private readonly EntityManagerInterface $em,
        private readonly FavoriteExtension $favoriteExtension,
    ) {
    }

    #[Route('/user/favorites', name: 'user_favorites', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): Response
    {
        return $this->render('user/favorites.html.twig', [
            'animals' => $this->favorites->findAnimalsOf($user),
        ]);
    }

    /**
     * Adds the animal to the user's favorites, or removes it if it already is one.
     * Answers JSON to the card's heart button (fetch), and redirects back for the plain form.
     */
    #[Route('/favorite/{id}/toggle', name: 'favorite_toggle', methods: ['POST'])]
    public function toggle(Request $request, Animal $animal, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide');
        }
        if ($animal->isDeleted()) {
            throw $this->createNotFoundException('Cette annonce a été supprimée');
        }

        $favorite = $this->favorites->findOneFor($user, $animal);
        if ($favorite !== null) {
            $this->em->remove($favorite);
        } else {
            $this->em->persist(new Favorite($user, $animal));
        }
        $this->em->flush();
        $this->favoriteExtension->reset();

        $isFavorite = $favorite === null;

        if ($request->getPreferredFormat() === 'json') {
            return new JsonResponse(['favorite' => $isFavorite]);
        }

        $this->addFlash('success', $isFavorite
            ? sprintf('%s a été ajouté à tes favoris', $animal->getName())
            : sprintf('%s a été retiré de tes favoris', $animal->getName()));

        return $this->redirect($this->safeReferer($request) ?? $this->generateUrl('animal_display', ['id' => $animal->getId()]));
    }

    /** Only redirect back to a page of this site. */
    private function safeReferer(Request $request): ?string
    {
        $referer = $request->headers->get('referer');

        return $referer !== null && str_starts_with($referer, $request->getSchemeAndHttpHost() . '/') ? $referer : null;
    }
}
