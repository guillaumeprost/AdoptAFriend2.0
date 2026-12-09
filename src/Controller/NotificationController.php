<?php

namespace App\Controller;

use App\Entity\Notification\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/notifications', name: 'notification_')]
#[IsGranted('ROLE_USER')]
class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);

        return $this->render('notification/list.html.twig', [
            'notifications' => $this->notifications->findLatestFor($user),
            'unread' => $this->notifications->countUnread($user),
        ]);
    }

    /** Marks it read and goes where it points. */
    #[Route('/{id}', name: 'open', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function open(Notification $notification): Response
    {
        if ($notification->recipient !== $this->getUser()) {
            throw $this->createNotFoundException();
        }
        $notification->markRead();
        $this->em->flush();

        // Only site paths are stored; never follow anything else.
        return $this->redirect(str_starts_with($notification->link, '/') && !str_starts_with($notification->link, '//')
            ? $notification->link
            : $this->generateUrl('notification_list'));
    }

    #[Route('/read-all', name: 'read_all', methods: ['POST'])]
    public function readAll(Request $request): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);
        if ($this->isCsrfTokenValid('notifications-read-all', $request->getPayload()->getString('_token'))) {
            $this->notifications->markAllRead($user);
        }

        return $this->redirectToRoute('notification_list');
    }
}
