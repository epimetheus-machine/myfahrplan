<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ConferenceRepository;
use App\Repository\GroupRepository;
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
        GroupRepository $groups,
    ): Response {
        if (null === $user) {
            return $this->render('home/index.html.twig');
        }

        $markCounts = $marks->countByUserPerConference($user);

        // The names of the user's groups per conference id.
        $groupNames = [];
        foreach ($groups->findByUser($user) as $group) {
            foreach ($group->getConferences() as $conference) {
                $groupNames[$conference->getId()->toRfc4122()][] = $group->getName();
            }
        }

        // The user's conferences: where they marked talks or plan with a group.
        $own = [];
        $other = [];
        foreach ($conferences->findAllOrdered() as $conference) {
            $id = $conference->getId()->toRfc4122();
            if (($markCounts[$id] ?? 0) > 0 || isset($groupNames[$id])) {
                $own[] = $conference;
            } else {
                $other[] = $conference;
            }
        }

        return $this->render('home/dashboard.html.twig', [
            'own_conferences' => $own,
            'other_conferences' => $other,
            'talk_counts' => $talks->countScheduledByConference(),
            'mark_counts' => $markCounts,
            'group_names' => $groupNames,
        ]);
    }
}
