<?php

namespace App\Controller;

use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Entity\Report\Report;
use App\Entity\User;
use App\Form\Type\Report\ReportType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** "Signaler" on an animal's or an association's page (#43). Open to visitors too. */
#[Route('/report', name: 'report_')]
final class ReportController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/animal/{id}', name: 'animal', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function animal(Animal $animal, Request $request): Response
    {
        if ($animal->isDeleted()) {
            throw $this->createNotFoundException('Cette annonce a été supprimée');
        }

        return $this->report($request, Report::ofAnimal($animal, $this->currentUser()), $animal->getName(),
            $this->generateUrl('animal_display', ['id' => $animal->getId()]));
    }

    #[Route('/organisation/{id}', name: 'organisation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function organisation(Organisation $organisation, Request $request): Response
    {
        return $this->report($request, Report::ofOrganisation($organisation, $this->currentUser()), $organisation->getName(),
            $this->generateUrl('organisation_display', ['id' => $organisation->getId()]));
    }

    private function report(Request $request, Report $report, string $targetName, string $backUrl): Response
    {
        $form = $this->createForm(ReportType::class, $report, ['anonymous' => $report->reporter === null]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($report);
            $this->em->flush();
            $this->addFlash('success', 'Merci, ton signalement a été transmis à l\'équipe de modération. Nous allons l\'examiner rapidement.');

            return $this->redirect($backUrl);
        }

        return $this->render('report/new.html.twig', [
            'form' => $form,
            'report' => $report,
            'targetName' => $targetName,
            'backUrl' => $backUrl,
        ]);
    }

    private function currentUser(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
