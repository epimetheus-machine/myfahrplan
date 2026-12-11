<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\GroupMembershipRepository;
use App\Repository\UserAvatarRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
final class AvatarController extends AbstractController
{
    /**
     * A user's avatar image, for the user and the members of their groups.
     * The version in the URL changes with the image, so it can be cached for good.
     */
    #[Route('/avatars/{id}/{version}.webp', name: 'app_avatar', requirements: ['id' => '[0-9a-f-]{36}', 'version' => '[0-9a-f]{16}'], methods: ['GET'])]
    public function show(
        #[MapEntity(id: 'id')] User $owner,
        string $version,
        #[CurrentUser] User $user,
        UserAvatarRepository $avatars,
        GroupMembershipRepository $memberships,
    ): Response {
        $visible = $owner->getId()->equals($user->getId()) || $memberships->shareGroup($user, $owner);
        $avatar = $visible && $version === $owner->getAvatarVersion() ? $avatars->findOneByUser($owner) : null;
        if (null === $avatar) {
            throw $this->createNotFoundException('Avatar not found.');
        }

        $response = new Response($avatar->getImage(), Response::HTTP_OK, ['Content-Type' => 'image/webp']);
        $response->setPrivate();
        $response->setMaxAge(31_536_000);
        $response->setImmutable();

        return $response;
    }
}
