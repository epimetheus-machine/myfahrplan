<?php

namespace App\Schedule;

use App\Entity\Conference;
use App\Entity\Room;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Finds a conference's rooms on its c3nav map by name. The map may also know
 * rooms by their guid from the schedule, but often only some of them.
 */
final class C3navRoomLinker
{
    public function __construct(
        #[Autowire(service: 'app.c3nav_http_client')]
        private readonly HttpClientInterface $httpClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * If the map cannot be read, the rooms keep the locations found before.
     */
    public function link(Conference $conference): void
    {
        $c3navUrl = $conference->getC3navUrl();
        if (null === $c3navUrl) {
            return;
        }

        try {
            $locations = $this->httpClient->request('GET', $c3navUrl.'/api/v2/map/locations/', [
                'query' => ['searchable' => 'true'],
                'headers' => ['Accept' => 'application/json', 'X-API-Key' => 'anonymous'],
                'timeout' => 20,
                'max_duration' => 60,
            ])->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Reading the c3nav map of {conference} failed: {error}', ['conference' => $conference->getSlug(), 'error' => $e->getMessage()]);

            return;
        }
        if (!array_is_list($locations)) {
            $this->logger->warning('The c3nav map of {conference} did not answer with a list of locations.', ['conference' => $conference->getSlug()]);

            return;
        }

        $slugs = [];
        foreach ($locations as $location) {
            $title = \is_array($location) ? $location['title'] ?? null : null;
            $slug = \is_array($location) ? $location['effective_slug'] ?? null : null;
            // The characters c3nav allows in links to locations.
            if (\is_string($title) && \is_string($slug) && 1 === preg_match('/^[a-zA-Z0-9_.:-]{1,255}$/D', $slug)) {
                $slugs[self::normalize($title)][] = $slug;
            }
        }

        foreach ($this->entityManager->getRepository(Room::class)->findBy(['conference' => $conference]) as $room) {
            $found = $slugs[self::normalize($room->getName())] ?? [];
            // With several of the same name, it is unclear which one is meant.
            $room->setC3navSlug(1 === \count($found) ? $found[0] : null);
        }
        $this->entityManager->flush();
    }

    private static function normalize(string $name): string
    {
        return mb_strtolower(mb_trim($name));
    }
}
