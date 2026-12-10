<?php

namespace App\Controller;

use Symfony\Component\Security\Http\Attribute\CurrentUser;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Repository\MembershipRequestRepository;
use App\Entity\Organisation;
use App\Repository\Animal\AnimalRepository;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Form\Type\OrganisationType;
use App\Model\SearchOrganisation;
use App\Service\FileService;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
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

    public function __construct(private readonly ManagerRegistry $doctrine, private readonly FileService $fileService)
    {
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

    #[Route('/search/{page}', name: 'search')]
    public function search(Request $request, int $page = 1): Response
    {
        $entityManager = $this->doctrine->getManager();

        $pageSize = $request->query->get('pageSize', 20);
        $searchOrganisation = new SearchOrganisation();

        $form = $this->createForm(\App\Form\Type\Search\OrganisationType::class, $searchOrganisation);
        $form->add('search', SubmitType::class, [
            'attr' => ['class' => 'btn btn-primary'],
            'label' => 'Rechercher'
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Paginator $organisationPaginator */
            $organisationPaginator = $entityManager
                ->getRepository(Organisation::class)
                ->findBySearch(
                    $searchOrganisation,
                    $page,
                    $pageSize
                );

            return $this->render('organisation/list.html.twig', [
                'form' => $form->createView(),
                'organisations' => $organisationPaginator,
                'total' => count($organisationPaginator),
                'pageCount' => intval(ceil(count($organisationPaginator) / $pageSize)),
                'page' => $page
            ]);
        }

        /** @var Paginator $animalsPaginator */
        $organisationPaginator = $entityManager
            ->getRepository(Organisation::class)
            ->search(
                $page,
                $pageSize
            );


        return $this->render('organisation/list.html.twig', [
            'form' => $form->createView(),
            'organisations' => $organisationPaginator,
            'total' => count($organisationPaginator),
            'pageCount' => intval(ceil(count($organisationPaginator) / $pageSize)),
            'page' => $page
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

        $organisation = new Organisation();
        $form = $this->createForm(OrganisationType::class, $organisation);


        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $organisation = $form->getData();

            $this->storeUploads($form, $organisation);

            // Its creator administers it (#32).
            $organisation->addUser($user, OrganisationRole::Admin);


            $this->doctrine->getManager()->persist($organisation);
            $this->doctrine->getManager()->flush();

            $this->addFlash('success', sprintf('L\'association « %s » est créée : tu en es l\'administrateur.', $organisation->getName()));
            return $this->redirectToRoute('organisation_display', ['id' => $organisation->getId()]);
        }

        return $this->render('organisation/create.html.twig', [
            'form' => $form->createView(),
        ]);
    }


    #[Route('/update/{id}', name: 'update')]
    #[IsGranted(OrganisationVoter::EDIT, subject: 'organisation')]
    public function update(Request $request, Organisation $organisation): Response
    {
        // The title keeps the saved name while the form shows an invalid one.
        $savedName = $organisation->getName();
        $form = $this->createForm(OrganisationType::class, $organisation);


        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $organisation = $form->getData();

            $this->storeUploads($form, $organisation);

            $this->doctrine->getManager()->flush();

            $this->addFlash('success', 'Les informations de l\'association sont enregistrées.');
            return $this->redirectToRoute('organisation_update', ['id' => $organisation->getId()]);
        }

        return $this->render('organisation/update.html.twig', [
            'organisation' => $organisation,
            'savedName' => $savedName,
            'form' => $form->createView(),
        ]);
    }

    /** Logo and photos come from unmapped fields (#14): the entity stores file names. */
    private function storeUploads(FormInterface $form, Organisation $organisation): void
    {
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

    #[Route('/{id}', name: 'display', requirements: ['id' => '\d+'])]
    public function display(Organisation $organisation, MembershipRequestRepository $membershipRequests): Response
    {
        $user = $this->getUser();

        return $this->render('organisation/display.html.twig', [
            'organisation' => $organisation,
            // The visitor's pending request to join, if any.
            'myJoinRequest' => $user instanceof User ? $membershipRequests->findPendingOf($user, $organisation) : null,
        ]);
    }
}
