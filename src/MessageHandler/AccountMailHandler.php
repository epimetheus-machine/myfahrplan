<?php

namespace App\MessageHandler;

use App\Account\SignedLinks;
use App\Entity\User;
use App\Message\SendPasswordResetEmail;
use App\Message\SendVerificationEmail;
use App\Repository\UserRepository;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends the e-mails with verification and password reset links.
 */
final readonly class AccountMailHandler
{
    public function __construct(
        private UserRepository $users,
        private SignedLinks $links,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire('%env(MAILER_FROM)%')]
        private string $from,
    ) {
    }

    #[AsMessageHandler]
    public function sendVerification(SendVerificationEmail $message): void
    {
        $user = Uuid::isValid($message->userId) ? $this->users->find(Uuid::fromString($message->userId)) : null;
        if (null === $user || $user->isEmailVerified()) {
            return;
        }

        $this->send($user, 'email.verify.subject', 'email/verify_email.html.twig', [
            'url' => $this->links->verificationUrl($user),
            'valid_days' => intdiv(SignedLinks::VERIFICATION_LIFETIME, 86400),
        ]);
    }

    #[AsMessageHandler]
    public function sendPasswordReset(SendPasswordResetEmail $message): void
    {
        $user = $this->users->findOneByEmail($message->email);
        if (null === $user) {
            return;
        }

        $this->send($user, 'email.reset.subject', 'email/reset_password.html.twig', [
            'url' => $this->links->resetUrl($user),
            'valid_minutes' => intdiv(SignedLinks::RESET_LIFETIME, 60),
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(User $user, string $subject, string $template, array $context): void
    {
        // Transport errors make Messenger retry the message.
        $this->mailer->send((new TemplatedEmail())
            ->from(Address::create($this->from))
            ->to(new Address($user->getEmail(), $user->getDisplayName()))
            ->subject($this->translator->trans($subject))
            ->htmlTemplate($template)
            ->context($context + ['user' => $user]));
    }
}
