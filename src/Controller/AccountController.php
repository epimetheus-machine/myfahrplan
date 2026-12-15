<?php

namespace App\Controller;

use App\Account\AvatarImage;
use App\Account\DataExporter;
use App\Calendar\FeedOptions;
use App\Entity\NotificationChannel;
use App\Entity\User;
use App\Entity\UserAvatar;
use App\Entity\Visibility;
use App\Form\AvatarType;
use App\Form\ChangePasswordType;
use App\Form\Model\ChangePasswordData;
use App\Form\Model\NotificationSettingsData;
use App\Form\NotificationSettingsType;
use App\Form\ProfileType;
use App\Mail\MailerStatus;
use App\Message\SendVerificationEmail;
use App\Notification\Channel\DeliveryChannel;
use App\Notification\Channel\DeliveryFailedException;
use App\Repository\GroupRepository;
use App\Repository\NotificationSettingsRepository;
use App\Repository\TalkMarkRepository;
use App\Repository\UserAvatarRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_USER)]
final class AccountController extends AbstractController
{
    #[Route('/account', name: 'app_account', methods: ['GET', 'POST'])]
    public function profile(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        GroupRepository $groups,
        MailerStatus $mailerStatus,
        UserAvatarRepository $avatars,
        TalkMarkRepository $marks,
        AvatarImage $avatarImage,
        ClockInterface $clock,
        TranslatorInterface $translator,
    ): Response {
        $avatarForm = $this->container->get('form.factory')->createNamed('avatar', AvatarType::class, null, [
            'action' => $this->generateUrl('app_account'),
        ]);
        $avatarForm->handleRequest($request);
        if ($avatarForm->isSubmitted() && $avatarForm->isValid()) {
            /** @var UploadedFile $file */
            $file = $avatarForm->get('image')->getData();
            try {
                $image = $avatarImage->create($file->getContent());
            } catch (\InvalidArgumentException) {
                $avatarForm->get('image')->addError(new FormError($translator->trans('account.avatar.type', domain: 'validators')));
            }
            if (isset($image)) {
                $avatar = $avatars->findOneByUser($user);
                if (null === $avatar) {
                    $entityManager->persist(new UserAvatar($user, $image, $clock->now()));
                } else {
                    $avatar->setImage($image, $clock->now());
                }
                $user->setAvatarVersion(substr(hash('sha256', $image), 0, 16));
                $entityManager->flush();
                $this->addFlash('success', 'account.flash.avatar_saved');

                return $this->redirectToRoute('app_account');
            }
        }

        $markCounts = $marks->countByUser($user);
        $form = $this->container->get('form.factory')->createNamed('profile', ProfileType::class, $user, ['has_marks' => $markCounts['total'] > 0]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->addFlash('success', 'account.flash.profile_saved');

            return $this->redirectToRoute('app_account');
        }

        if ($form->isSubmitted()) {
            // Do not show invalid profile changes in the navigation.
            $entityManager->refresh($user);
        }

        return $this->render('account/profile.html.twig', [
            'form' => $form,
            'avatar_form' => $avatarForm,
            'email_enabled' => $mailerStatus->isEnabled(),
            'groups' => $groups->findByUser($user),
            'mark_counts' => $markCounts,
        ], $avatarForm->isSubmitted() && !$avatarForm->isValid() ? $this->statusFor($avatarForm) : $this->statusFor($form));
    }

    /**
     * Shares all of the user's marks with their groups, or makes them all
     * private: for when the default visibility was not what they wanted.
     */
    #[Route('/account/marks/visibility', name: 'app_account_marks_visibility', methods: ['POST'])]
    #[IsCsrfTokenValid('marks-visibility')]
    public function marksVisibility(Request $request, #[CurrentUser] User $user, TalkMarkRepository $marks, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        $visibility = Visibility::tryFrom($request->getPayload()->getString('visibility'));
        if (null === $visibility) {
            throw $this->createNotFoundException();
        }
        $changed = $marks->setVisibilityOfAll($user, $visibility, $clock->now());
        $this->addFlash('success', $translator->trans('account.flash.marks_visibility.'.$visibility->value, ['count' => $changed]));

        return $this->redirectToRoute('app_account', ['_fragment' => 'marks-visibility']);
    }

