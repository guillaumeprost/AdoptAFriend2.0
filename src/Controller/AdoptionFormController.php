<?php

namespace App\Controller;

use App\Entity\AdoptionForm\AdoptionForm;
use App\Entity\AdoptionForm\FormField;
use App\Entity\Organisation;
use App\Entity\User;
use App\Form\Type\AdoptionForm\AdoptionFormType;
use App\Repository\AdoptionFormRepository;
use App\Security\Voter\OrganisationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * An association's own request forms (#35): list, create, edit, duplicate,
 * activate / deactivate, delete. Only the organisation's members.
 */
#[Route('/organisation/forms', name: 'organisation_forms')]
final class AdoptionFormController extends AbstractController
{
    private const CSRF_ID = 'adoption-form';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdoptionFormRepository $forms,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): Response
    {
        $organisation = $this->organisationOf($user);
        if ($organisation === null) {
            $this->addFlash('info', 'Rejoins ou crée une association pour gérer ses formulaires.');

            return $this->redirectToRoute('organisation_search');
        }

        return $this->render('adoption_form/list.html.twig', [
            'organisation' => $organisation,
            'forms' => $this->forms->findForOrganisation($organisation),
        ]);
    }

    #[Route('/new', name: '_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $organisation = $this->organisationOf($user);
        if ($organisation === null) {
            return $this->redirectToRoute('organisation_forms');
        }
        $form = new AdoptionForm($organisation);
        $form->addField(new FormField()); // a first question to fill, even without JavaScript

        return $this->edit($request, $form, isNew: true);
    }

    #[Route('/{id}/edit', name: '_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, AdoptionForm $form, bool $isNew = false): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $form->organisation);

        $editor = $this->createForm(AdoptionFormType::class, $form);
        $editor->handleRequest($request);
        if ($editor->isSubmitted() && $editor->isValid()) {
            $form->normalizePositions();
            if ($isNew) {
                $this->em->persist($form);
            }
            if ($form->active) {
                // Changing the kind of an active form must not leave two active ones.
                $this->forms->activate($form);
            }
            $this->em->flush();

            $this->addFlash('success', $isNew
                ? 'Formulaire créé. Active-le pour qu\'il remplace le questionnaire standard.'
                : 'Formulaire enregistré.');

            return $this->redirectToRoute('organisation_forms');
        }

        return $this->render('adoption_form/edit.html.twig', [
            'form' => $editor,
            'adoptionForm' => $form,
            'isNew' => $isNew,
        ]);
    }

    #[Route('/{id}/{action}', name: '_action', requirements: ['id' => '\d+', 'action' => 'activate|deactivate|duplicate|delete'], methods: ['POST'])]
    public function action(Request $request, AdoptionForm $form, string $action): Response
    {
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $form->organisation);
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        switch ($action) {
            case 'activate':
                $this->forms->activate($form);
                $message = sprintf('« %s » est maintenant le formulaire des demandes « %s ».', $form->title, $form->kind->label());
                break;
            case 'deactivate':
                $form->setActive(false);
                $message = sprintf('« %s » est désactivé : le questionnaire standard reprend sa place.', $form->title);
                break;
            case 'duplicate':
                $this->em->persist($form->duplicate());
                $message = sprintf('« %s » a été dupliqué.', $form->title);
                break;
            default: // delete
                $this->em->remove($form);
                $message = sprintf('« %s » a été supprimé. Les demandes déjà reçues gardent leurs réponses.', $form->title);
        }
        $this->em->flush();
        $this->addFlash('success', $message);

        return $this->redirectToRoute('organisation_forms');
    }

    private function organisationOf(User $user): ?Organisation
    {
        $organisation = $user->getOrganisation();
        if ($organisation !== null) {
            $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $organisation);
        }

        return $organisation;
    }
}
