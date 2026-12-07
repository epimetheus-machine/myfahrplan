<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Conference;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ConferenceControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testRegularUsersAreDenied(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $client->request('GET', '/admin/conferences');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAddConference(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', '/admin/conferences');
        self::assertSelectorTextContains('main', 'No conferences yet.');

        $client->clickLink('Add conference');
        ScheduleServer::queueFixture('example.json');
        $client->submitForm('Add and import', [
            'new_conference[scheduleUrl]' => 'https://schedule.example.org/schedule.json',
            'new_conference[refreshInterval]' => '360',
        ]);

        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'excamp26']);
        self::assertNotNull($conference);
        self::assertSame(360, $conference->getRefreshInterval());
        self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The conference has been added and its schedule imported.');
        self::assertSelectorTextContains('h2', 'Example Camp 2026');
        self::assertSelectorTextContains('.conference-facts', 'Europe/Berlin');
        self::assertSelectorTextContains('tbody', '3 new, 0 changed');

        $client->request('GET', '/admin/conferences');
        self::assertSelectorTextContains('tbody', 'Example Camp 2026');
        self::assertSelectorTextContains('tbody', '2026-08-14 – 2026-08-15');
    }

    public function testAddConferenceShowsImportErrors(): void
    {
        $client = $this->createAdminClient();
        ScheduleServer::queue(new MockResponse('Server error', ['http_code' => 500]));

        $client->request('GET', '/admin/conferences/new');
        $client->submitForm('Add and import', ['new_conference[scheduleUrl]' => 'https://schedule.example.org/schedule.json']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'The schedule could not be imported: The server answered with HTTP status 500.');
    }

    public function testAddConferenceValidatesInput(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/admin/conferences/new');
        $client->submitForm('Add and import', [
            'new_conference[scheduleUrl]' => 'ftp://schedule.example.org/schedule.json',
            'new_conference[slug]' => 'Not A Slug',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#new_conference_slug_error', 'Use only lowercase letters, digits and single hyphens.');
        self::assertSame([], ScheduleServer::requests());
    }

    public function testImportNow(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();
        ScheduleServer::queueFixture('example.xml', ['Opening Ceremony' => 'Grand Opening']);

        $client->request('GET', '/admin/conferences/'.$conference->getId());
        $client->submitForm('Import now');
        self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', '0 new, 1 changed, 0 cancelled and 0 reactivated talks');
    }

    public function testImportNowShowsErrors(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();
        ScheduleServer::queueContent('nope');

        $client->request('GET', '/admin/conferences/'.$conference->getId());
        $client->submitForm('Import now');
        $client->followRedirect();

        self::assertSelectorTextContains('.alert', 'The schedule could not be imported: The file is neither a schedule.xml nor a schedule.json.');
        self::assertSelectorTextContains('tbody', 'Failed');
    }

    public function testEditSettings(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();

        $client->request('GET', '/admin/conferences/'.$conference->getId());
        $client->submitForm('Save settings', [
            'conference[title]' => 'Example Camp',
            'conference[slug]' => 'camp-2026',
            'conference[refreshInterval]' => 'never',
            'conference[active]' => false,
        ]);
        self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The settings have been saved.');
        self::assertSelectorTextContains('h2', 'Example Camp');

        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'camp-2026']);
        self::assertNotNull($conference);
        self::assertNull($conference->getRefreshInterval());
        self::assertFalse($conference->isActive());
    }

    public function testSlugMustBeUnique(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();
        $this->createConference('other');

        $client->request('GET', '/admin/conferences/'.$conference->getId());
        $client->submitForm('Save settings', ['conference[slug]' => 'other']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'Another conference already uses this short name.');
    }

    private function createAdminClient(): KernelBrowser
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser(admin: true));

        return $client;
    }

    private function createConference(?string $slug = null): Conference
    {
        ScheduleServer::queueFixture('example.xml');

        return self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL.($slug ? '?'.$slug : ''), 60, slug: $slug);
    }
}
