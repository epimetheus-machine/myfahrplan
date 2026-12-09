<?php

namespace App\Controller\Admin;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\NotificationType;
use App\Entity\User;
use App\Form\GroupType;
use App\Notification\Notifier;
use App\Repository\GroupMembershipRepository;
use App\Repository\GroupRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

#[IsGranted(User::ROLE_ADMIN)]
#[Route('/admin/groups')]
final class GroupController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GroupMembershipRepository $memberships,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'app_admin_groups', methods: ['GET', 'POST'])]
    public function index(Request $request, GroupRepository $groups): Response
    {
        $group = new Group('', $this->clock->now());
        $form = $this->createForm(GroupType::class, $group);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($group);
            $this->entityManager->flush();
            $this->addFlash('success', 'admin.group.flash.created');

            return $this->redirectToRoute('app_admin_group_edit', ['id' => $group->getId()]);
        }

        return $this->render('admin/groups/index.html.twig', [
            'form' => $form,
            'groups' => $groups->findAllOrderedByName(),
            'member_counts' => $groups->countMembers(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}', name: 'app_admin_group_edit', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['GET', 'POST'])]
    public function edit(Group $group, Request $request, UserRepository $users): Response
    {
        $form = $this->createForm(GroupType::class, $group);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'admin.group.flash.saved');

            return $this->redirectToRoute('app_admin_group_edit', ['id' => $group->getId()]);
        }
        if ($form->isSubmitted()) {
            // Do not show the invalid name in the heading.
            $this->entityManager->refresh($group);
        }

        $memberships = $this->memberships->findByGroup($group);
        $memberIds = array_map(static fn (GroupMembership $membership): string => $membership->getUser()->getId()->toRfc4122(), $memberships);

        return $this->render('admin/groups/edit.html.twig', [
            'group' => $group,
            'form' => $form,
            'memberships' => $memberships,
            'candidates' => array_values(array_filter(
                $users->findAllOrderedByName(),
                static fn (User $user): bool => !\in_array($user->getId()->toRfc4122(), $memberIds, true),
            )),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/members', name: 'app_admin_group_member_add', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('group-members')]
    public function addMember(Group $group, Request $request, UserRepository $users, Notifier $notifier): Response
    {
        $userId = $request->getPayload()->getString('user');
        $user = Uuid::isValid($userId) ? $users->find(Uuid::fromString($userId)) : null;

        if (null === $user) {
            $this->addFlash('danger', 'admin.group.flash.no_user');
        } elseif (null === $this->memberships->findOneByGroupAndUser($group, $user)) {
            $this->entityManager->persist(new GroupMembership($group, $user, $this->clock->now()));
            $notifier->send($user, NotificationType::AddedToGroup, [
                'group' => ['id' => $group->getId()->toRfc4122(), 'name' => $group->getName()],
                'conferences' => array_values(array_map(static fn (Conference $conference): string => $conference->getTitle(), $group->getConferences()->toArray())),
            ]);
            $this->entityManager->flush();
            $this->addFlash('success', 'admin.group.flash.member_added');
        }

        return $this->redirectToRoute('app_admin_group_edit', ['id' => $group->getId(), '_fragment' => 'members']);
    }

    #[Route('/{id}/members/{membership}/remove', name: 'app_admin_group_member_remove', requirements: ['id' => '[0-9a-f-]{36}', 'membership' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('group-members')]
    public function removeMember(Group $group, #[MapEntity(id: 'membership')] GroupMembership $membership): Response
    {
        if (!$membership->getGroup()->getId()->equals($group->getId())) {
            throw $this->createNotFoundException('Membership not found.');
        }

        $this->entityManager->remove($membership);
        $this->entityManager->flush();
        $this->addFlash('success', 'admin.group.flash.member_removed');

        return $this->redirectToRoute('app_admin_group_edit', ['id' => $group->getId(), '_fragment' => 'members']);
    }

    #[Route('/{id}/delete', name: 'app_admin_group_delete', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['POST'])]
    #[IsCsrfTokenValid('delete-group')]
    public function delete(Group $group): Response
    {
        $this->entityManager->remove($group);
        $this->entityManager->flush();
        $this->addFlash('success', 'admin.group.flash.deleted');

        return $this->redirectToRoute('app_admin_groups');
    }
}
