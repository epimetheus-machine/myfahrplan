<?php

namespace App\Controller;

use App\Account\DataExporter;
use App\Calendar\FeedOptions;
use App\Entity\User;
use App\Form\ChangePasswordType;
use App\Form\Model\ChangePasswordData;
use App\Form\ProfileType;
use App\Repository\GroupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_USER)]
final class AccountController extends AbstractController
{
    #[Route('/account', name: 'app_account', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
        GroupRepository $groups,
    ): Response {
        $profileForm = $this->container->get('form.factory')->createNamed('profile', ProfileType::class, $user);
        $profileForm->handleRequest($request);
        if ($profileForm->isSubmitted() && $profileForm->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'account.flash.profile_saved');

            return $this->redirectToRoute('app_account');
        }

        $passwordData = new ChangePasswordData();
        $passwordForm = $this->container->get('form.factory')->createNamed('password', ChangePasswordType::class, $passwordData);
        $passwordForm->handleRequest($request);
        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            $user->setPassword($passwordHasher->hashPassword($user, $passwordData->newPassword));
            $entityManager->flush();
            // Keep the current session valid with the new password hash.
            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'account.flash.password_changed');

            return $this->redirectToRoute('app_account');
        }

        if ($profileForm->isSubmitted()) {
            // Do not show invalid profile changes in the navigation.
            $entityManager->refresh($user);
        }

        $invalid = ($profileForm->isSubmitted() && !$profileForm->isValid()) || ($passwordForm->isSubmitted() && !$passwordForm->isValid());

        return $this->render('account/index.html.twig', [
            'profile_form' => $profileForm,
            'password_form' => $passwordForm,
            'max_alarm' => FeedOptions::MAX_ALARM_MINUTES,
            'groups' => $groups->findByUser($user),
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Everything the user has stored, as a JSON download.
     */
    #[Route('/account/export', name: 'app_account_export', methods: ['GET'])]
    public function export(#[CurrentUser] User $user, DataExporter $exporter): JsonResponse
    {
        $data = $exporter->export($user);
        $response = new JsonResponse();
        $response->setEncodingOptions(\JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $response->setData($data);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            \sprintf('myfahrplan-export-%s.json', substr((string) $data['exportedAt'], 0, 10)),
        ));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
