<?php

namespace App\Controller;

use App\Entity\Conference;
use App\Entity\HiddenRoom;
use App\Entity\MarkLevel;
use App\Entity\Room;
use App\Entity\TalkComment;
use App\Entity\User;
use App\Entity\Visibility;
use App\Form\TalkCommentType;
use App\Repository\GroupMembershipRepository;
use App\Repository\HiddenRoomRepository;
use App\Repository\ScheduleSeenRepository;
use App\Repository\SpeakerFavoriteRepository;
use App\Repository\TalkChangeRepository;
use App\Repository\TalkCommentRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkRepository;
use App\Repository\TalkTagRepository;
use App\Repository\TalkWatchRepository;
use App\Schedule\View\Fahrplan\FahrplanBuilder;
use App\Schedule\View\OverlapTimeline;
use App\Schedule\View\ScheduleFilter;
use App\Schedule\View\ScheduleSettings;
use App\Schedule\View\ScheduleViewBuilder;
use App\Schedule\View\TimelineBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
#[Route('/conferences/{slug}', requirements: ['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])]
final class ScheduleController extends AbstractController
{
    #[Route('', name: 'app_schedule', methods: ['GET'])]
    public function schedule(
        #[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference,
        Request $request,
        #[CurrentUser] User $user,
        ScheduleViewBuilder $builder,
        TimelineBuilder $timelineBuilder,
        FahrplanBuilder $fahrplanBuilder,
        ScheduleSeenRepository $seen,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
    ): Response {
        $settings = ScheduleSettings::fromRequest($request);
        // From the controls of a setting: keep it, and go on to the page without it in the URL.
        $changed = $request->query->getString('remember');
        // Conferences differ in their stages, so that choice is for this one only.
        $path = ScheduleSettings::STAGES === $changed ? $this->generateUrl('app_schedule', ['slug' => $conference->getSlug()]) : '/';
        if (null !== $cookie = $settings->remember($changed, $path)) {
            $query = array_diff_key($request->query->all(), [$changed => true, 'remember' => true]);
            $response = $this->redirectToRoute('app_schedule', [...$query, 'slug' => $conference->getSlug()]);
            $response->headers->setCookie($cookie);

            return $response;
        }

        $now = $clock->now();
        // Talks added after the first visit, or the last review, are new to the user.
        $seenAt = $seen->findOrCreate($user, $conference, $now)->getSeenAt();
        $entityManager->flush();
        $view = $builder->build($conference, $user, ScheduleFilter::fromQuery($request->query), $settings->isMainStagesOnly(), $now, $seenAt);

        return $this->render('schedule/index.html.twig', [
            'conference' => $conference,
            'filter' => $view->filter,
            'view' => $view,
            'settings' => $settings,
            'timeline' => 'timeline' === $settings->view() ? $timelineBuilder->build($view, $conference->getDateTimeZone()) : null,
            'fahrplan' => 'fahrplan' === $settings->view() ? $fahrplanBuilder->build($view, $conference->getDateTimeZone()) : null,
            'levels' => MarkLevel::cases(),
            'now' => $now,
        ]);
    }

    /**
     * The user reviewed the new talks: those added from now on are new.
     */
    #[Route('/seen', name: 'app_schedule_seen', methods: ['POST'])]
    #[IsCsrfTokenValid('schedule-seen')]
    public function seen(
        #[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference,
        #[CurrentUser] User $user,
        ScheduleSeenRepository $seen,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
    ): Response {
        $seen->findOrCreate($user, $conference, $clock->now())->setSeenAt($clock->now());
        $entityManager->flush();

        return $this->redirectToRoute('app_schedule', ['slug' => $conference->getSlug()]);
    }

