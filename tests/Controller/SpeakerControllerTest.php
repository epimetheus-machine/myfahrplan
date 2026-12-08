<?php

namespace App\Tests\Controller;

use App\Entity\ConferencePerson;
use App\Entity\SpeakerIdentity;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SpeakerControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    private const string RAILS = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000102';

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testLoginRequired(): void
    {
        $client = self::createClient();

        $client->request('GET', '/speakers');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testSpeakerPageListsTalksAcrossConferences(): void
    {
        $client = $this->setUpConferences(2);

        $crawler = $client->request('GET', self::RAILS);
        $crawler = $client->click($crawler->filter('.talk-detail header')->selectLink('Carol Example')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Carol Example');
        self::assertCount(2, $crawler->filter('main section'));
        self::assertSame(['Mapping the Rails', 'Soldering Workshop', 'Mapping the Rails', 'Soldering Workshop'], $crawler->filter('.speaker-talks li > a')->each(static fn ($node): string => $node->text()));
        self::assertStringContainsString('with Bob Builder', $crawler->filter('.speaker-talks li')->first()->text());
    }

    public function testFavoriteSpeaker(): void
    {
        $client = $this->setUpConferences(1);
        $carol = $this->identityUrl('Carol Example');

        $client->request('GET', $carol);
        $client->submitForm('Add to favorites');
        self::assertResponseRedirects($carol);
        $client->followRedirect();
        self::assertSelectorExists('.favorite-form button[aria-pressed="true"]');

        // The schedule highlights her talks and can filter by them.
        $crawler = $client->request('GET', '/conferences/excamp26');
        self::assertCount(2, $crawler->filter('.talk-row.has-favorite-speaker'));
        self::assertSelectorExists('.talk-row .person-link.is-favorite');
        $crawler = $client->request('GET', '/conferences/excamp26?mark=favorites');
        self::assertSame(['Mapping the Rails', 'Soldering Workshop'], $crawler->filter('.talk-title a')->each(static fn ($node): string => $node->text()));

        $client->request('GET', '/speakers');
        self::assertSelectorTextContains('#favorites', 'Carol Example');

        // Remove the favorite with htmx.
        $crawler = $client->request('GET', $carol);
        $form = $crawler->selectButton('Favorite')->form();
        $client->request('POST', $form->getUri(), $form->getPhpValues(), server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertStringStartsWith('<form class="favorite-form"', trim((string) $client->getResponse()->getContent()));
        self::assertStringContainsString('Add to favorites', (string) $client->getResponse()->getContent());

        $client->request('GET', '/speakers');
        self::assertSelectorTextContains('#favorites', 'You have no favorite speakers yet.');
    }

    public function testFavoriteRequiresCsrfToken(): void
    {
        $client = $this->setUpConferences(1);

        $client->request('POST', $this->identityUrl('Carol Example').'/favorite', ['_token' => 'invalid', 'favorite' => '1']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testSearch(): void
    {
        $client = $this->setUpConferences(1);

        $crawler = $client->request('GET', '/speakers?q=EXAMPLE');
        self::assertSame(['Alice Example', 'Carol Example'], $crawler->filter('#results li a')->each(static fn ($node): string => $node->text()));

        $client->request('GET', '/speakers?q=nobody');
        self::assertSelectorTextContains('#results', 'No speakers found.');
    }

    public function testAdminDecidesNameMatches(): void
    {
        $client = $this->setUpConferences(2, 'https://other.example.net/schedule.xml');

        $client->request('GET', '/admin/speakers');
        self::assertResponseStatusCodeSame(403);

        $client->loginUser(self::createUser('admin@example.org', 'Admin', admin: true));
        $crawler = $client->request('GET', '/admin/speakers');
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertStringContainsString('Bob Builder (Example Camp 2026)', $crawler->filter('tbody tr')->first()->text());

        $client->submit($crawler->filter('tbody tr')->first()->selectButton('Same speaker')->form());
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The speakers have been merged.');
        self::assertCount(1, $crawler->filter('tbody tr'));

        $client->submitForm('Different people');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The speakers stay separate.');
        self::assertSelectorTextContains('main', 'There are no name matches to check.');
    }

    private function setUpConferences(int $count, string $secondUrl = 'https://schedule.example.org/2027/schedule.xml'): KernelBrowser
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        foreach (array_slice([ScheduleServer::URL, $secondUrl], 0, $count) as $url) {
            ScheduleServer::queueFixture('example.xml');
            self::getContainer()->get(ScheduleImporter::class)->createConference($url, 60);
        }

        return $client;
    }

    private function identityUrl(string $name): string
    {
        $person = self::entityManager()->getRepository(ConferencePerson::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(SpeakerIdentity::class, $person?->getSpeakerIdentity());

        return '/speakers/'.$person->getSpeakerIdentity()->getId()->toRfc4122();
    }
}
