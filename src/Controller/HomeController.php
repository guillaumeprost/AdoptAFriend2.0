<?php

namespace App\Controller;

use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Home\HomeStats;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class HomeController extends AbstractController
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    #[Route('/', name: 'homepage')]
    public function index(HomeStats $stats): Response
    {
        $lastAnimals = $this->doctrine->getRepository(Animal::class)->findLasts();

        $lastOrganisations = $this->doctrine->getRepository(Organisation::class)->findLasts();

        return $this->render('home/index.html.twig', [
            'lastAnimals' => $lastAnimals,
            'lastOrganisations' => $lastOrganisations,
            'stats' => $stats->figures(),
        ]);
    }
}