    #[Route('/account/avatar/delete', name: 'app_account_avatar_delete', methods: ['POST'])]
    #[IsCsrfTokenValid('avatar-delete')]
    public function deleteAvatar(#[CurrentUser] User $user, EntityManagerInterface $entityManager, UserAvatarRepository $avatars): Response
    {
        $avatar = $avatars->findOneByUser($user);
        if (null !== $avatar) {
            $entityManager->remove($avatar);
        }
        $user->setAvatarVersion(null);
        $entityManager->flush();
        $this->addFlash('success', 'account.flash.avatar_removed');

        return $this->redirectToRoute('app_account');
    }

    #[Route('/account/password', name: 'app_account_password', methods: ['GET', 'POST'])]
    public function password(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
    ): Response {
        $data = new ChangePasswordData();
        $form = $this->container->get('form.factory')->createNamed('password', ChangePasswordType::class, $data);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($passwordHasher->hashPassword($user, $data->newPassword));
            $entityManager->flush();
            // Keep the current session valid with the new password hash.
            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'account.flash.password_changed');

            return $this->redirectToRoute('app_account_password');
        }

        return $this->render('account/password.html.twig', ['form' => $form], $this->statusFor($form));
    }

    #[Route('/account/calendar', name: 'app_account_calendar_settings', methods: ['GET'])]
    public function calendar(): Response
    {
        return $this->render('account/calendar.html.twig', [
            'max_alarm' => FeedOptions::MAX_ALARM_MINUTES,
        ]);
    }

    #[Route('/account/notifications', name: 'app_account_notifications', methods: ['GET', 'POST'])]
    public function notifications(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        NotificationSettingsRepository $notificationSettings,
        MailerStatus $mailerStatus,
    ): Response {
        $settings = $notificationSettings->findForUser($user);
        $data = NotificationSettingsData::fromSettings($settings);
        $form = $this->container->get('form.factory')->createNamed('notifications', NotificationSettingsType::class, $data);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data->applyTo($settings);
            $entityManager->persist($settings);
            $entityManager->flush();
            $this->addFlash('success', 'account.flash.notifications_saved');

            return $this->redirectToRoute('app_account_notifications');
        }

        $emailEnabled = $mailerStatus->isEnabled();

        return $this->render('account/notifications.html.twig', [
            'form' => $form,
            'notification_settings' => $settings,
            'email_enabled' => $emailEnabled,
            'can_test_email' => $emailEnabled && $user->isEmailVerified() && [] !== $settings->getTypes(NotificationChannel::Email),
        ], $this->statusFor($form));
    }

    #[Route('/account/data', name: 'app_account_data', methods: ['GET'])]
    public function data(): Response
    {
        return $this->render('account/data.html.twig');
    }

    /**
     * Sends the link to confirm the e-mail address again.
     */
    #[Route('/account/verify-email', name: 'app_account_resend_verification', methods: ['POST'])]
    #[IsCsrfTokenValid('resend-verification')]
    public function resendVerification(
        #[CurrentUser] User $user,
        MailerStatus $mailerStatus,
        MessageBusInterface $bus,
        RateLimiterFactoryInterface $verificationEmailLimiter,
        TranslatorInterface $translator,
    ): Response {
        if (!$mailerStatus->isEnabled() || $user->isEmailVerified()) {
            return $this->redirectToRoute('app_account');
        }

        if ($verificationEmailLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted()) {
            $bus->dispatch(new SendVerificationEmail($user->getId()->toRfc4122()));
            $this->addFlash('success', $translator->trans('account.flash.verification_sent', ['email' => $user->getEmail()]));
        } else {
            $this->addFlash('danger', 'account.flash.verification_throttled');
        }

        return $this->redirectToRoute('app_account');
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

    /**
     * Sends a test message on a channel, with the saved settings.
     *
     * @param iterable<DeliveryChannel> $channels
     */
    #[Route('/account/notifications/test/{channel}', name: 'app_account_notification_test', methods: ['POST'])]
    #[IsCsrfTokenValid('notification-test')]
    public function testNotification(
        NotificationChannel $channel,
        #[CurrentUser] User $user,
        NotificationSettingsRepository $notificationSettings,
        #[AutowireIterator(DeliveryChannel::class)] iterable $channels,
        LoggerInterface $logger,
    ): Response {
        foreach ($channels as $candidate) {
            if ($candidate->channel() !== $channel) {
                continue;
            }

            try {
                $candidate->sendTest($notificationSettings->findForUser($user));
                $this->addFlash('success', 'account.flash.notification_test_sent.'.$channel->value);
            } catch (DeliveryFailedException $e) {
                $logger->notice('Test notification by {channel} failed: {error}', ['channel' => $channel->value, 'error' => $e->getMessage()]);
                $this->addFlash('danger', 'account.flash.notification_test_failed.'.$channel->value);
            }
        }

        return $this->redirectToRoute('app_account_notifications');
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function statusFor(FormInterface $form): Response
    {
        return new Response(status: $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
