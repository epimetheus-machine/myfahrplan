<?php

namespace App\Controller;

use App\Entity\TalkComment;
use App\Entity\User;
use App\Entity\Visibility;
use App\Form\TalkCommentType;
use App\Repository\GroupMembershipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
#[Route('/comments/{id}', requirements: ['id' => '[0-9a-f-]{36}'])]
final class CommentController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/edit', name: 'app_comment_edit', methods: ['GET', 'POST'])]
    public function edit(TalkComment $comment, Request $request, #[CurrentUser] User $user, GroupMembershipRepository $memberships): Response
    {
        $this->denyUnlessOwner($comment, $user);

        // A shared comment can always be made private again.
        $canShare = $comment->isShared() || $memberships->isInGroupFor($user, $comment->getTalk()->getConference());
        $form = $this->createForm(TalkCommentType::class, ['body' => $comment->getBody(), 'shared' => $comment->isShared()], ['can_share' => $canShare]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{body: string, shared?: bool} $data */
            $data = $form->getData();
            $comment->setBody($data['body'], $this->clock->now());
            if ($canShare) {
                $comment->setVisibility(($data['shared'] ?? false) ? Visibility::Groups : Visibility::Private);
            }
            $this->entityManager->flush();
            $this->addFlash('success', 'talk.comment.flash.saved');

            return $this->redirect($this->talkUrl($comment).'#comment-'.$comment->getId());
        }

        return $this->render('comment/edit.html.twig', [
            'comment' => $comment,
            'talk' => $comment->getTalk(),
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/delete', name: 'app_comment_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('comment')]
    public function delete(TalkComment $comment, #[CurrentUser] User $user): Response
    {
        $this->denyUnlessOwner($comment, $user);

        $url = $this->talkUrl($comment).'#comments';
        $this->entityManager->remove($comment);
        $this->entityManager->flush();
        $this->addFlash('success', 'talk.comment.flash.deleted');

        return $this->redirect($url);
    }

    private function denyUnlessOwner(TalkComment $comment, User $user): void
    {
        // Answer 404, not 403: other users' comments are not revealed.
        if (!$comment->getUser()->getId()->equals($user->getId())) {
            throw $this->createNotFoundException('Comment not found.');
        }
    }

    private function talkUrl(TalkComment $comment): string
    {
        $talk = $comment->getTalk();

        return $this->generateUrl('app_talk', ['slug' => $talk->getConference()->getSlug(), 'guid' => $talk->getGuid()->toRfc4122()]);
    }
}
