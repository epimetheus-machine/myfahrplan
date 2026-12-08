<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\GroupMembershipRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_ADMIN)]
final class UserController extends AbstractController
{
    #[Route('/admin/users', name: 'app_admin_users', methods: ['GET'])]
    public function index(UserRepository $users, GroupMembershipRepository $memberships): Response
    {
        return $this->render('admin/users.html.twig', [
            'users' => $users->findAllOrderedByName(),
            'group_names' => $memberships->findGroupNamesByUser(),
        ]);
    }
}
