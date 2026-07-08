<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'home')]
    public function index(): Response
    {
        // Si l'utilisateur est connecté
        if ($this->getUser()) {
            // Si c'est un admin → redirection vers le panel admin
            if ($this->isGranted('ROLE_ADMIN')) {
                return $this->redirectToRoute('admin');
            }
            // Sinon → redirection vers le dashboard utilisateur
            return $this->redirectToRoute('user_dashboard');
        }

        // Si pas connecté → affiche la page d'accueil
        return $this->render('home/index.html.twig');
    }
}