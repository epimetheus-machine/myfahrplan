<?php

namespace App\Controller;

use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkComment;
use App\Entity\TalkMark;
use App\Entity\TalkTag;
use App\Entity\TalkWatch;
use App\Entity\User;
use App\Entity\Visibility;
use App\Entity\WatchKind;
use App\Form\TalkCommentType;
use App\Repository\GroupMembershipRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\TalkTagRepository;
use App\Repository\TalkWatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * What users store about talks: marks, tags and comments.
 *
 * The forms work without JavaScript; with htmx, marks and tags are updated in
 * place (the response is the updated fragment instead of a redirect).
 */
#[IsGranted(User::ROLE_USER)]
#[Route('/talks/{id}', requirements: ['id' => '[0-9a-f-]{36}'])]
final class TalkController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly GroupMembershipRepository $memberships,
    ) {
    }

    #[Route('/mark', name: 'app_talk_mark', methods: ['POST'])]
    #[IsCsrfTokenValid('talk')]
    public function mark(Talk $talk, Request $request, #[CurrentUser] User $user, TalkMarkRepository $marks): Response
    {
        $payload = $request->getPayload();
        $level = MarkLevel::tryFrom($payload->getString('level'));
        $mark = $marks->findOneByUserAndTalk($user, $talk);
        $inGroup = $this->memberships->isInGroupFor($user, $talk->getConference());

        if ($payload->has('visibility')) {
            // Share or unshare the mark; without a mark there is nothing to do.
            $visibility = Visibility::tryFrom($payload->getString('visibility'));
            if (null !== $mark && null !== $visibility && ($inGroup || Visibility::Private === $visibility)) {
                $mark->setVisibility($visibility, $this->clock->now());
            }
        } elseif (null === $level) {
            if (null !== $mark) {
                $this->entityManager->remove($mark);
                $mark = null;
            }
        } elseif (null === $mark) {
            // The form's sharing checkbox, preset from the profile; without it (not
            // in a group for the conference) the profile's default.
            $visibility = $payload->has('choose_visibility')
                ? ($inGroup && $payload->getBoolean('shared') ? Visibility::Groups : Visibility::Private)
                : $user->getDefaultVisibility();
            $mark = new TalkMark($user, $talk, $level, $this->clock->now(), $visibility);
            $this->entityManager->persist($mark);
        } else {
            $mark->setLevel($level, $this->clock->now());
        }
        $this->entityManager->flush();

        if ($request->headers->has('HX-Request')) {
            return $this->render('talk/_mark.html.twig', [
                'talk' => $talk,
                'mark' => $mark,
                'levels' => MarkLevel::cases(),
                'compact' => $payload->getBoolean('compact'),
                'return_to' => $this->returnPath($request),
                'in_group' => $inGroup,
            ]);
        }

        return $this->redirectBack($request, $talk);
    }

    /**
     * Sets or clears whether the user watched the talk, per kind: each
     * button sends its kind with 1 or 0.
     */
    #[Route('/watch', name: 'app_talk_watch', methods: ['POST'])]
    #[IsCsrfTokenValid('talk')]
    public function watch(Talk $talk, Request $request, #[CurrentUser] User $user, TalkWatchRepository $watches): Response
    {
        $payload = $request->getPayload();
        $watch = $watches->findOneByUserAndTalk($user, $talk) ?? new TalkWatch($user, $talk);

        foreach (WatchKind::cases() as $kind) {
            if ($payload->has($kind->value)) {
                $watch->setWatched($kind, $payload->getBoolean($kind->value), $this->clock->now());
            }
        }

        if ($watch->isEmpty()) {
            if ($this->entityManager->contains($watch)) {
                $this->entityManager->remove($watch);
            }
            $watch = null;
        } else {
            $this->entityManager->persist($watch);
        }
        $this->entityManager->flush();

        if ($request->headers->has('HX-Request')) {
            return $this->render('talk/_watch.html.twig', [
                'talk' => $talk,
                'watch' => $watch,
                'compact' => $payload->getBoolean('compact'),
                'return_to' => $this->returnPath($request),
            ]);
        }

        return $this->redirectBack($request, $talk);
    }

    #[Route('/tags', name: 'app_talk_tag_add', methods: ['POST'])]
    #[IsCsrfTokenValid('talk')]
    public function addTag(Talk $talk, Request $request, #[CurrentUser] User $user, TalkTagRepository $tags): Response
    {
        $label = TalkTag::normalize($request->getPayload()->getString('label'));
        if ('' !== $label && !\in_array($label, $tags->findLabelsByUserAndTalk($user, $talk), true)) {
            $this->entityManager->persist(new TalkTag($user, $talk, $label, $this->clock->now()));
            $this->entityManager->flush();
        }

        return $this->tagsResponse($talk, $request, $user, $tags);
    }

    #[Route('/tags/delete', name: 'app_talk_tag_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('talk')]
    public function deleteTag(Talk $talk, Request $request, #[CurrentUser] User $user, TalkTagRepository $tags): Response
    {
        $tag = $tags->findOneBy(['user' => $user, 'talk' => $talk, 'label' => $request->getPayload()->getString('label')]);
        if (null !== $tag) {
            $this->entityManager->remove($tag);
            $this->entityManager->flush();
        }

        return $this->tagsResponse($talk, $request, $user, $tags);
    }

    #[Route('/comments', name: 'app_talk_comment', methods: ['POST'])]
    public function comment(Talk $talk, Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(TalkCommentType::class, null, ['can_share' => $this->memberships->isInGroupFor($user, $talk->getConference())]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{body: string, shared?: bool} $data */
            $data = $form->getData();
            $visibility = ($data['shared'] ?? false) ? Visibility::Groups : Visibility::Private;
            $comment = new TalkComment($user, $talk, $data['body'], $this->clock->now(), $visibility);
            $this->entityManager->persist($comment);
            $this->entityManager->flush();
            $this->addFlash('success', 'talk.comment.flash.added');

            return $this->redirect($this->talkUrl($talk).'#comment-'.$comment->getId());
        }

        $this->addFlash('danger', 'talk.comment.flash.invalid');

        return $this->redirect($this->talkUrl($talk).'#comments');
    }

    private function tagsResponse(Talk $talk, Request $request, User $user, TalkTagRepository $tags): Response
    {
        if ($request->headers->has('HX-Request')) {
            return $this->render('talk/_tags.html.twig', [
                'talk' => $talk,
                'tags' => $tags->findLabelsByUserAndTalk($user, $talk),
                'tag_suggestions' => $tags->findLabelsByUser($user, $talk->getConference()),
            ]);
        }

        return $this->redirect($this->talkUrl($talk).'#tags');
    }

    /**
     * Without JavaScript: back to the page, at the talk's row of the schedule.
     */
    private function redirectBack(Request $request, Talk $talk): Response
    {
        $path = $this->returnPath($request);
        if (null === $path) {
            return $this->redirect($this->talkUrl($talk));
        }

        return $this->redirect(explode('#', $path, 2)[0].'#talk-'.$talk->getId()->toRfc4122());
    }

    /**
     * The page to return to after a form without JavaScript; only local paths.
     */
    private function returnPath(Request $request): ?string
    {
        $path = $request->getPayload()->getString('return_to');

        return 1 === preg_match('#^/(?![/\\\\])[^\s]*$#', $path) ? $path : null;
    }

    private function talkUrl(Talk $talk): string
    {
        return $this->generateUrl('app_talk', ['slug' => $talk->getConference()->getSlug(), 'guid' => $talk->getGuid()->toRfc4122()]);
    }
}
