<?php

namespace App\Controller;

use App\Contract\AdoptionContract;
use App\Entity\ValueObject\Address;
use App\Entity\AdoptionRequest\IdentityDocument;
use App\Contract\ContractArchive;
use App\Entity\AdoptionForm\FormKind;
use App\Form\Type\AdoptionRequest\CustomDemandType;
use App\Repository\AdoptionFormRepository;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\AdoptionRequest\Comment;
use App\Entity\AdoptionRequest\StatusChange;
use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Form\Type\AdoptionRequest\AdoptionRequestDemandType;
use App\Form\Type\AdoptionRequest\AdoptionRequestMoveType;
use App\Form\Type\AdoptionRequest\CommentType;
use App\Model\ReceivedRequestsFilter;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Security\Voter\AdoptionRequestVoter;
use App\Security\Voter\AnimalVoter;
use App\Service\AdoptionWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/adoption-request', name: 'adoption-request_')]
class AdoptionRequestController extends AbstractController
{
    /** Requests per page of the work view (#106). */
    public const int RECEIVED_PAGE_SIZE = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdoptionRequestRepository $requests,
        private readonly AdoptionWorkflow $workflow,
    ) {
    }

    #[Route('/create/{id}', name: 'create')]
    public function create(Request $request, Animal $animal, AdoptionFormRepository $forms): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('warning', 'Crée un compte ou connecte-toi pour envoyer ta demande et suivre son avancement.');
            return $this->redirectToRoute('register');
        }
        if ($animal->isDeleted()) {
            throw $this->createNotFoundException('Cette annonce a été supprimée');
        }
        if ($animal->status === Animal::STATUS_ADOPTED) {
            $this->addFlash('warning', sprintf('%s a déjà trouvé une famille.', $animal->getName()));
            return $this->redirectToRoute('animal_display', ['id' => $animal->getId()]);
        }
        if (AnimalVoter::canManage($user, $animal)) {
            $this->addFlash('warning', 'Tu gères cette annonce : tu ne peux pas envoyer de demande pour cet animal.');
            return $this->redirectToRoute('animal_display', ['id' => $animal->getId()]);
        }
        if ($existing = $this->requests->findOpenFor($user, $animal)) {
            $this->addFlash('info', sprintf('Tu as déjà une demande en cours pour %s.', $animal->getName()));
            return $this->redirectToRoute('adoption-request_display', ['id' => $existing->getId()]);
        }

        // Adoption or foster (#33): the visitor chooses when the listing offers both,
        // on an explicit screen rather than an adoption by default (#123).
        $takesFosterOffers = $animal->isForFoster() && $animal->currentFoster() === null;
        $kind = RequestKind::tryFrom($request->query->getString('kind'));
        if ($kind === null && $animal->isForAdoption() && $takesFosterOffers) {
            return $this->render('adoption-request/choose.html.twig', ['animal' => $animal]);
        }
        $kind ??= $animal->isForAdoption() ? RequestKind::Adoption : RequestKind::Foster;
        if ($kind === RequestKind::Adoption && !$animal->isForAdoption() && $animal->isForFoster()) {
            $kind = RequestKind::Foster;
        } elseif ($kind === RequestKind::Foster && !$animal->isForFoster()) {
            $kind = RequestKind::Adoption;
        }
        // One foster family at a time (#123): no new offer while a foster is in progress.
        if ($kind === RequestKind::Foster && !$takesFosterOffers) {
            $this->addFlash('info', sprintf('%s est déjà en famille d\'accueil : les propositions d\'accueil sont closes pour le moment.', $animal->getName()));

            return $this->redirectToRoute('animal_display', ['id' => $animal->getId()]);
        }

        $adoptionRequest = (new AdoptionRequest())->setKind($kind);
        // The association's own questions for this kind of request if it wrote some (#35), else the standard questionnaire.
        $customForm = $forms->findActive($animal->getOrganisation(), $kind === RequestKind::Foster ? FormKind::Foster : FormKind::Adoption);
        $form = $customForm !== null
            ? $this->createForm(CustomDemandType::class, null, ['adoption_form' => $customForm])
            : $this->createForm(AdoptionRequestDemandType::class, $adoptionRequest, ['kind' => $kind]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if ($customForm !== null) {
                /** @var array<string, mixed> $data */
                $data = $form->getData();
                $adoptionRequest->setDescription((string) $data['description']);
                $adoptionRequest->answerForm($customForm, CustomDemandType::snapshot($customForm, $data));
            }
            $this->workflow->submit($adoptionRequest, $user, $animal);

            $this->addFlash('success', 'Ta demande a été envoyée. Tu peux suivre son avancement ici.');
            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }

        return $this->render('adoption-request/create.html.twig', [
            'animal' => $animal,
            'kind' => $kind,
            'form' => $form,
            'customForm' => $customForm,
        ]);
    }

    /** Requests the user sent, as an adopter. */
    #[Route('/list', name: 'list')]
    public function list(#[CurrentUser] User $user): Response
    {
        return $this->render('adoption-request/list.html.twig', [
            'adoptionRequests' => $this->requests->findSentBy($user),
        ]);
    }

    /** The association's fosters: in progress, and those being prepared (#120). */
    #[Route('/fosters', name: 'fosters')]
    public function fosters(Request $request, #[CurrentUser] User $user): Response
    {
        $all = $this->requests->findFostersReceivedBy($user);
        $current = array_values(array_filter($all, fn (AdoptionRequest $r) => $r->status === AdoptionRequestStatus::Fostering));
        $sort = $request->query->getString('sort');
        if ($sort === 'animal') {
            usort($current, fn (AdoptionRequest $a, AdoptionRequest $b) => strcasecmp($a->getAnimal()->getName(), $b->getAnimal()->getName()));
        } elseif ($sort === 'family') {
            usort($current, fn (AdoptionRequest $a, AdoptionRequest $b) => strcasecmp($a->getAdopter()->name . $a->getAdopter()->firstName, $b->getAdopter()->name . $b->getAdopter()->firstName));
        }

        return $this->render('adoption-request/fosters.html.twig', [
            'current' => $current,
            'upcoming' => array_values(array_filter($all, fn (AdoptionRequest $r) => $r->status !== AdoptionRequestStatus::Fostering)),
            'sort' => in_array($sort, ['animal', 'family'], true) ? $sort : 'since',
        ]);
    }

    /** The foster family's own fosters (#120). */
    #[Route('/my-fosters', name: 'my_fosters')]
    public function myFosters(#[CurrentUser] User $user): Response
    {
        return $this->render('adoption-request/my_fosters.html.twig', [
            'fosters' => $this->requests->findFostersSentBy($user),
        ]);
    }

    /** Work view of the requests the user receives, for their animals or their organisation's. */
    #[Route('/received', name: 'received')]
    public function received(Request $request, #[CurrentUser] User $user): Response
    {
        $filter = ReceivedRequestsFilter::fromRequest($request);
        $counts = $this->requests->countReceivedByStatus($user, $filter->animalId);
        $page = max(1, $request->query->getInt('page', 1));
        $adoptionRequests = $this->requests->paginateReceivedBy($user, $filter, $page, self::RECEIVED_PAGE_SIZE);

        return $this->render('adoption-request/received.html.twig', [
            'filter' => $filter,
            'adoptionRequests' => $adoptionRequests,
            'page' => $page,
            'pageCount' => (int) ceil(count($adoptionRequests) / self::RECEIVED_PAGE_SIZE),
            'resultCount' => count($adoptionRequests),
            'counts' => $counts,
            'openCount' => array_sum(array_map(fn ($status) => $counts[$status->value], AdoptionRequestStatus::open())),
            'animals' => $this->requests->findAnimalsWithRequestsReceivedBy($user),
        ]);
    }

    /** Former per-animal list: now the work view filtered on the animal. */
    #[Route('/list/{id}', name: 'list-animal', requirements: ['id' => '\d+'])]
    #[IsGranted(AnimalVoter::MANAGE, subject: 'animal')]
    public function listAnimal(Animal $animal): Response
    {
        return $this->redirectToRoute('adoption-request_received', ['animal' => $animal->getId(), 'step' => ReceivedRequestsFilter::ALL]);
    }

    /**
     * The adoption contract (#44) or foster agreement (#122), for the association and the
     * adopter once available: its latest frozen version (#133), or an older one.
     */
    #[Route('/{id}/contract', name: 'contract', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[Route('/{id}/contract/v{version}', name: 'contract_version', requirements: ['id' => '\d+', 'version' => '\d+'], methods: ['GET'])]
    #[IsGranted(AdoptionRequestVoter::VIEW, subject: 'adoptionRequest')]
    public function contract(AdoptionRequest $adoptionRequest, ContractArchive $archive, #[CurrentUser] User $user, ?int $version = null): Response
    {
        if ($version === null) {
            if (!AdoptionContract::isAvailable($adoptionRequest)) {
                throw $this->createNotFoundException('Le contrat est disponible une fois la demande acceptée, la convention d\'accueil pendant l\'accueil.');
            }
            $snapshot = $archive->current($adoptionRequest, $user);
        } else {
            $snapshot = $adoptionRequest->getContracts()->findFirst(fn ($key, $contract) => $contract->version === $version)
                ?? throw $this->createNotFoundException('Cette version du contrat n\'existe pas.');
        }

        $filename = preg_replace('/\.pdf$/', sprintf('-v%d.pdf', $snapshot->version), AdoptionContract::filename($adoptionRequest));

        return new Response($archive->content($snapshot), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, (string) $filename),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The adopter gives their address for the contract (#133). */
    #[Route('/{id}/contract/address', name: 'contract_address', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::VIEW, subject: 'adoptionRequest')]
    public function contractAddress(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->contractAction($adoptionRequest, $request, function () use ($adoptionRequest, $request, $user) {
            $address = new Address();
            foreach (['line1', 'line2', 'postalCode', 'city'] as $field) {
                $address->$field = mb_substr($request->getPayload()->getString($field), 0, $field === 'postalCode' ? 32 : 150);
            }
            $snapshot = $this->workflow->giveAddress($adoptionRequest, $address, $user);

            return sprintf('Adresse enregistrée : la version %d du contrat la contient. Relis-la avant de t\'engager.', $snapshot->version);
        });
    }

    /** The association notes the identity document it checked (#133). */
    #[Route('/{id}/contract/identity', name: 'contract_identity', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::MANAGE, subject: 'adoptionRequest')]
    public function contractIdentity(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->contractAction($adoptionRequest, $request, function () use ($adoptionRequest, $request, $user) {
            $value = $request->getPayload()->getString('document');
            $document = $value === '' ? null : (IdentityDocument::tryFrom($value) ?? throw new \DomainException('Choisis un type de pièce d\'identité.'));
            $snapshot = $this->workflow->checkIdentity($adoptionRequest, $document, $user);

            return $document !== null
                ? sprintf('Pièce d\'identité notée (%s) : version %d du contrat.', $document->label(), $snapshot->version)
                : sprintf('Pièce d\'identité retirée : version %d du contrat.', $snapshot->version);
        });
    }

    /** The association regenerates the contract (#133). */
    #[Route('/{id}/contract/refresh', name: 'contract_refresh', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::MANAGE, subject: 'adoptionRequest')]
    public function contractRefresh(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->contractAction($adoptionRequest, $request, fn () => sprintf('Version %d du contrat générée avec les informations actuelles.', $this->workflow->refreshContract($adoptionRequest, $user)->version));
    }

    /** The adopter agrees online to the latest version (#133). */
    #[Route('/{id}/contract/agree', name: 'contract_agree', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::VIEW, subject: 'adoptionRequest')]
    public function contractAgree(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->contractAction($adoptionRequest, $request, function () use ($adoptionRequest, $request, $user) {
            if (!$request->getPayload()->getBoolean('commitment')) {
                throw new \DomainException('Coche la case pour confirmer ton engagement.');
            }
            $snapshot = $this->workflow->agreeToContract($adoptionRequest, $request->getPayload()->getInt('version'), $user, (string) $request->getClientIp());

            return sprintf('Merci ! Ton accord sur la version %d est enregistré.', $snapshot->version);
        });
    }

    /** @param callable(): string $action returns the success message, throws \DomainException otherwise */
    private function contractAction(AdoptionRequest $adoptionRequest, Request $request, callable $action): Response
    {
        if (!$this->isCsrfTokenValid('contract-' . $adoptionRequest->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        try {
            $this->addFlash('success', $action());
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirect($this->generateUrl('adoption-request_display', ['id' => $adoptionRequest->getId()]) . '#contract-title');
    }

    #[Route('/{id}', name: 'display', requirements: ['id' => '\d+'])]
    #[IsGranted(AdoptionRequestVoter::VIEW, subject: 'adoptionRequest')]
    public function display(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        $isManager = $this->isGranted(AdoptionRequestVoter::MANAGE, $adoptionRequest);

        $comment = new Comment();
        $commentForm = $this->createForm(CommentType::class, $comment, ['allow_internal' => $isManager]);
        $commentForm->handleRequest($request);
        if ($commentForm->isSubmitted() && $commentForm->isValid()) {
            $comment->setAuthor($user);
            $comment->internal = $isManager && $comment->internal;
            $adoptionRequest->addComment($comment);
            $this->em->persist($comment);
            $this->workflow->notifyMessage($adoptionRequest, (string) $comment->content, $user, $comment->internal);
            $this->em->flush();

            $this->addFlash('success', $comment->internal ? 'Ta note interne a été ajoutée.' : 'Ton message a été envoyé.');
            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }

        return $this->render('adoption-request/display.html.twig', [
            'adoptionRequest' => $adoptionRequest,
            'isManager' => $isManager,
            'waitingList' => $this->workflow->waitingList($adoptionRequest->getAnimal()),
            'contract' => AdoptionContract::isAvailable($adoptionRequest) ? $adoptionRequest->latestContract(AdoptionContract::title($adoptionRequest)) : null,
            'identityDocuments' => IdentityDocument::cases(),
            'acceptedElsewhere' => $isManager ? $this->workflow->acceptedElsewhere($adoptionRequest) : null,
            'timeline' => $this->timeline($adoptionRequest, $isManager),
            'commentForm' => $commentForm,
            'moveForm' => $this->createMoveForm($adoptionRequest, $user),
        ]);
    }

    /** The association sets or changes the planned end of a foster (#121). */
    #[Route('/{id}/foster-end', name: 'foster_end', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::MANAGE, subject: 'adoptionRequest')]
    public function fosterEnd(AdoptionRequest $adoptionRequest, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('foster-end-' . $adoptionRequest->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        if ($adoptionRequest->status !== AdoptionRequestStatus::Fostering) {
            $this->addFlash('warning', 'La fin prévue se règle pendant l\'accueil.');

            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }

        $value = $request->getPayload()->getString('plannedEnd');
        $date = $value === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || ($date !== null && $adoptionRequest->fosterStartedAt !== null && $date < $adoptionRequest->fosterStartedAt)) {
            $this->addFlash('danger', 'Choisis une date de fin postérieure au début de l\'accueil.');

            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }
        $adoptionRequest->fosterPlannedEndAt = $date;
        $this->em->flush();
        $this->addFlash('success', $date === null ? 'Fin prévue retirée : accueil sans date de fin.' : sprintf('Fin prévue de l\'accueil : le %s.', $date->format('d/m/Y')));

        return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
    }

    /** The association plans or clears the meeting date at the "Rencontre" step (#134). */
    #[Route('/{id}/meeting', name: 'meeting', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::MANAGE, subject: 'adoptionRequest')]
    public function meeting(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('meeting-' . $adoptionRequest->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $value = $request->getPayload()->getString('at');
        $at = $request->getPayload()->has('clear') || $value === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        try {
            if ($at === false) {
                throw new \DomainException('Indique une date et une heure.');
            }
            $this->workflow->planMeeting($adoptionRequest, $at, $user);
            $this->addFlash('success', $at === null ? 'Date de rencontre retirée.' : sprintf('Rencontre prévue le %s : la famille est prévenue.', $at->format('d/m/Y à H\hi')));
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
    }

    #[Route('/{id}/move', name: 'move', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AdoptionRequestVoter::VIEW, subject: 'adoptionRequest')]
    public function move(AdoptionRequest $adoptionRequest, Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createMoveForm($adoptionRequest, $user);
        if ($form === null) {
            throw $this->createAccessDeniedException('Aucune étape disponible pour cette demande.');
        }

        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'Choisis une étape valide.');
            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }

        /** @var AdoptionRequestStatus $to */
        $to = $form->get('to')->getData();
        try {
            $this->workflow->move($adoptionRequest, $to, $user, $form->get('note')->getData());
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
            return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
        }

        $this->addFlash('success', match ($to) {
            AdoptionRequestStatus::Adopted => sprintf('Félicitations, %s a trouvé une famille ! Les autres demandes en cours ont été clôturées.', $adoptionRequest->getAnimal()->getName()),
            AdoptionRequestStatus::Cancelled => 'Ta demande a été annulée.',
            default => sprintf('La demande est passée à l\'étape « %s ».', $to->label()),
        });

        return $this->redirectToRoute('adoption-request_display', ['id' => $adoptionRequest->getId()]);
    }

    private function createMoveForm(AdoptionRequest $adoptionRequest, User $user): ?FormInterface
    {
        $steps = $this->workflow->availableSteps($adoptionRequest, $user);
        if ($steps === []) {
            return null;
        }

        // A single possible step (the adopter's "cancel") is preselected.
        return $this->createForm(AdoptionRequestMoveType::class, count($steps) === 1 ? ['to' => $steps[0]] : null, [
            'steps' => $steps,
            'action' => $this->generateUrl('adoption-request_move', ['id' => $adoptionRequest->getId()]),
        ]);
    }

    /**
     * Step changes and messages in chronological order. Internal notes only for managers.
     *
     * @return list<StatusChange|Comment>
     */
    private function timeline(AdoptionRequest $adoptionRequest, bool $isManager): array
    {
        $comments = array_filter(
            $adoptionRequest->getComments()->toArray(),
            fn (Comment $comment) => $isManager || !$comment->internal
        );
        $events = [...$adoptionRequest->getStatusChanges()->toArray(), ...$comments];
        $date = fn (StatusChange|Comment $event) => $event instanceof Comment ? $event->getCreatedAt() : $event->createdAt;
        usort($events, fn ($a, $b) => $date($a) <=> $date($b));

        return $events;
    }
}
