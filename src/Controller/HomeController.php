<?php

namespace App\Controller;

use App\Entity\Conference;
use App\Entity\User;
use App\Repository\ConferenceRepository;
use App\Repository\GroupRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HomeController extends AbstractController
{
    public function __construct(
        private readonly ConferenceRepository $conferences,
        private readonly TalkMarkRepository $marks,
        private readonly GroupRepository $groups,
    ) {
    }

    /**
     * The landing page; once logged in, the list of conferences.
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(#[CurrentUser] ?User $user): Response
    {
        if (null === $user) {
            return $this->render('home/index.html.twig');
        }

        return $this->redirectToRoute('app_conferences');
    }

    #[Route('/conferences', name: 'app_conferences', methods: ['GET'])]
    #[IsGranted(User::ROLE_USER)]
    public function conferences(#[CurrentUser] User $user, TalkRepository $talks): Response
    {
        $markCounts = $this->marks->countByUserPerConference($user);
        $groupNames = $this->groupNamesPerConference($user);

        // The user's conferences: where they marked talks or plan with a group.
        $own = [];
        $other = [];
        foreach ($this->conferences->findAllOrdered() as $conference) {
            if ($this->isOwn($conference, $markCounts, $groupNames)) {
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

    /**
     * @return array<string, list<string>> the names of the user's groups per conference id
     */
    private function groupNamesPerConference(User $user): array
    {
        $groupNames = [];
        foreach ($this->groups->findByUser($user) as $group) {
            foreach ($group->getConferences() as $conference) {
                $groupNames[$conference->getId()->toRfc4122()][] = $group->getName();
            }
        }

        return $groupNames;
    }

    /**
     * @param array<string, int>          $markCounts
     * @param array<string, list<string>> $groupNames
     */
    private function isOwn(Conference $conference, array $markCounts, array $groupNames): bool
    {
        $id = $conference->getId()->toRfc4122();

        return ($markCounts[$id] ?? 0) > 0 || isset($groupNames[$id]);
    }
}
