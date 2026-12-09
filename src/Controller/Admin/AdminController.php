<?php

namespace App\Controller\Admin;

use SortDirection;
use App\Admin\AdminAudit;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Entity\Report\Report;
use App\Entity\Report\ReportStatus;
use App\Repository\ReportRepository;
use App\Entity\User;
use App\Repository\AdminLogRepository;
use App\Security\PasswordResetMailer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;

/**
 * The platform team's back-office (#49). Everything here needs
 * ROLE_SUPER_ADMIN (also enforced by access_control on ^/admin), and every
 * change is written to the audit log.
 */
#[Route('/admin', name: 'admin_')]
#[IsGranted('ROLE_SUPER_ADMIN')]
final class AdminController extends AbstractController
{
    private const PAGE_SIZE = 50;
    private const CSRF_ID = 'admin';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdminAudit $audit,
    ) {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(AdminLogRepository $logs): Response
    {
        $count = fn (string $dql, array $params = []) => (int) $this->em->createQuery($dql)->setParameters($params)->getSingleScalarResult();

        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                'Utilisateurs' => $count('SELECT COUNT(u) FROM ' . User::class . ' u'),
                'Comptes désactivés' => $count('SELECT COUNT(u) FROM ' . User::class . ' u WHERE u.enabled = false'),
                'Associations' => $count('SELECT COUNT(o) FROM ' . Organisation::class . ' o'),
                'Animaux en ligne' => $count('SELECT COUNT(a) FROM ' . Animal::class . ' a WHERE a.status = :s', ['s' => Animal::STATUS_UP_FOR_ADOPTION]),
                'Animaux adoptés' => $count('SELECT COUNT(a) FROM ' . Animal::class . ' a WHERE a.status = :s', ['s' => Animal::STATUS_ADOPTED]),
                'Annonces masquées' => $count('SELECT COUNT(a) FROM ' . Animal::class . ' a WHERE a.status = :s', ['s' => Animal::STATUS_DELETED]),
                'Demandes en cours' => $count('SELECT COUNT(r) FROM ' . AdoptionRequest::class . ' r WHERE r.status IN (:open)', ['open' => [AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing, AdoptionRequestStatus::Meeting, AdoptionRequestStatus::Accepted]]),
                'Demandes au total' => $count('SELECT COUNT(r) FROM ' . AdoptionRequest::class . ' r'),
                'Signalements à traiter' => $count('SELECT COUNT(r) FROM ' . Report::class . ' r WHERE r.status = :new', ['new' => ReportStatus::New]),
            ],
            'logs' => $logs->latest(10),
        ]);
    }

    // --- Users -------------------------------------------------------------

    #[Route('/users', name: 'users', methods: ['GET'])]
    public function users(Request $request): Response
    {
        $q = trim($request->query->getString('q'));
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')->orderBy('u.id', SortDirection::Descending);
        if ($q !== '') {
            $qb->andWhere('LOWER(u.email) LIKE :q OR LOWER(u.name) LIKE :q OR LOWER(u.firstName) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower(addcslashes($q, '%_')) . '%');
        }

        return $this->render('admin/users.html.twig', ['q' => $q] + $this->paginate($qb, $request));
    }

    #[Route('/users/{id}/{action}', name: 'user_action', requirements: ['id' => '\d+', 'action' => 'disable|enable|promote|demote|reset-password'], methods: ['POST'])]
    public function userAction(User $user, string $action, Request $request, #[CurrentUser] User $admin, PasswordResetMailer $resetMailer): Response
    {
        $this->checkToken($request);
        $back = $this->redirectToRoute('admin_users', ['q' => $request->getPayload()->getString('q')]);
        $target = sprintf('Utilisateur %s (#%d)', $user->email, $user->getId());

        if ($user === $admin && in_array($action, ['disable', 'demote'], true)) {
            $this->addFlash('danger', 'Tu ne peux pas te désactiver ni te retirer le rôle toi-même.');

            return $back;
        }

        switch ($action) {
            case 'disable':
                $user->setEnabled(false);
                $message = sprintf('Le compte de %s est désactivé.', $user->email);
                break;
            case 'enable':
                $user->setEnabled(true);
                $message = sprintf('Le compte de %s est réactivé.', $user->email);
                break;
            case 'promote':
                $user->setSuperAdmin(true);
                $message = sprintf('%s est maintenant super administrateur.', $user->email);
                break;
            case 'demote':
                $user->setSuperAdmin(false);
                $message = sprintf('%s n\'est plus super administrateur.', $user->email);
                break;
            default: // reset-password
                try {
                    $sent = $resetMailer->send($user);
                } catch (ResetPasswordExceptionInterface) {
                    $this->addFlash('warning', sprintf('Un lien a déjà été envoyé à %s il y a moins de 15 minutes.', $user->email));

                    return $back;
                }
                if (!$sent) {
                    $this->addFlash('danger', 'L\'e-mail n\'a pas pu être envoyé.');

                    return $back;
                }
                $message = sprintf('Un lien de réinitialisation a été envoyé à %s.', $user->email);
        }

        $this->audit->log($admin, 'user.' . $action, $target);
        $this->em->flush();
        $this->addFlash('success', $message);

        return $back;
    }

    // --- Organisations -------------------------------------------------------

    #[Route('/organisations', name: 'organisations', methods: ['GET'])]
    public function organisations(Request $request): Response
    {
        $q = trim($request->query->getString('q'));
        $qb = $this->em->createQueryBuilder()
            ->select('o')->from(Organisation::class, 'o')
            ->orderBy('o.name', SortDirection::Ascending);
        if ($q !== '') {
            $qb->andWhere('LOWER(o.name) LIKE :q')->setParameter('q', '%' . mb_strtolower(addcslashes($q, '%_')) . '%');
        }

        return $this->render('admin/organisations.html.twig', ['q' => $q] + $this->paginate($qb, $request));
    }

    // --- Animals -----------------------------------------------------------

    #[Route('/animals', name: 'animals', methods: ['GET'])]
    public function animals(Request $request): Response
    {
        $q = trim($request->query->getString('q'));
        $status = $request->query->getString('status');
        $qb = $this->em->createQueryBuilder()
            ->select('a', 'o')->from(Animal::class, 'a')
            ->leftJoin('a.organisation', 'o')
            ->orderBy('a.id', SortDirection::Descending);
        if ($q !== '') {
            $qb->andWhere('LOWER(a.name) LIKE :q')->setParameter('q', '%' . mb_strtolower(addcslashes($q, '%_')) . '%');
        }
        if (in_array($status, [Animal::STATUS_UP_FOR_ADOPTION, Animal::STATUS_ADOPTED, Animal::STATUS_DELETED], true)) {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }

        return $this->render('admin/animals.html.twig', ['q' => $q, 'status' => $status] + $this->paginate($qb, $request));
    }

    #[Route('/animals/{id}/{action}', name: 'animal_action', requirements: ['id' => '\d+', 'action' => 'hide|restore'], methods: ['POST'])]
    public function animalAction(Animal $animal, string $action, Request $request, #[CurrentUser] User $admin): Response
    {
        $this->checkToken($request);

        if ($action === 'hide' && !$animal->isDeleted()) {
            $animal->softDelete();
            $this->addFlash('success', sprintf('L\'annonce de %s est masquée.', $animal->getName()));
        } elseif ($action === 'restore' && $animal->isDeleted()) {
            $animal->restore();
            $this->addFlash('success', sprintf('L\'annonce de %s est rétablie.', $animal->getName()));
        } else {
            return $this->redirectToRoute('admin_animals');
        }

        $this->audit->log($admin, 'animal.' . $action, sprintf('Animal %s (#%d)', $animal->getName(), $animal->getId()));
        $this->em->flush();

        return $this->redirectToRoute('admin_animals', array_filter([
            'q' => $request->getPayload()->getString('q'),
            'status' => $request->getPayload()->getString('status'),
        ]));
    }

    // --- Reports (#43) ------------------------------------------------------

    #[Route('/reports', name: 'reports', methods: ['GET'])]
    public function reports(Request $request, ReportRepository $reports): Response
    {
        $status = $request->query->getString('status', ReportStatus::New->value);
        $status = $status === 'all' ? null : (ReportStatus::tryFrom($status) ?? ReportStatus::New);

        return $this->render('admin/reports.html.twig', [
            'reports' => $reports->findByStatus($status),
            'status' => $status,
            'statuses' => ReportStatus::cases(),
        ]);
    }

    #[Route('/reports/{id}/{action}', name: 'report_action', requirements: ['id' => '\d+', 'action' => 'hide|handled|rejected|reopen'], methods: ['POST'])]
    public function reportAction(Report $report, string $action, Request $request, #[CurrentUser] User $admin): Response
    {
        $this->checkToken($request);

        if ($action === 'hide') {
            // Hiding = the existing soft delete; the report is then handled.
            $animal = $report->animal;
            if ($animal === null) {
                throw $this->createNotFoundException('Seule une annonce peut être masquée.');
            }
            if (!$animal->isDeleted()) {
                $animal->softDelete();
                $this->audit->log($admin, 'animal.hide', sprintf('Animal %s (#%d), signalement #%d', $animal->getName(), $animal->getId(), $report->id));
            }
            $report->close(ReportStatus::Handled, $admin);
            $this->addFlash('success', sprintf('L\'annonce de %s est masquée, le signalement est traité.', $animal->getName()));
        } else {
            $status = match ($action) {
                'handled' => ReportStatus::Handled,
                'rejected' => ReportStatus::Rejected,
                default => ReportStatus::New,
            };
            $report->close($status, $admin);
            $this->addFlash('success', sprintf('Signalement #%d : %s.', $report->id, mb_strtolower($status->label())));
        }
        $this->audit->log($admin, 'report.' . $action, sprintf('Signalement #%d (%s)', $report->id, $report->targetLabel()));
        $this->em->flush();

        return $this->redirectToRoute('admin_reports', array_filter(['status' => $request->getPayload()->getString('status')]));
    }

    // --- Adoption requests -------------------------------------------------

    #[Route('/adoption-requests', name: 'adoption_requests', methods: ['GET'])]
    public function adoptionRequests(Request $request): Response
    {
        $status = AdoptionRequestStatus::tryFrom($request->query->getString('status'));
        $qb = $this->em->createQueryBuilder()
            ->select('r', 'a', 'u')->from(AdoptionRequest::class, 'r')
            ->join('r.animal', 'a')
            ->join('r.adopter', 'u')
            ->orderBy('r.id', SortDirection::Descending);
        if ($status !== null) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        return $this->render('admin/adoption_requests.html.twig', ['status' => $status] + $this->paginate($qb, $request));
    }

    // --- Audit log ---------------------------------------------------------

    #[Route('/log', name: 'log', methods: ['GET'])]
    public function log(AdminLogRepository $logs): Response
    {
        return $this->render('admin/log.html.twig', ['logs' => $logs->latest(200)]);
    }

    /** @return array{items: Paginator<mixed>, page: int, pageCount: int, total: int} */
    private function paginate(QueryBuilder $qb, Request $request): array
    {
        $page = max(1, $request->query->getInt('page', 1));
        $qb->setFirstResult(($page - 1) * self::PAGE_SIZE)->setMaxResults(self::PAGE_SIZE);
        $items = new Paginator($qb);
        $total = count($items);

        return ['items' => $items, 'page' => $page, 'pageCount' => max(1, (int) ceil($total / self::PAGE_SIZE)), 'total' => $total];
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