    /**
     * Shows or hides rooms for the user: rooms[<id>] is 1 or 0. Rooms that
     * are not sent stay as they are. The query is that of the schedule to
     * return to.
     */
    #[Route('/rooms', name: 'app_schedule_rooms', methods: ['POST'])]
    #[IsCsrfTokenValid('schedule-rooms')]
    public function rooms(
        #[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference,
        Request $request,
        #[CurrentUser] User $user,
        HiddenRoomRepository $hiddenRooms,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
    ): Response {
        $choices = $request->getPayload()->all('rooms');
        $hidden = $hiddenRooms->findByUserAndConference($user, $conference);
        foreach ($entityManager->getRepository(Room::class)->findBy(['conference' => $conference]) as $room) {
            $id = $room->getId()->toRfc4122();
            $choice = $choices[$id] ?? null;
            if ('0' === $choice && !isset($hidden[$id])) {
                $entityManager->persist(new HiddenRoom($user, $room, $clock->now()));
            } elseif ('1' === $choice && isset($hidden[$id])) {
                $entityManager->remove($hidden[$id]);
            }
        }
        $entityManager->flush();

        return $this->redirectToRoute('app_schedule', [...$request->query->all(), 'slug' => $conference->getSlug()]);
    }

    #[Route('/talks/{guid}', name: 'app_talk', requirements: ['guid' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function talk(
        #[MapEntity(mapping: ['slug' => 'slug'])] Conference $conference,
        string $guid,
        #[CurrentUser] User $user,
        TalkRepository $talks,
        TalkMarkRepository $marks,
        TalkWatchRepository $watches,
        TalkTagRepository $tags,
        TalkCommentRepository $comments,
        GroupMembershipRepository $memberships,
        SpeakerFavoriteRepository $favorites,
        TalkChangeRepository $changes,
        ClockInterface $clock,
        Request $request,
    ): Response {
        $talk = $talks->findOneByConferenceAndGuid($conference, $guid) ?? throw $this->createNotFoundException('Talk not found.');
        $fellows = $memberships->findFellowMemberIds($user, $conference);
        $inGroup = $memberships->isInGroupFor($user, $conference);

        // From the schedule with JavaScript: the essentials, for the talk dialog.
        if ($request->headers->has('HX-Request')) {
            $response = $this->render('talk/_dialog.html.twig', [
                'conference' => $conference,
                'talk' => $talk,
                'now' => $clock->now(),
                'mark' => $marks->findOneByUserAndTalk($user, $talk),
                'watch' => $watches->findOneByUserAndTalk($user, $talk),
                'group_marks' => $marks->findSharedOnTalk($fellows, $talk),
                'in_group' => $inGroup,
                'favorite_ids' => $favorites->findIdentityIdsByUser($user),
                'levels' => MarkLevel::cases(),
                'overlap_timeline' => new OverlapTimeline($talk, $marks->findOverlapping($user, $talk)),
            ]);
            $response->setVary('HX-Request', false);

            return $response;
        }

        $response = $this->render('talk/show.html.twig', [
            'conference' => $conference,
            'talk' => $talk,
            'now' => $clock->now(),
            'mark' => $marks->findOneByUserAndTalk($user, $talk),
            'watch' => $watches->findOneByUserAndTalk($user, $talk),
            'tags' => $tags->findLabelsByUserAndTalk($user, $talk),
            'tag_suggestions' => $tags->findLabelsByUser($user),
            'comments' => $comments->findVisibleOnTalk($user, $talk, $fellows),
            'group_marks' => $marks->findSharedOnTalk($fellows, $talk),
            'in_group' => $inGroup,
            'favorite_ids' => $favorites->findIdentityIdsByUser($user),
            'comment_form' => $this->createForm(TalkCommentType::class, ['body' => '', 'shared' => Visibility::Groups === $user->getDefaultVisibility()], [
                'action' => $this->generateUrl('app_talk_comment', ['id' => $talk->getId()]),
                'can_share' => $inGroup,
            ]),
            'levels' => MarkLevel::cases(),
            'overlap_timeline' => new OverlapTimeline($talk, $marks->findOverlapping($user, $talk)),
            'max_comment_length' => TalkComment::MAX_LENGTH,
            'changes' => $changes->findByTalk($talk),
        ]);
        $response->setVary('HX-Request', false);

        return $response;
    }
}
