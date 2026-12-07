<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ConferenceRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        #[CurrentUser] ?User $user,
        ConferenceRepository $conferences,
        TalkRepository $talks,
        TalkMarkRepository $marks,
    ): Response {
        if (null === $user) {
            return $this->render('home/index.html.twig');
        }

        return $this->render('home/dashboard.html.twig', [
            'conferences' => $conferences->findAllOrdered(),
            'talk_counts' => $talks->countScheduledByConference(),
            'mark_counts' => $marks->countByUserPerConference($user),
        ]);
    }
}
