<?php

namespace App\Controller;

use App\Alert\SavedSearchMatcher;
use App\Entity\Alert\AlertFrequency;
use App\Entity\Alert\SavedSearch;
use App\Entity\User;
use App\Repository\SavedSearchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Saved searches and their email alerts (#37). */
#[Route('/alerts', name: 'alert_')]
final class SavedSearchController extends AbstractController
{
    public const CSRF_ID = 'saved-search';
    private const MAX_PER_USER = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SavedSearchRepository $searches,
        private readonly SavedSearchMatcher $matcher,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): Response
    {
        $searches = $this->searches->findFor($user);

        return $this->render('alert/list.html.twig', [
            'searches' => $searches,
            'summaries' => array_map(fn (SavedSearch $search) => $this->matcher->summary($search->criteria), $searches),
            'frequencies' => AlertFrequency::cases(),
        ]);
    }

    /** "Enregistrer cette recherche" on the results page: the criteria come in the query string. */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] User $user, ValidatorInterface $validator): Response
    {
        $this->assertCsrf($request);
        parse_str($request->getPayload()->getString('criteria'), $query);
        $criteria = $this->matcher->criteriaFrom($query);
        if ($criteria === null) {
            $this->addFlash('warning', 'Ces critères de recherche ne sont pas valides.');

            return $this->redirectToRoute('animal_search');
        }
        if (count($this->searches->findFor($user)) >= self::MAX_PER_USER) {
            $this->addFlash('warning', sprintf('Tu as déjà %d alertes : supprimes-en une pour en créer une autre.', self::MAX_PER_USER));

            return $this->redirectToRoute('alert_list');
        }

        $search = new SavedSearch($user, $criteria);
        $name = trim($request->getPayload()->getString('name'));
        $search->name = $name !== '' ? mb_substr($name, 0, 120) : $this->matcher->describe($criteria);
        $search->frequency = AlertFrequency::tryFrom($request->getPayload()->getString('frequency')) ?? AlertFrequency::Daily;
        if (count($validator->validate($search)) > 0) {
            $this->addFlash('warning', 'Donne un nom à ton alerte.');

            return $this->redirectToRoute('animal_search', $query);
        }
        $this->em->persist($search);
        $this->em->flush();

        $this->addFlash('success', sprintf('Alerte « %s » créée : tu recevras un email quand un nouvel animal correspondra.', $search->name));

        return $this->redirectToRoute('alert_list');
    }

    #[Route('/{id}', name: 'update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(SavedSearch $search, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertOwnedAndCsrf($search, $user, $request);
        $payload = $request->getPayload();
        $name = trim($payload->getString('name'));
        if ($name !== '') {
            $search->name = mb_substr($name, 0, 120);
        }
        $search->frequency = AlertFrequency::tryFrom($payload->getString('frequency')) ?? $search->frequency;
        $search->setEnabled($payload->getBoolean('enabled'));
        $this->em->flush();
        $this->addFlash('success', sprintf('Alerte « %s » enregistrée%s.', $search->name, $search->enabled ? '' : ' (désactivée)'));

        return $this->redirectToRoute('alert_list');
    }

    /** "Mettre à jour la recherche" on the results page, opened from "Modifier les critères". */
    #[Route('/{id}/criteria', name: 'criteria', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function criteria(SavedSearch $search, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertOwnedAndCsrf($search, $user, $request);
        parse_str($request->getPayload()->getString('criteria'), $query);
        $criteria = $this->matcher->criteriaFrom($query);
        if ($criteria === null) {
            $this->addFlash('warning', 'Ces critères de recherche ne sont pas valides.');

            return $this->redirectToRoute('animal_search', ['alert' => $search->id]);
        }
        $search->changeCriteria($criteria);
        $this->em->flush();
        $this->addFlash('success', sprintf('Critères de « %s » mis à jour.', $search->name));

        return $this->redirectToRoute('alert_list');
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(SavedSearch $search, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertOwnedAndCsrf($search, $user, $request);
        $this->em->remove($search);
        $this->em->flush();
        $this->addFlash('success', sprintf('Alerte « %s » supprimée.', $search->name));

        return $this->redirectToRoute('alert_list');
    }

    /** The link of the emails: works without logging in, thanks to its signature. */
    #[Route('/{id}/unsubscribe', name: 'unsubscribe', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function unsubscribe(SavedSearch $search, Request $request, UriSigner $signer): Response
    {
        if (!$signer->checkRequest($request)) {
            // A plain 403, not the login page: logging in wouldn't fix a forged link.
            throw new AccessDeniedHttpException('Lien de désabonnement invalide.');
        }
        $search->setEnabled(false);
        $this->em->flush();

        return $this->render('alert/unsubscribed.html.twig', ['search' => $search]);
    }

    private function assertOwnedAndCsrf(SavedSearch $search, User $user, Request $request): void
    {
        if ($search->user !== $user) {
            throw $this->createNotFoundException();
        }
        $this->assertCsrf($request);
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
