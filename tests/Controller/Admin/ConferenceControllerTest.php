<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\Room;
use App\Repository\GroupRepository;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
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

        self::assertSelectorTextContains('.alert', 'The schedule could not be imported: The file is neither a schedule.xml, a schedule.json nor an iCalendar file.');
        self::assertSelectorTextContains('tbody', 'Failed');
    }

    public function testAddConferenceForGroups(): void
    {
        $client = $this->createAdminClient();
        [$crew, $other] = $this->createGroups('Crew', 'Other');

        $crawler = $client->request('GET', '/admin/conferences/new');
        $form = $crawler->selectButton('Add and import')->form([
            'new_conference[scheduleUrl]' => 'https://schedule.example.org/schedule.json',
        ]);
        self::checkGroup($form, 'new_conference[groups]', $crew);
        ScheduleServer::queueFixture('example.json');
        $client->submit($form);
        self::assertResponseRedirects();

        $conference = self::entityManager()->getRepository(Conference::class)->findOneBy(['slug' => 'excamp26']);
        self::assertNotNull($conference);
        self::assertSame(['Crew'], $this->groupNamesOf($conference));
    }

    public function testEditGroups(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();
        [$crew, $other] = $this->createGroups('Crew', 'Other');
        $crew->addConference($conference);
        self::entityManager()->flush();

        $crawler = $client->request('GET', '/admin/conferences/'.$conference->getId());
        $form = $crawler->selectButton('Save settings')->form();
        self::checkGroup($form, 'conference[groups]', $crew, false);
        self::checkGroup($form, 'conference[groups]', $other);
        $client->submit($form);
        self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

        self::entityManager()->clear();
        $conference = self::entityManager()->find(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        self::assertSame(['Other'], $this->groupNamesOf($conference));
    }

    public function testEditMainStages(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();

        $crawler = $client->request('GET', '/admin/conferences/'.$conference->getId());
        $form = $crawler->selectButton('Save settings')->form();
        self::assertSame(['Hall A', 'Hall B'], $crawler->filter('#conference_mainStages label')->each(static fn ($node): string => $node->text()));
        $hallA = self::entityManager()->getRepository(Room::class)->findOneBy(['name' => 'Hall A']);
        self::assertNotNull($hallA);
        /** @var ChoiceFormField[] $fields */
        $fields = $form['conference[mainStages]'];
        foreach ($fields as $field) {
            if ($field->availableOptionValues() === [$hallA->getId()->toRfc4122()]) {
                $field->tick();
            }
        }
        $client->submit($form);
        self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

        // Kept across imports, which match rooms by name.
        ScheduleServer::queueFixture('example.xml', ['Opening Ceremony' => 'Grand Opening']);
        $client->request('GET', '/admin/conferences/'.$conference->getId());
        $client->submitForm('Import now');

        self::entityManager()->clear();
        $rooms = self::entityManager()->getRepository(Room::class)->findBy(['conference' => $conference->getId()], ['name' => 'ASC']);
        self::assertSame([true, false], array_map(static fn (Room $room): bool => $room->isMainStage(), $rooms));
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
            'conference[timeZone]' => 'Europe/Brussels',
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
        self::assertSame('Europe/Brussels', $conference->getTimeZone());
    }

    public function testEditC3navUrl(): void
    {
        $client = $this->createAdminClient();
        $conference = $this->createConference();

        foreach (['https://map.example.org/' => 'https://map.example.org', '' => null] as $input => $stored) {
            $client->request('GET', '/admin/conferences/'.$conference->getId());
            $client->submitForm('Save settings', ['conference[c3navUrl]' => $input]);
            self::assertResponseRedirects('/admin/conferences/'.$conference->getId());

            self::entityManager()->clear();
            self::assertSame($stored, self::entityManager()->find(Conference::class, $conference->getId())?->getC3navUrl());
        }

        foreach (['javascript:alert(1)', 'https://map.example.org/?lang=en'] as $invalid) {
            $client->request('GET', '/admin/conferences/'.$conference->getId());
            $client->submitForm('Save settings', ['conference[c3navUrl]' => $invalid]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorExists('#conference_c3navUrl_error');
        }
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

    /**
     * @return list<Group>
     */
    private function createGroups(string ...$names): array
    {
        $groups = [];
        foreach ($names as $name) {
            $groups[] = $group = new Group($name, new \DateTimeImmutable());
            self::entityManager()->persist($group);
        }
        self::entityManager()->flush();

        return $groups;
    }

    /**
     * @return list<string>
     */
    private function groupNamesOf(Conference $conference): array
    {
        return array_map(static fn (Group $group): string => $group->getName(), self::getContainer()->get(GroupRepository::class)->findByConference($conference));
    }

    private static function checkGroup(Form $form, string $field, Group $group, bool $checked = true): void
    {
        $checkboxes = $form[$field];
        self::assertIsArray($checkboxes);
        foreach ($checkboxes as $checkbox) {
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            if (\in_array($group->getId()->toRfc4122(), $checkbox->availableOptionValues(), true)) {
                $checked ? $checkbox->tick() : $checkbox->untick();

                return;
            }
        }
        self::fail('No checkbox for the group '.$group->getName());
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
