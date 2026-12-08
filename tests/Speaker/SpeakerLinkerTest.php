<?php

namespace App\Tests\Speaker;

use App\Entity\Conference;
use App\Entity\ConferencePerson;
use App\Entity\ImportTrigger;
use App\Entity\SpeakerFavorite;
use App\Entity\SpeakerIdentity;
use App\Entity\SpeakerMatchSuggestion;
use App\Entity\SuggestionStatus;
use App\Schedule\ScheduleImporter;
use App\Speaker\SpeakerMerger;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpeakerLinkerTest extends KernelTestCase
{
    use AccountFactoryTrait;

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testNormalizeName(): void
    {
        self::assertSame('jurgen muller', SpeakerIdentity::normalizeName('  Jürgen   Müller '));
        self::assertSame('jane o neil', SpeakerIdentity::normalizeName("Jane O'Neil"));
    }

    public function testEveryPersonGetsAnIdentity(): void
    {
        $first = $this->importConference(ScheduleServer::URL);

        $persons = $this->persons($first);
        self::assertCount(3, $persons);
        foreach ($persons as $person) {
            self::assertNotNull($person->getSpeakerIdentity());
            self::assertSame($person->getName(), $person->getSpeakerIdentity()->getName());
        }
        self::assertSame(0, self::entityManager()->getRepository(SpeakerMatchSuggestion::class)->count([]));
    }

    public function testSameGuidOrSameIdOnTheSameServerLinksAutomatically(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $second = $this->importConference('https://schedule.example.org/2027/schedule.xml');

        foreach (['Alice Example', 'Bob Builder', 'Carol Example'] as $name) {
            self::assertTrue($this->identity($first, $name)->getId()->equals($this->identity($second, $name)->getId()), $name);
        }
        self::assertSame(3, self::entityManager()->getRepository(SpeakerIdentity::class)->count([]));
        self::assertSame(0, self::entityManager()->getRepository(SpeakerMatchSuggestion::class)->count([]));
    }

    public function testSameIdOnAnotherServerIsOnlySuggested(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $second = $this->importConference('https://other.example.net/schedule.xml');

        // Alice has a guid: linked. Bob and Carol only have server-local IDs.
        self::assertTrue($this->identity($first, 'Alice Example')->getId()->equals($this->identity($second, 'Alice Example')->getId()));
        self::assertFalse($this->identity($first, 'Bob Builder')->getId()->equals($this->identity($second, 'Bob Builder')->getId()));

        $suggestions = self::entityManager()->getRepository(SpeakerMatchSuggestion::class)->findBy([], ['createdAt' => 'ASC']);
        self::assertCount(2, $suggestions);
        foreach ($suggestions as $suggestion) {
            self::assertSame(SuggestionStatus::Pending, $suggestion->getStatus());
            self::assertSame('other.example.net', parse_url($suggestion->getConferencePerson()->getConference()->getScheduleUrl(), \PHP_URL_HOST));
            self::assertTrue($suggestion->getSpeakerIdentity()->getId()->equals($this->identity($first, $suggestion->getConferencePerson()->getName())->getId()));
        }

        // Importing again does not repeat suggestions.
        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->import($second, ImportTrigger::Manual, force: true);
        self::assertSame(2, self::entityManager()->getRepository(SpeakerMatchSuggestion::class)->count([]));
    }

    public function testAcceptMergesIdentitiesAndFavorites(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $second = $this->importConference('https://other.example.net/schedule.xml');
        $ada = self::createUser();
        $grace = self::createUser('grace@example.org', 'Grace');
        $old = $this->identity($first, 'Bob Builder');
        $new = $this->identity($second, 'Bob Builder');

        $entityManager = self::entityManager();
        $entityManager->persist(new SpeakerFavorite($ada, $old, new \DateTimeImmutable()));
        $entityManager->persist(new SpeakerFavorite($ada, $new, new \DateTimeImmutable()));
        $entityManager->persist(new SpeakerFavorite($grace, $new, new \DateTimeImmutable()));
        $entityManager->flush();

        $suggestion = $entityManager->getRepository(SpeakerMatchSuggestion::class)->findOneBy(['speakerIdentity' => $old]);
        self::assertNotNull($suggestion);
        self::getContainer()->get(SpeakerMerger::class)->accept($suggestion);
        $entityManager->clear();

        self::assertNull($entityManager->find(SpeakerIdentity::class, $new->getId()));
        self::assertTrue($this->identity($second, 'Bob Builder')->getId()->equals($old->getId()));
        $favorites = $entityManager->getRepository(SpeakerFavorite::class)->findBy(['speakerIdentity' => $old->getId()]);
        self::assertCount(2, $favorites, 'Ada keeps one favorite, Grace\'s moves over.');
        self::assertSame(SuggestionStatus::Accepted, $entityManager->find(SpeakerMatchSuggestion::class, $suggestion->getId())?->getStatus());
        self::assertSame(1, $entityManager->getRepository(SpeakerMatchSuggestion::class)->count(['status' => SuggestionStatus::Pending]));
    }

    public function testRejectKeepsIdentitiesApart(): void
    {
        $first = $this->importConference(ScheduleServer::URL);
        $second = $this->importConference('https://other.example.net/schedule.xml');
        $entityManager = self::entityManager();
        $suggestion = $entityManager->getRepository(SpeakerMatchSuggestion::class)->findOneBy(['speakerIdentity' => $this->identity($first, 'Carol Example')]);
        self::assertNotNull($suggestion);

        self::getContainer()->get(SpeakerMerger::class)->reject($suggestion);

        self::assertSame(SuggestionStatus::Rejected, $suggestion->getStatus());
        self::assertFalse($this->identity($first, 'Carol Example')->getId()->equals($this->identity($second, 'Carol Example')->getId()));
    }

    public function testUnlinkedPersonsAreLinkedLater(): void
    {
        $conference = $this->importConference(ScheduleServer::URL);
        $entityManager = self::entityManager();
        $entityManager->getConnection()->executeStatement('UPDATE conference_person SET speaker_identity_id = NULL');
        $entityManager->getConnection()->executeStatement('DELETE FROM speaker_identity');
        $entityManager->clear();

        $application = new Application(self::$kernel ?? self::bootKernel());
        $tester = new CommandTester($application->find('app:speakers:link'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Linked 3 persons.', $tester->getDisplay());

        // An unchanged import also links (here: nothing left to do).
        $conference = $entityManager->find(Conference::class, $conference->getId());
        self::assertNotNull($conference);
        ScheduleServer::queue(new MockResponse('', ['http_code' => 304]));
        self::getContainer()->get(ScheduleImporter::class)->import($conference, ImportTrigger::Manual);
        self::assertSame(3, $entityManager->getRepository(SpeakerIdentity::class)->count([]));
    }

    private function importConference(string $url): Conference
    {
        ScheduleServer::queueFixture('example.xml');

        return self::getContainer()->get(ScheduleImporter::class)->createConference($url, 60);
    }

    /**
     * @return list<ConferencePerson>
     */
    private function persons(Conference $conference): array
    {
        return self::entityManager()->getRepository(ConferencePerson::class)->findBy(['conference' => $conference->getId()], ['name' => 'ASC']);
    }

    private function identity(Conference $conference, string $name): SpeakerIdentity
    {
        $person = self::entityManager()->getRepository(ConferencePerson::class)->findOneBy(['conference' => $conference->getId(), 'name' => $name]);
        self::assertNotNull($person?->getSpeakerIdentity(), $name);

        return $person->getSpeakerIdentity();
    }
}
