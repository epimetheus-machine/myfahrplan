<?php

namespace App\Controller;

use App\Account\DataExporter;
use App\Calendar\FeedOptions;
use App\Entity\NotificationChannel;
use App\Entity\User;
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
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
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
    public function index(
        Request $request,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
        GroupRepository $groups,
        NotificationSettingsRepository $notificationSettings,
        MailerStatus $mailerStatus,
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

        $settings = $notificationSettings->findForUser($user);
        $settingsData = NotificationSettingsData::fromSettings($settings);
        $notificationForm = $this->container->get('form.factory')->createNamed('notifications', NotificationSettingsType::class, $settingsData);
        $notificationForm->handleRequest($request);
        if ($notificationForm->isSubmitted() && $notificationForm->isValid()) {
            $settingsData->applyTo($settings);
            $entityManager->persist($settings);
            $entityManager->flush();
            $this->addFlash('success', 'account.flash.notifications_saved');

            return $this->redirectToRoute('app_account', ['_fragment' => 'notifications']);
        }

        if ($profileForm->isSubmitted()) {
            // Do not show invalid profile changes in the navigation.
            $entityManager->refresh($user);
        }

        $emailEnabled = $mailerStatus->isEnabled();
        $invalid = false;
        foreach ([$profileForm, $passwordForm, $notificationForm] as $form) {
            $invalid = $invalid || ($form->isSubmitted() && !$form->isValid());
        }

        return $this->render('account/index.html.twig', [
            'profile_form' => $profileForm,
            'password_form' => $passwordForm,
            'notification_form' => $notificationForm,
            'notification_settings' => $settings,
            'email_enabled' => $emailEnabled,
            'can_test_email' => $emailEnabled && $user->isEmailVerified() && [] !== $settings->getTypes(NotificationChannel::Email),
            'max_alarm' => FeedOptions::MAX_ALARM_MINUTES,
            'groups' => $groups->findByUser($user),
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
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

        return $this->redirectToRoute('app_account', ['_fragment' => 'notifications']);
    }
}
