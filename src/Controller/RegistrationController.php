<?php

namespace App\Controller;

use App\Account\EmailAlreadyTakenException;
use App\Account\InvitationManager;
use App\Account\InvitationNotUsableException;
use App\Account\Registrar;
use App\Account\RegistrationMode;
use App\Entity\Invitation;
use App\Form\Model\RegistrationData;
use App\Form\RegistrationType;
use App\Mail\MailerStatus;
use App\Message\SendVerificationEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly Registrar $registrar,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly MailerStatus $mailerStatus,
        private readonly MessageBusInterface $bus,
        #[Autowire(param: 'app.registration_mode')]
        private readonly RegistrationMode $registrationMode,
    ) {
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if (!$this->registrationMode->allowsOpenRegistration()) {
            throw $this->createNotFoundException('Open registration is disabled.');
        }

        return $this->handleRegistration($request, null);
    }

    #[Route('/invite/{token}', name: 'app_invitation', requirements: ['token' => '[A-Za-z0-9_-]{20,100}'], methods: ['GET', 'POST'])]
    public function invitation(Request $request, string $token, InvitationManager $invitationManager): Response
    {
        $invitation = $this->registrationMode->allowsInvitations() ? $invitationManager->findUsable($token) : null;
        if (null === $invitation) {
            return $this->render('registration/invitation_invalid.html.twig', [], new Response(status: Response::HTTP_NOT_FOUND));
        }

        return $this->handleRegistration($request, $invitation);
    }

    private function handleRegistration(Request $request, ?Invitation $invitation): Response
    {
        if (null !== $this->getUser()) {
            return $this->render('registration/already_registered.html.twig');
        }

        $data = new RegistrationData();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $this->registrar->register($data, $invitation);
            } catch (EmailAlreadyTakenException) {
                $form->get('email')->addError(new FormError($this->translator->trans('registration.email_taken')));
            } catch (InvitationNotUsableException) {
                return $this->render('registration/invitation_invalid.html.twig', [], new Response(status: Response::HTTP_NOT_FOUND));
            }

            if (isset($user)) {
                $this->security->login($user, 'form_login', 'main');
                if ($this->mailerStatus->isEnabled()) {
                    $this->bus->dispatch(new SendVerificationEmail($user->getId()->toRfc4122()));
                    $this->addFlash('success', 'registration.flash.welcome_verify');
                } else {
                    $this->addFlash('success', 'registration.flash.welcome');
                }

                return $this->redirectToRoute('app_home');
            }
        }

        return $this->render('registration/register.html.twig', [
            'form' => $form,
            'invitation' => $invitation,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
