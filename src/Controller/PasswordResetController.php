<?php

namespace App\Controller;

use App\Account\InvalidLinkException;
use App\Account\SignedLinks;
use App\Entity\User;
use App\Form\Model\PasswordResetRequestData;
use App\Form\Model\ResetPasswordData;
use App\Form\PasswordResetRequestType;
use App\Form\ResetPasswordType;
use App\Mail\MailerStatus;
use App\Message\SendPasswordResetEmail;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Forgot your password?": sends a signed link by e-mail, which leads to a
 * form for a new password. Only offered when the instance sends e-mails.
 */
final class PasswordResetController extends AbstractController
{
    /** The checked link, kept in the session so the signature leaves the address bar. */
    private const string SESSION_KEY = 'reset_password_link';

    public function __construct(
        private readonly MailerStatus $mailerStatus,
    ) {
    }

    #[Route('/reset-password', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        MessageBusInterface $bus,
        RateLimiterFactoryInterface $passwordResetIpLimiter,
        RateLimiterFactoryInterface $passwordResetEmailLimiter,
        TranslatorInterface $translator,
    ): Response {
        $this->denyUnlessEnabled();

        $data = new PasswordResetRequestData();
        $form = $this->createForm(PasswordResetRequestType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$passwordResetIpLimiter->create($request->getClientIp())->consume()->isAccepted()) {
                $form->addError(new FormError($translator->trans('reset_password.throttled')));

                return $this->render('security/reset_password_request.html.twig', ['form' => $form], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            // Over the limit for an address, nothing is sent, but the answer
            // is the same: it must not tell whether the account exists.
            $email = User::normalizeEmail($data->email);
            if ($passwordResetEmailLimiter->create(hash('sha256', $email))->consume()->isAccepted()) {
                $bus->dispatch(new SendPasswordResetEmail($email));
            }
            $this->addFlash('info', 'reset_password.sent');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/reset_password_request.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * The link from the e-mail: checked, remembered in the session, and
     * replaced by a URL without the signature.
     */
    #[Route('/reset-password/{id}', name: 'app_reset_password_link', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function link(
        Request $request,
        string $id,
        UserRepository $users,
        SignedLinks $links,
        #[MapQueryParameter] int $expires = 0,
        #[MapQueryParameter] string $signature = '',
    ): Response {
        $this->denyUnlessEnabled();

        $user = $users->find(Uuid::fromString($id));
        try {
            if (null === $user) {
                throw new InvalidLinkException('Unknown user.');
            }
            $links->checkReset($user, $expires, $signature);
        } catch (InvalidLinkException) {
            return $this->invalidLink();
        }

        $request->getSession()->set(self::SESSION_KEY, [$id, $expires, $signature]);

        return $this->redirectToRoute('app_reset_password_choose');
    }

    #[Route('/reset-password/new', name: 'app_reset_password_choose', methods: ['GET', 'POST'])]
    public function choose(
        Request $request,
        UserRepository $users,
        SignedLinks $links,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        Security $security,
    ): Response {
        $this->denyUnlessEnabled();

        $session = $request->getSession();
        $link = $session->get(self::SESSION_KEY);
        $user = null;
        if (\is_array($link) && 3 === \count($link) && \is_string($link[0]) && \is_int($link[1]) && \is_string($link[2])) {
            $user = $users->find(Uuid::fromString($link[0]));
        }
        try {
            if (null === $user) {
                throw new InvalidLinkException('No link in the session.');
            }
            // Checked again: the password may have been changed meanwhile.
            $links->checkReset($user, $link[1], $link[2]);
        } catch (InvalidLinkException) {
            $session->remove(self::SESSION_KEY);

            return $this->invalidLink();
        }

        $data = new ResetPasswordData();
        $form = $this->createForm(ResetPasswordType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($passwordHasher->hashPassword($user, $data->newPassword));
            // The link came by e-mail, so the address is the user's.
            $user->markEmailVerified($clock->now());
            $entityManager->flush();
            $session->remove(self::SESSION_KEY);

            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'reset_password.done');

            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/reset_password_choose.html.twig', [
            'form' => $form,
            'email' => $user->getEmail(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function invalidLink(): Response
    {
        return $this->render('security/reset_password_invalid.html.twig', [], new Response(status: Response::HTTP_NOT_FOUND));
    }

    private function denyUnlessEnabled(): void
    {
        if (!$this->mailerStatus->isEnabled()) {
            throw $this->createNotFoundException('This instance does not send e-mails.');
        }
    }
}
