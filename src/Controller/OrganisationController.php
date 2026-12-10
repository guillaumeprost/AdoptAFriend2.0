<?php

namespace App\Controller;

use Symfony\Component\Security\Http\Attribute\CurrentUser;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Repository\MembershipRequestRepository;
use App\Repository\OrganisationRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use App\Share\QrCodeGenerator;
use App\Entity\Organisation;
use App\Repository\Animal\AnimalRepository;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Form\Type\OrganisationType;
use App\Model\SearchOrganisation;
use App\Service\FileService;
use App\Service\GeocoderService;
use App\Service\OrganisationGeocoder;
use App\Security\Voter\OrganisationVoter;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/organisation', name: 'organisation_')]
class OrganisationController extends AbstractController
{
    /** Animals per page of the association's dashboard (#106). */
    public const int DASHBOARD_ANIMALS_PAGE_SIZE = 12;

    public const SEARCH_PAGE_SIZE = 18;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly FileService $fileService,
        private readonly OrganisationGeocoder $organisationGeocoder,
    ) {
    }
    #[Route('/dashboard', name: 'dashboard')]
    public function dashboard(Request $request, #[CurrentUser] User $user, AdoptionRequestRepository $requests, MembershipRequestRepository $membershipRequests): Response
    {
        $organisation = $user->getOrganisation();

        if (!$organisation instanceof Organisation) {
            return $this->redirectToRoute('organisation_create');
        }

        // The five latest requests, and the animals one page at a time (#106).
        $animalsPage = max(1, $request->query->getInt('page', 1));
        $animalRepository = $this->doctrine->getRepository(\App\Entity\Animal\Animal::class);
        \assert($animalRepository instanceof AnimalRepository);
        $animals = $animalRepository->paginateActiveOf($organisation, $animalsPage, self::DASHBOARD_ANIMALS_PAGE_SIZE);

        return $this->render('organisation/dashboard.html.twig', [
            'organisation' => $organisation,
            'openReceived' => $requests->findReceivedBy($user, limit: 5),
            'openReceivedCount' => $requests->countOpenReceivedBy($user),
            'animals' => $animals,
            'animalsCount' => count($animals),
            'animalsPage' => $animalsPage,
            'animalsPageCount' => (int) ceil(count($animals) / self::DASHBOARD_ANIMALS_PAGE_SIZE),
            'counts' => $requests->countReceivedByStatus($user),
            'pendingJoinRequests' => $membershipRequests->countPendingFor($organisation),
        ]);
    }

    /** The associations, by name and around a place (#73): GET criteria, so pages and links keep them. */
    #[Route('/search/{page}', name: 'search', requirements: ['page' => '\d+'])]
    public function search(Request $request, GeocoderService $geocoder, int $page = 1): Response
    {
        $searchOrganisation = new SearchOrganisation();
        $form = $this->createForm(\App\Form\Type\Search\OrganisationType::class, $searchOrganisation);
        $form->handleRequest($request);
        if ($form->isSubmitted() && !$form->isValid()) {
            // A hand-edited radius: keep the other criteria with the default radius.
            $searchOrganisation->radiusKm = 50;
        }

        $placeNotFound = false;
        if ($searchOrganisation->hasPlace()) {
            $point = $geocoder->geocode($searchOrganisation->place . ', France');
            if ($point !== null) {
                $searchOrganisation->geoLat = $point['lat'];
                $searchOrganisation->geoLng = $point['lng'];
            } else {
                $placeNotFound = true;
            }
        }

        $page = max(1, $page);
        $repository = $this->doctrine->getRepository(Organisation::class);
        assert($repository instanceof \App\Repository\OrganisationRepository);
        $organisations = $repository->findBySearch($searchOrganisation, $page, self::SEARCH_PAGE_SIZE);
        $total = count($organisations);

        $distances = [];
        if ($searchOrganisation->hasCoordinates()) {
            foreach ($organisations as $organisation) {
                $distances[$organisation->getId()] = $organisation->distanceKmFrom((float) $searchOrganisation->geoLat, (float) $searchOrganisation->geoLng);
            }
        }

        return $this->render('organisation/list.html.twig', [
            'form' => $form->createView(),
            'search' => $searchOrganisation,
            'organisations' => $organisations,
            'distances' => $distances,
            'placeNotFound' => $placeNotFound,
            'total' => $total,
            'pageCount' => max(1, (int) ceil($total / self::SEARCH_PAGE_SIZE)),
            'page' => $page,
        ]);
    }

    #[Route('/create', name: 'create')]
    public function create(Request $request): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);

        // One association per account (#108): say so instead of a 500.
        if (($current = $user->getOrganisation()) instanceof Organisation) {
            $this->addFlash('warning', sprintf(
                'Tu fais déjà partie de %s : un compte ne peut appartenir qu\'à une association. Pour en créer une autre, quitte d\'abord %s depuis la page Équipe.',
                $current->getName(),
                $current->getName(),
            ));

            return $this->redirectToRoute('organisation_dashboard');
        }

        // Guided creation (#126): the association exists from the first step, the
        // next ones fill it in and can all be skipped and done later.
        $organisation = new Organisation();
        $form = $this->createForm(OrganisationType::class, $organisation, ['fields' => self::ONBOARDING['identite']['fields']]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Its creator administers it (#32).
            $organisation->addUser($user, OrganisationRole::Admin);

            $this->doctrine->getManager()->persist($organisation);
            $this->doctrine->getManager()->flush();

            $this->addFlash('success', sprintf('L\'association « %s » est créée : tu en es l\'administrateur. Encore quelques étapes pour compléter sa page.', $organisation->getName()));

            return $this->redirectToRoute('organisation_onboarding', ['step' => 'adresse']);
        }

        return $this->renderOnboarding('identite', $form, null);
    }

    /** Steps of the guided creation (#126), in order. Only the first one is required. */
    public const array ONBOARDING = [
        'identite' => ['title' => 'Identité', 'fields' => ['name', 'description', 'kind', 'caredSpecies']],
        'adresse' => ['title' => 'Localisation', 'fields' => ['addressLine1', 'addressLine2', 'postalCode', 'city', 'country']],
        'apparence' => ['title' => 'Logo et photos', 'fields' => ['logoFile', 'useColor', 'color', 'newImages']],
        'adoption' => ['title' => 'Adoption et accueil', 'fields' => ['offersFoster', 'signature']],
        'adhesion' => ['title' => 'Bénévoles', 'fields' => ['openToMembers']],
        'contact' => ['title' => 'Contact', 'fields' => ['mission', 'publicEmail', 'phone', 'website', 'facebook', 'instagram', 'interventionArea', 'openingHours']],
        'formulaires' => ['title' => 'Formulaires', 'fields' => null],
        'termine' => ['title' => 'C\'est prêt', 'fields' => null],
    ];

    #[Route('/bienvenue/{step}', name: 'onboarding', requirements: ['step' => 'adresse|apparence|adoption|adhesion|contact|formulaires|termine'])]
    public function onboarding(string $step, Request $request): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);
        $organisation = $user->getOrganisation();
        if (!$organisation instanceof Organisation) {
            return $this->redirectToRoute('organisation_create');
        }
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $organisation);

        $fields = self::ONBOARDING[$step]['fields'];
        if ($fields === null) {
            return $this->renderOnboarding($step, null, $organisation);
        }

        $form = $this->createForm(OrganisationType::class, $organisation, ['fields' => $fields]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->storeUploads($form, $organisation);
            if ($step === 'adresse') {
                $this->organisationGeocoder->locate($organisation); // for the search by distance (#73)
            }
            $this->doctrine->getManager()->flush();

            return $this->redirectToRoute('organisation_onboarding', ['step' => $this->nextStep($step)]);
        }

        return $this->renderOnboarding($step, $form, $organisation);
    }

    private function nextStep(string $step): string
    {
        $steps = array_keys(self::ONBOARDING);

        return $steps[array_search($step, $steps, true) + 1] ?? 'termine';
    }

    private function renderOnboarding(string $step, ?FormInterface $form, ?Organisation $organisation): Response
    {
        $steps = array_keys(self::ONBOARDING);

        return $this->render('organisation/onboarding.html.twig', [
            'step' => $step,
            'steps' => self::ONBOARDING,
            'position' => array_search($step, $steps, true) + 1,
            'next' => $step === 'termine' ? null : $this->nextStep($step),
            'form' => $form?->createView(),
            'organisation' => $organisation,
        ], new Response(status: $form !== null && $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }


    #[Route('/update/{id}', name: 'update')]
    #[IsGranted(OrganisationVoter::EDIT, subject: 'organisation')]
    public function update(Request $request, Organisation $organisation): Response
    {
        // The title keeps the saved name while the form shows an invalid one.
        $savedName = $organisation->getName();
        $savedSlug = (string) $organisation->slug;
        $form = $this->createForm(OrganisationType::class, $organisation, ['with_slug' => true]);


        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $organisation = $form->getData();

            $this->storeUploads($form, $organisation);
            $located = $this->organisationGeocoder->locate($organisation); // for the search by distance (#73)
            $organisation->rememberSlug($savedSlug); // links already shared keep working (#71)

            $this->doctrine->getManager()->flush();

            $this->addFlash('success', 'Les informations de l\'association sont enregistrées.');
            if (!$located) {
                $this->addFlash('warning', 'Adresse introuvable sur la carte : ton association n\'apparaîtra pas dans la recherche par ville. Vérifie le code postal et la ville.');
            }
            return $this->redirectToRoute('organisation_update', ['id' => $organisation->getId()]);
        }

        return $this->render('organisation/update.html.twig', [
            'organisation' => $organisation,
            'savedName' => $savedName,
            'savedSlug' => $savedSlug, // links keep the saved address while the form shows an invalid one

            'form' => $form->createView(),
        ]);
    }

    /** Logo and photos come from unmapped fields (#14): the entity stores file names. */
    private function storeUploads(FormInterface $form, Organisation $organisation): void
    {
        if (!$form->has('logoFile')) {
            return;
        }
        $logo = $form->get('logoFile')->getData();
        if ($logo instanceof UploadedFile) {
            $organisation->setLogo($this->fileService->replace($organisation->getLogo(), $logo, 'organisation/logo'));
        } elseif ($form->has('removeLogo') && $form->get('removeLogo')->getData() === true) {
            $this->fileService->delete($organisation->getLogo(), 'organisation/logo');
            $organisation->setLogo(null);
        }

        $organisation->setImages($this->fileService->updateImages(
            $organisation->getImages(),
            $form->has('removeImages') ? $form->get('removeImages')->getData() : [],
            $form->get('newImages')->getData() ?? [],
            'organisation/images',
        ));
    }

    /** Old address by id, and former slugs: moved for good to the current page (#71). */
    #[Route('/{id}', name: 'display_by_id', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function displayById(Organisation $organisation): Response
    {
        return $this->redirectToRoute('organisation_display', ['slug' => $organisation->slug], Response::HTTP_MOVED_PERMANENTLY);
    }

    /** QR code of the association's page, for flyers and stands (#78). */
    #[Route('/{slug}/qr-code.{format}', name: 'qr_code', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'format' => 'png|svg'], methods: ['GET'], priority: -10)]
    public function qrCode(string $slug, string $format, OrganisationRepository $organisations, QrCodeGenerator $qrCodes): Response
    {
        $organisation = $organisations->findOneBySlug($slug) ?? throw $this->createNotFoundException('Association introuvable.');
        $logo = $organisation->getLogo();

        return $qrCodes->response(
            $this->generateUrl('organisation_display', ['slug' => $organisation->slug], UrlGeneratorInterface::ABSOLUTE_URL),
            $format,
            'qr-code-' . $organisation->slug,
            $logo !== null && $logo !== '' ? 'organisation/logo/' . $logo : null,
        );
    }

    // Lowest priority: the site's own pages under /organisation/ come first (#71).
    #[Route('/{slug}', name: 'display', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'], methods: ['GET'], priority: -10)]
    public function display(string $slug, OrganisationRepository $organisations, MembershipRequestRepository $membershipRequests): Response
    {
        $organisation = $organisations->findOneBySlug($slug);
        if ($organisation === null) {
            $moved = $organisations->findOneByFormerSlug($slug) ?? throw $this->createNotFoundException('Association introuvable.');

            return $this->redirectToRoute('organisation_display', ['slug' => $moved->slug], Response::HTTP_MOVED_PERMANENTLY);
        }
        $user = $this->getUser();

        return $this->render('organisation/display.html.twig', [
            'organisation' => $organisation,
            // The visitor's pending request to join, if any.
            'myJoinRequest' => $user instanceof User ? $membershipRequests->findPendingOf($user, $organisation) : null,
        ]);
    }
}
