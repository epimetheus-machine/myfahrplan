<?php

namespace App\Tests\Controller;

use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\User;
use App\Entity\Visibility;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImportControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    private const string SCHEDULE = '/conferences/excamp26';
    private const string IMPORT = '/conferences/excamp26/import';
    private const string OPENING = '5f3c1e2a-7b8d-4c9e-a0f1-000000000101';
    private const string RAILS = '5f3c1e2a-7b8d-4c9e-a0f1-000000000102';
    private const string SOLDERING = '5f3c1e2a-7b8d-4c9e-a0f1-000000000103';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        ScheduleServer::queueFixture('example.json');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $this->client->loginUser(self::createUser());
    }

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testImportHalfnarpLink(): void
    {
        $crawler = $this->client->request('GET', self::SCHEDULE);
        self::assertSelectorTextContains('.schedule-tabs [data-bs-toggle="menu"]', 'Tools');
        $this->client->click($crawler->filter('.schedule-tabs .menu')->selectLink('Import marks')->link());
        self::assertSelectorTextContains('h1', 'Import marks');

        // Rails is marked already, as maybe.
        $this->mark(self::RAILS, MarkLevel::Maybe);

        $crawler = $this->client->submitForm('Find talks', ['source' => 'https://events.ccc.de/congress/2026/hub/favorites/import/fahrplan/#halfnarp=v1&c=excamp26&ids=OPEN3X%2CRAIL7Q%2CSOLD9Z']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#import-result-heading', '3 talks found');
        self::assertSame(['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop'], $crawler->filter('.import-row .fw-medium')->each(static fn ($node): string => $node->text()));
        // Attending, unless marked already; the workshop will not be recorded.
        self::assertSame('attending', $crawler->filter('input[name="marks['.self::OPENING.']"][checked]')->attr('value'));
        self::assertSame('maybe', $crawler->filter('input[name="marks['.self::RAILS.']"][checked]')->attr('value'));
        self::assertSelectorTextContains('.import-row:nth-child(2)', 'Marked already: Maybe');
        self::assertNotNull($crawler->filter('input[name="marks['.self::SOLDERING.']"][value="watch_later"]')->attr('disabled'));
        // Not in a group: nothing to share with.
        self::assertSelectorNotExists('#import-shared');

        $form = $crawler->selectButton('Set marks')->form();
        self::choose($form, 'marks['.self::OPENING.']', '');
        self::choose($form, 'marks['.self::RAILS.']', 'attending');
        $this->client->submit($form);
        self::assertResponseRedirects(self::SCHEDULE.'?mark=marked');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', '2 talks marked.');

        self::assertSame([self::RAILS => MarkLevel::Attending, self::SOLDERING => MarkLevel::Attending], $this->marks());
    }

    public function testImportFileWithGuids(): void
    {
        $now = new \DateTimeImmutable();
        $group = new Group('Crew', $now);
        $conference = self::entityManager()->getRepository(Talk::class)->findOneBy(['guid' => self::OPENING])?->getConference();
        self::assertNotNull($conference);
        $group->addConference($conference);
        self::entityManager()->persist($group);
        self::entityManager()->persist(new GroupMembership($group, $this->user(), $now));
        self::entityManager()->flush();

        $file = tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($file, json_encode(['sessions' => [['id' => self::SOLDERING, 'title' => 'Soldering Workshop'], ['id' => '00000000-0000-4000-8000-000000000000']]]));

        $this->client->request('GET', self::IMPORT);
        $crawler = $this->client->submitForm('Find talks', ['file' => new UploadedFile($file, 'my-choices.json', 'application/json', test: true)]);
        self::assertSelectorTextContains('#import-result-heading', 'One talk found');
        self::assertSelectorTextContains('#import-result', 'One ID in it belongs to no talk of this conference.');
        // The file is not shown as text.
        self::assertSame('', $crawler->filter('#import-source')->text());

        $form = $crawler->selectButton('Set marks')->form();
        $shared = $form['shared'];
        self::assertInstanceOf(ChoiceFormField::class, $shared);
        $shared->tick();
        self::choose($form, 'marks['.self::SOLDERING.']', 'maybe');
        $this->client->submit($form);

        self::assertSame([self::SOLDERING => MarkLevel::Maybe], $this->marks());
        $mark = self::entityManager()->getRepository(TalkMark::class)->findOneBy([]);
        self::assertSame(Visibility::Groups, $mark?->getVisibility());
    }

    public function testNothingFound(): void
    {
        $this->client->request('GET', self::IMPORT);
        $this->client->submitForm('Find talks', ['source' => 'NOPE42, 11111111-2222-4333-8444-555555555555']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#import-result', 'No talks found');
        self::assertSelectorTextContains('#import-result', 'Nothing in it is a talk of this conference.');
        self::assertSelectorNotExists('button:contains("Set marks")');
    }

    public function testRejectsForgedRequests(): void
    {
        $this->client->request('POST', self::IMPORT.'/apply', ['_token' => 'invalid', 'marks' => [self::OPENING => 'attending']]);
        self::assertResponseStatusCodeSame(403);

        // Watch later stays off for talks that will not be recorded; invalid ids are ignored.
        $crawler = $this->client->request('GET', self::IMPORT);
        $token = (string) $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', self::IMPORT.'/apply', ['_token' => $token, 'marks' => [self::SOLDERING => 'watch_later', 'not-a-guid' => 'attending', self::OPENING => 'bogus']]);
        self::assertResponseRedirects();
        self::assertSame([], $this->marks());
    }

    private static function choose(Form $form, string $name, string $value): void
    {
        $field = $form[$name];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($value);
    }

    private function user(): User
    {
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);

        return $user;
    }

    private function mark(string $guid, MarkLevel $level): void
    {
        $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['guid' => $guid]);
        self::assertNotNull($talk);
        self::entityManager()->persist(new TalkMark($this->user(), $talk, $level, new \DateTimeImmutable()));
        self::entityManager()->flush();
    }

    /**
     * @return array<string, MarkLevel> by talk guid
     */
    private function marks(): array
    {
        self::entityManager()->clear();
        $marks = [];
        foreach (self::entityManager()->getRepository(TalkMark::class)->findBy([], ['createdAt' => 'ASC']) as $mark) {
            $marks[$mark->getTalk()->getGuid()->toRfc4122()] = $mark->getLevel();
        }
        ksort($marks);

        return $marks;
    }
}
