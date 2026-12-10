<?php

namespace App\Controller;

use App\Animal\Species;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Twig\ImageExtension;
use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Entity\User;
use App\Form\Type\Search\AnimalType;
use App\Model\SearchAnimal;
use App\Repository\SavedSearchRepository;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Security\Voter\AnimalVoter;
use App\Service\FileService;
use App\Service\GeocoderService;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Share\QrCodeGenerator;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/animal', name: 'animal_')]
class AnimalController extends AbstractController
{
    /** Most animals shown on the map at once. */
    private const MAP_LIMIT = 500;

    public function __construct(
        private FileService $fileService,
        private ManagerRegistry $doctrine,
        private GeocoderService $geocoder
    ) {
    }

    #[Route('/create/{type}', name: 'create')]
    public function create(Request $request, string $type): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);

        // One form, for the species in the URL (#34).
        $species = Species::tryFrom($type) ?? throw $this->createNotFoundException('Espèce inconnue');
        $animal = $species->newAnimal();
        $form = $this->createForm($species->formType(), $animal, ['offers_foster' => $user->getOrganisation()->offersFoster ?? true]);
        if ($user->getOrganisation() instanceof Organisation) {
            $form->add('publishAs', ChoiceType::class, [
                'label' => 'Publier au nom de',
                'mapped' => false,
                'expanded' => true,
                'choices' => [$user->getOrganisation()->getName() => 'organisation', 'Moi-même (particulier)' => 'self'],
                'data' => 'organisation',
                'help' => 'Une annonce de l\'association reste la sienne si tu la quittes.',
            ]);
        }
        $form->add('save', SubmitType::class, [
            'label' => 'Ajouter à l\'adoption ',
            'attr' => ['class' => 'btn btn-primary'],
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->storePhotos($form, $animal);
            $animal->setManager($user);

            if ($user->getOrganisation() instanceof Organisation && $form->get('publishAs')->getData() !== 'self') {
                $animal->setOrganisation($user->getOrganisation());
            }

            // Si coords manquantes -> géocoder côté serveur
            if (!$animal->getLocation()?->lat || !$animal->getLocation()?->lng) {
                $q = sprintf('%s, %s %s, %s',
                    $animal->getAddress()->line1 ?? '',
                    $animal->getAddress()->postalCode ?? '',
                    $animal->getAddress()->city ?? '',
                    $animal->getAddress()->country ?? 'FR'
                );
                if ($geo = $this->geocoder->geocode($q)) {
                    $animal->getLocation()->lat = $geo['lat'];
                    $animal->getLocation()->lng = $geo['lng'];
                }
            }

            $entityManager = $this->doctrine->getManager();
            $entityManager->persist($animal);
            $entityManager->flush();

            $this->addFlash('success', 'Votre animal à été ajouté');
            return $this->redirectToRoute('animal_search');
        }

        return $this->render('animal/create.html.twig', [
            'species' => $species,
            'form' => $form,
        ]);
    }

    #[Route('/update/{id}', name: 'update')]
    #[IsGranted(AnimalVoter::MANAGE, subject: 'animal')]
    public function update(Request $request, Animal $animal): Response
    {
        $this->denyIfDeleted($animal);

        $form = $this->createForm(Species::of($animal)->formType(), $animal, ['offers_foster' => $animal->getOrganisation()->offersFoster ?? true]);
        $form->add('update', SubmitType::class, [
                'attr' => ['class' => 'btn btn-primary'],
            ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->storePhotos($form, $animal);

            $entityManager = $this->doctrine->getManager();
            $entityManager->flush();

            $this->addFlash('success', 'Votre animal à été modifié');
            return $this->redirectToRoute('user_animals');
        }

        return $this->render('animal/update.html.twig', [
            'form' => $form->createView(),
            'animal' => $animal,
        ]);
    }

    /** Photos come from unmapped fields (#14): the entity stores file names. */
    private function storePhotos(FormInterface $form, Animal $animal): void
    {
        $animal->setImages($this->fileService->updateImages(
            $animal->getImages(),
            $form->has('removeImages') ? $form->get('removeImages')->getData() : [],
            $form->get('newImages')->getData() ?? [],
            'animal/' . $animal->getType(),
        ));
    }

    #[Route('/search/{page}', name: 'search', requirements: ['page' => '\d+'])]
    public function search(Request $request, SavedSearchRepository $savedSearches, int $page = 1): Response
    {
        // "Modifier les critères" of a saved search: ?alert=<id> on the user's own one.
        $editedAlert = $request->query->has('alert') ? $savedSearches->find($request->query->getInt('alert')) : null;
        if ($editedAlert !== null && $editedAlert->user !== $this->getUser()) {
            $editedAlert = null;
        }

        $pageSize = max(1, $request->query->getInt('pageSize', 20));
        [$form, $searchAnimal, $placeNotFound] = $this->searchFrom($request);

        /** @var Paginator<Animal> $animalsPaginator */
        $animalsPaginator = $this->doctrine
            ->getRepository(Animal::class)
            ->findBySearch($searchAnimal, $page, $pageSize);

        return $this->render('animal/list.html.twig', [
            'form' => $form->createView(),
            'search' => $searchAnimal,
            'placeNotFound' => $placeNotFound,
            'animals' => $animalsPaginator,
            'totalAnimals' => count($animalsPaginator),
            'pageCount' => intval(ceil(count($animalsPaginator) / $pageSize)),
            'page' => $page,
            'listing' => $searchAnimal->listing,
            // List or map (#38): the map loads the same search as GeoJSON.
            'view' => $request->query->getString('view') === 'map' ? 'map' : 'list',
            'editedAlert' => $editedAlert,
        ]);
    }

    /** The animals of a search with a known location, for the map view (#38). */
    #[Route('/search.geojson', name: 'search_geojson', methods: ['GET'])]
    public function searchGeoJson(Request $request, ImageExtension $images): JsonResponse
    {
        [, $searchAnimal] = $this->searchFrom($request);
        $repository = $this->doctrine->getRepository(Animal::class);
        \assert($repository instanceof \App\Repository\Animal\AnimalRepository);
        /** @var Paginator<Animal> $animals */
        $animals = $repository->findBySearch($searchAnimal, 1, self::MAP_LIMIT);

        $features = [];
        foreach ($animals as $animal) {
            $point = $animal->getLocation();
            if ($point->lat === null || $point->lng === null) {
                continue;
            }
            $features[] = [
                'type' => 'Feature',
                'geometry' => ['type' => 'Point', 'coordinates' => [$point->lng, $point->lat]],
                'properties' => [
                    'id' => $animal->getId(),
                    'name' => $animal->getName(),
                    'species' => \constant($animal::class . '::LABEL'),
                    'city' => $animal->getAddress()->city,
                    'url' => $this->generateUrl('animal_display', ['id' => $animal->getId()]),
                    'photo' => $images->animalPhoto($animal),
                ],
            ];
        }

        return new JsonResponse([
            'type' => 'FeatureCollection',
            'features' => $features,
            // Where to center: the searched place, when it was found.
            'center' => $searchAnimal->hasCoordinates() ? ['lat' => $searchAnimal->geoLat, 'lng' => $searchAnimal->geoLng, 'radiusKm' => $searchAnimal->radiusKm] : null,
            'truncated' => count($animals) > self::MAP_LIMIT,
        ], headers: ['Content-Type' => 'application/geo+json']);
    }

    /**
     * Reads the search criteria from the query string, as the search page does.
     *
     * @return array{0: FormInterface, 1: SearchAnimal, 2: bool} form, criteria, whether the place was not found
     */
    private function searchFrom(Request $request): array
    {
        $searchAnimal = new SearchAnimal();
        $form = $this->createForm(AnimalType::class, $searchAnimal);
        $form->handleRequest($request);

        // Invalid criteria (a hand-edited URL) are dropped, the listing tab is kept.
        if ($form->isSubmitted() && !$form->isValid()) {
            $listing = $searchAnimal->listing;
            $searchAnimal = new SearchAnimal();
            $searchAnimal->listing = $listing;
        }
        if (!in_array($searchAnimal->listing, SearchAnimal::LISTINGS, true)) {
            $searchAnimal->listing = null;
        }

        $placeNotFound = false;
        if ($searchAnimal->hasPlace()) {
            $point = $this->geocoder->geocode($searchAnimal->place . ', France');
            if ($point !== null) {
                $searchAnimal->geoLat = $point['lat'];
                $searchAnimal->geoLng = $point['lng'];
            } else {
                $placeNotFound = true;
            }
        }

        return [$form, $searchAnimal, $placeNotFound];
    }

    /** QR code of the animal's page, for a poster at the shelter or on a stand (#78). */
    #[Route('/display/{id}/qr-code.{format}', name: 'qr_code', requirements: ['id' => '\d+', 'format' => 'png|svg'], methods: ['GET'])]
    public function qrCode(Animal $animal, string $format, QrCodeGenerator $qrCodes): Response
    {
        $this->denyIfDeleted($animal);

        return $qrCodes->response(
            $this->generateUrl('animal_display', ['id' => $animal->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            $format,
            'qr-code-' . $animal->getId(),
        );
    }

    #[Route('/display/{id}', name: 'display')]
    public function display(Animal $animal, AdoptionRequestRepository $adoptionRequests): Response
    {
        $this->denyIfDeleted($animal);
        $user = $this->getUser();

        return $this->render('animal/display.html.twig', [
            'animal' => $animal,
            // The visitor's request in progress for this animal, if any: replaces the "send" button.
            'myOpenRequest' => $user instanceof User ? $adoptionRequests->findOpenFor($user, $animal) : null,
            'otherAnimals' => $this->doctrine->getRepository(Animal::class)->findOthersFromOrganisation($animal),
        ]);
    }

    /** A private person who joined an association hands one of their animals over to it (#11). */
    #[Route('/entrust/{id}', name: 'entrust', methods: ['POST'])]
    #[IsGranted(AnimalVoter::MANAGE, subject: 'animal')]
    public function entrust(Request $request, Animal $animal): Response
    {
        $this->denyIfDeleted($animal);
        $user = $this->getUser();
        assert($user instanceof User);
        $organisation = $user->getOrganisation();
        if ($organisation === null || $animal->getOrganisation() !== null) {
            throw $this->createAccessDeniedException('Seul un animal personnel peut être confié à ton association.');
        }
        if (!$this->isCsrfTokenValid('entrust-animal-' . $animal->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide');
        }

        $animal->setOrganisation($organisation);
        $this->doctrine->getManager()->flush();
        $this->addFlash('success', sprintf('%s est maintenant une annonce de %s.', $animal->getName(), $organisation->getName()));

        return $this->redirectToRoute('animal_display', ['id' => $animal->getId()]);
    }

    #[Route('/delete/{id}', name: 'delete', methods: ['POST'])]
    #[IsGranted(AnimalVoter::MANAGE, subject: 'animal')]
    public function delete(Request $request, Animal $animal): Response
    {
        $this->denyIfDeleted($animal);

        if (!$this->isCsrfTokenValid('delete-animal-' . $animal->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide');
        }

        // Soft delete: the animal disappears from the site, its adoption requests are kept.
        $animal->softDelete();
        $this->doctrine->getManager()->flush();

        $this->addFlash('success', 'Votre animal à été supprimé');
        return $this->redirectToRoute('user_animals');
    }

    private function denyIfDeleted(Animal $animal): void
    {
        if ($animal->isDeleted()) {
            throw $this->createNotFoundException('Cette annonce a été supprimée');
        }
    }
}
