<?php

namespace App\Controller;

use App\Calendar\CalendarFeed;
use App\Calendar\FeedOptions;
use App\Calendar\PlanCalendarBuilder;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CalendarController extends AbstractController
{
    public function __construct(
        private readonly CalendarFeed $feed,
    ) {
    }

    /**
     * The user's plan as an iCalendar feed. The secret token is the only
     * authentication, so calendar apps can subscribe without logging in.
     */
    #[Route('/ical/{token}/plan.ics', name: 'app_calendar_feed', requirements: ['token' => '[A-Za-z0-9_-]{43}'], methods: ['GET', 'HEAD'])]
    public function feed(string $token, Request $request, PlanCalendarBuilder $builder): Response
    {
        $user = $this->feed->findUser($token);
        if (null === $user) {
            throw new NotFoundHttpException('Unknown calendar feed.');
        }

        $content = $builder->build($user, FeedOptions::fromQuery($request->query));

        $response = new Response($content, headers: [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="plan.ics"',
            'X-Robots-Tag' => 'noindex',
        ]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->setEtag(hash('xxh128', $content));
        $response->isNotModified($request);

        return $response;
    }

    #[Route('/account/calendar', name: 'app_account_calendar', methods: ['POST'])]
    #[IsGranted(User::ROLE_USER)]
    #[IsCsrfTokenValid('calendar')]
    public function rotate(#[CurrentUser] User $user): Response
    {
        $token = $this->feed->rotate($user);

        // The token is not stored, so this is the only time the URL can be shown.
        $this->addFlash('calendar_url', $this->generateUrl('app_calendar_feed', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));

        return $this->redirectToRoute('app_account', ['_fragment' => 'calendar']);
    }

    #[Route('/account/calendar/disable', name: 'app_account_calendar_disable', methods: ['POST'])]
    #[IsGranted(User::ROLE_USER)]
    #[IsCsrfTokenValid('calendar')]
    public function disable(#[CurrentUser] User $user): Response
    {
        $this->feed->disable($user);
        $this->addFlash('success', 'account.calendar.flash.disabled');

        return $this->redirectToRoute('app_account', ['_fragment' => 'calendar']);
    }
}
