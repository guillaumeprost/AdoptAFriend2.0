<?php

namespace App\Controller;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Organisation;
use App\Entity\User;
use App\Form\ImageFields;
use App\Form\RegistrationFormType;
use App\Service\FileService;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/user', name: 'user_')]
class UserController extends AbstractController
{
    public const AVATAR_DIR = 'user/avatar';

    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    public function checkUserLogin(): void
    {
        if (!$this->getUser()) {
            throw $this->createAccessDeniedException('You need to login first.');
        }
    }

    #[Route('/dashboard', name: 'dashboard')]
    public function dashboard(): Response
    {
        $this->checkUserLogin();

        $requests = $this->doctrine->getRepository(AdoptionRequest::class);
        \assert($requests instanceof \App\Repository\AdoptionRequest\AdoptionRequestRepository);
        $user = $this->getUser();
        \assert($user instanceof \App\Entity\User);
        return $this->render('user/dashboard.html.twig', [
            'openReceivedCount' => $requests->countOpenReceivedBy($user),
            'openReceived' => $requests->findReceivedBy($user, limit: 5),
            'sent' => array_slice($requests->findSentBy($this->getUser()), 0, 5),
        ]);
    }

    #[Route('/update', name: 'update')]
    public function update(Request $request, FileService $files): Response
    {
        $this->checkUserLogin();

        $user = $this->getUser();
        \assert($user instanceof User);
        $form = $this->createForm(RegistrationFormType::class, $user);

        $form->remove('plainPassword')->remove('agreeTerms');
        // Profile photo: unmapped, the entity stores the file name (as for the logos, #14).
        $form->add('avatarFile', FileType::class, [
            'label' => 'Photo de profil',
            'mapped' => false,
            'required' => false,
            'help' => 'Carrée de préférence. JPG, PNG ou WebP, 8 Mo maximum.',
            'attr' => ['accept' => 'image/*'],
            'constraints' => [ImageFields::image()],
        ]);
        if ($user->avatar !== null) {
            $form->add('removeAvatar', CheckboxType::class, [
                'label' => 'Retirer ma photo',
                'mapped' => false,
                'required' => false,
            ]);
        }
        $form->add('emailNotifications', CheckboxType::class, [
            'label' => 'Recevoir les notifications par e-mail',
            'help' => 'Nouvelles de tes demandes d\'adoption, demandes reçues… Elles restent toujours visibles sous la cloche.',
            'required' => false,
        ]);
        $form->add('update', SubmitType::class, [
            'label' => "Modifier",
            'attr' => ['class' => 'btn btn-primary'],
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $avatar = $form->get('avatarFile')->getData();
            if ($avatar instanceof UploadedFile) {
                $user->avatar = $files->replace($user->avatar, $avatar, self::AVATAR_DIR);
            } elseif ($form->has('removeAvatar') && $form->get('removeAvatar')->getData() === true) {
                $files->delete($user->avatar, self::AVATAR_DIR);
                $user->avatar = null;
            }
            $this->doctrine->getManager()->flush();

            $this->addFlash('success', 'Ton profil a bien été modifié.');

            return $this->redirectToRoute('user_update');
        }

        return $this->render('user/update.html.twig', [
            'user' => $user,
            'userForm' => $form->createView()
        ]);
    }

    #[Route('/animals', name: 'animals')]
    public function displayAnimals(): Response
    {
        $this->checkUserLogin();
        $user = $this->getUser();

        return $this->render('user/animals.html.twig', [
            'animals' => $user->getActiveAnimals()
        ]);
    }

    #[Route('/organisation', name: 'organisation')]
    public function displayOrganisation(): Response
    {
        $this->checkUserLogin();
        $user = $this->getUser();

        if (! $user->getOrganisation() instanceof Organisation) {
            return $this->redirectToRoute('organisation_create');
        }

        return $this->redirectToRoute('organisation_display', ['id' => $user->getOrganisation()->getId()]);
    }
    #[Route('/list', name: 'organisations')]
    public function list(): Response
    {
        $users = $this->doctrine->getRepository(User::class)->findAll();

        return $this->render('user/list.html.twig', [
            'users' => $users
        ]);
    }
}
