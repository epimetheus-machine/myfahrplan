<?php

namespace App\Controller;

use App\Entity\Conference;
use App\Entity\User;
use App\Repository\ConferenceRepository;
use App\Repository\GroupRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use Psr\Clock\ClockInterface;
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
     * The landing page; once logged in, the conference that is on now or comes
     * next (the brand link leads here), or else the list of conferences.
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(#[CurrentUser] ?User $user, ClockInterface $clock): Response
    {
        if (null === $user) {
            return $this->render('home/index.html.twig');
        }

        $current = $this->findCurrent($user, $clock->now());

        return null !== $current
            ? $this->redirectToRoute('app_schedule', ['slug' => $current->getSlug()])
            : $this->redirectToRoute('app_conferences');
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
     * The conference on now, else the next one, by the dates of its schedule
     * in its own time zone: the user's own conferences first, then any.
     */
    private function findCurrent(User $user, \DateTimeImmutable $now): ?Conference
    {
        $markCounts = $this->marks->countByUserPerConference($user);
        $groupNames = $this->groupNamesPerConference($user);

        // The first of each kind, by rank: own and on now (0), own and coming
        // (1), other and on now (2), other and coming (3). Candidates come in
        // order of their start.
        $found = [];
        foreach ($this->conferences->findNotEndedBefore($now->modify('-1 day')) as $conference) {
            $start = $conference->getStartDate();
            $end = $conference->getEndDate() ?? $start;
            if (null === $start || null === $end) {
                continue;
            }
            $today = $now->setTimezone($conference->getDateTimeZone())->format('Y-m-d');
            if ($end->format('Y-m-d') < $today) {
                continue;
            }
            $rank = ($this->isOwn($conference, $markCounts, $groupNames) ? 0 : 2) + ($start->format('Y-m-d') > $today ? 1 : 0);
            $found[$rank] ??= $conference;
        }
        ksort($found);

        return $found[array_key_first($found)] ?? null;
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
