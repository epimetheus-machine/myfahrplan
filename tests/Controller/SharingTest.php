<?php

namespace App\Tests\Controller;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\User;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Sharing marks and notes with the members of one's groups.
 */
final class SharingTest extends WebTestCase
{
    use AccountFactoryTrait;

    private const string SCHEDULE = '/conferences/excamp26';
    private const string OPENING = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000101';
    private const string RAILS = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000102';
    private const string SOLDERING = '/conferences/excamp26/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000103';

    private KernelBrowser $client;
    private User $ada;
    private User $grace;
    private User $bob;
    private Conference $conference;
    private Group $crew;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->ada = self::createUser('ada@example.org', 'Ada');
        $this->grace = self::createUser('grace@example.org', 'Grace');
        $this->bob = self::createUser('bob@example.org', 'Bob');

        ScheduleServer::queueFixture('example.xml');
        $this->conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);

        // Ada and Grace share a group for the conference; Bob is in a group of his own.
        $now = new \DateTimeImmutable();
        $this->crew = new Group('Crew', $now);
        $this->crew->addConference($this->conference);
        $solo = new Group('Solo', $now);
        $solo->addConference($this->conference);
        $crew = $this->crew;
        $entityManager = self::entityManager();
        $entityManager->persist($crew);
        $entityManager->persist($solo);
        $entityManager->persist(new GroupMembership($crew, $this->ada, $now));
        $entityManager->persist(new GroupMembership($crew, $this->grace, $now));
        $entityManager->persist(new GroupMembership($solo, $this->bob, $now));
        $entityManager->flush();
    }

    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testMarksArePrivateUntilShared(): void
    {
        $this->actAs($this->ada);
        $crawler = $this->client->request('GET', self::OPENING);
        $this->client->submit($crawler->filter('.mark-form button[value="attending"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.mark-visibility', 'Only you see this mark');

        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('#groups', 'No one from your groups has shared a mark on this talk yet.');
        $this->client->request('GET', self::SCHEDULE);
        self::assertSelectorNotExists('.group-marks');

        $this->actAs($this->ada);
        $this->client->request('GET', self::OPENING);
        $this->client->submitForm('Only you see this mark · Share');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.mark-visibility', 'Shared with your groups');

        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('#groups li', 'Ada – Attending');
        self::assertSelectorTextSame('#groups li .avatar-sm:has(> .avatar-status.marked-attending)', 'A');

        $crawler = $this->client->request('GET', self::SCHEDULE);
        $row = $crawler->filter('.talk-row')->first();
        self::assertSame('Ada (Attending)', $row->filter('.group-marks')->attr('title'));
        self::assertStringContainsString('1 person from your groups marked this talk', $row->filter('.group-marks')->text());
        // Ada's avatar, without an image the first letter, with a dot in the color of the mark.
        self::assertSame('A', $row->filter('.group-marks .avatar-stack-xs .avatar:has(> .avatar-status.marked-attending)')->text());

        $crawler = $this->client->request('GET', self::SCHEDULE.'?view=timeline');
        self::assertSame('Ada (Attending)', $crawler->filter('.timeline-item .group-marks')->attr('title'));
        self::assertCount(1, $crawler->filter('.timeline-item .group-marks .avatar-stack-2xs .avatar-status.marked-attending'));

        $crawler = $this->client->request('GET', self::SCHEDULE.'?mark=groups');
        self::assertSame(['Opening Ceremony'], $crawler->filter('.talk-title a')->each(static fn ($node): string => $node->text()));

        // The Group tab shows what the group marked, Grace's own private marks included.
        $crawler = $this->client->request('GET', self::RAILS);
        $this->client->submit($crawler->filter('.mark-form button[value="maybe"]')->form());
        $crawler = $this->client->request('GET', self::SCHEDULE.'?day=all');
        $this->client->click($crawler->filter('.day-tabs')->selectLink('Group')->link());
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Group');
        self::assertSelectorNotExists('details.schedule-filter[open]');
        self::assertSame(['Opening Ceremony', 'Mapping the Rails'], $this->client->getCrawler()->filter('.talk-title a')->each(static fn ($node): string => $node->text()));

        // Bob is in a group, but not with Ada.
        $this->actAs($this->bob);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextNotContains('#groups', 'Ada');
    }

    public function testFilterByGroupMember(): void
    {
        $linus = self::createUser('linus@example.org', 'Linus');
        $crew = self::entityManager()->find(Group::class, $this->crew->getId());
        self::assertNotNull($crew);
        self::entityManager()->persist(new GroupMembership($crew, $linus, new \DateTimeImmutable()));
        self::entityManager()->flush();
        // Ada and Linus share a mark each; Grace has one of her own and one on Ada's talk.
        foreach ([[$this->ada, self::OPENING, 'groups'], [$linus, self::RAILS, 'groups'], [$this->grace, self::OPENING, 'private'], [$this->grace, self::SOLDERING, 'private']] as [$user, $talk, $visibility]) {
            $this->actAs($user);
            $this->setDefaultVisibility($visibility);
            $this->client->submit($this->client->request('GET', $talk)->filter('.mark-form button[value="maybe"]')->form());
        }

        $this->actAs($this->grace);
        // On the Group tab, all or a single member.
        $crawler = $this->client->request('GET', self::SCHEDULE.'?group=all');
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Group');
        self::assertSame(['All', 'Ada', 'Linus'], $crawler->filter('#filter-group option')->each(static fn ($node): string => $node->text()));
        $this->assertTitles(['Opening Ceremony', 'Mapping the Rails', 'Soldering Workshop']);
        $this->client->submit($crawler->selectButton('Filter')->form(), ['group' => $linus->getId()->toRfc4122()]);
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Group');
        self::assertSelectorTextSame('#filter-group option[selected]', 'Linus');
        // The badge says whose marks these are, without opening the filter.
        self::assertSelectorNotExists('details.schedule-filter[open]');
        self::assertSelectorTextSame('.schedule-filter summary .badge', 'Linus');
        $this->assertTitles(['Mapping the Rails']);

        // Also from the menu next to Group: in the tabs, and in the bar for small screens at the time chosen.
        $crawler = $this->client->request('GET', self::SCHEDULE.'?day=2026-08-14&mark=marked');
        self::assertSame(['All members', 'A Ada', 'L Linus'], $crawler->filter('.whose-bar .group-menu a')->each(static fn ($node): string => $node->text()));
        $this->client->click($crawler->filter('.day-tabs .group-menu a')->eq(1)->link());
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Group');
        $this->assertTitles(['Opening Ceremony']);
        $crawler = $this->client->click($crawler->filter('.whose-bar .group-menu a')->eq(2)->link());
        self::assertSelectorTextSame('.time-tabs .active', 'Fri, 14 Aug');
        self::assertSelectorTextContains('.whose-bar .group-menu .active', 'Linus');
        $this->assertTitles(['Mapping the Rails']);
        // Group itself is all of them.
        $this->client->click($crawler->filter('.whose-bar .is-active > a')->link());
        self::assertSelectorTextSame('.whose-bar .group-menu .active', 'All members');

        // On other tabs also not at all, and with the own marks: what both marked.
        $crawler = $this->client->request('GET', self::SCHEDULE.'?mark=marked');
        self::assertSame(['All', 'Marked by your groups', 'Ada', 'Linus'], $crawler->filter('#filter-group option')->each(static fn ($node): string => $node->text()));
        $this->client->submit($crawler->selectButton('Filter')->form(), ['group' => 'all']);
        self::assertSelectorTextSame('.day-tabs .nav-link.active', 'Mine');
        $this->assertTitles(['Opening Ceremony']);
        $this->client->request('GET', self::SCHEDULE.'?mark=unmarked&group=all');
        $this->assertTitles(['Mapping the Rails']);

        // Whoever is not in the user's groups shows nothing.
        $this->client->request('GET', self::SCHEDULE.'?group='.$this->bob->getId()->toRfc4122());
        $this->assertTitles([]);
    }

    public function testOwnAvatarBesideTheGroupStack(): void
    {
        $this->actAs($this->ada);
        $this->setDefaultVisibility('groups');
        $crawler = $this->client->request('GET', self::OPENING);
        $this->client->submit($crawler->filter('.mark-form button[value="attending"]')->form());

        // Grace's own mark stands apart from the stack and is not counted there.
        $this->actAs($this->grace);
        $crawler = $this->client->request('GET', self::OPENING);
        $this->client->submit($crawler->filter('.mark-form button[value="maybe"]')->form());
        $crawler = $this->client->request('GET', self::SCHEDULE);
        $avatars = $crawler->filter('.talk-row')->first()->filter('.mark-avatars');
        self::assertSame('Ada (Attending)', $avatars->filter('.group-marks')->attr('title'));
        self::assertSame('G', $avatars->filter('.group-marks + .own-mark[title="You"] > .avatar:has(> .marked-own)')->text());

        $crawler = $this->client->request('GET', self::SCHEDULE.'?view=timeline');
        self::assertSame('G', $crawler->filter('.timeline-item .group-marks + .own-mark > .avatar:has(> .marked-maybe)')->text());
        // Only on the talks Grace marked.
        self::assertCount(1, $crawler->filter('.timeline-item .own-mark'));
    }

    public function testNoOwnAvatarWithoutAGroup(): void
    {
        $this->actAs(self::createUser('eve@example.org', 'Eve'));
        $crawler = $this->client->request('GET', self::OPENING);
        $this->client->submit($crawler->filter('.mark-form button[value="attending"]')->form());

        $this->client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('.mark-form[data-mark="attending"]');
        self::assertSelectorNotExists('.own-mark');
        $this->client->request('GET', self::SCHEDULE.'?view=timeline');
        self::assertSelectorExists('.timeline-item.mark-attending');
        self::assertSelectorNotExists('.own-mark');
    }

    public function testMakeMarkPrivateAgainWithHtmx(): void
    {
        $this->actAs($this->ada);
        $this->setDefaultVisibility('groups');
        $crawler = $this->client->request('GET', self::OPENING);
        $this->client->submit($crawler->filter('.mark-form button[value="maybe"]')->form());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.mark-visibility', 'Shared with your groups');

        $form = $crawler->filter('.mark-visibility')->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), server: ['HTTP_HX_REQUEST' => 'true']);
        self::assertStringContainsString('Only you see this mark', (string) $this->client->getResponse()->getContent());

        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('#groups li');
    }

    public function testDefaultVisibility(): void
    {
        $this->actAs($this->ada);
        $this->setDefaultVisibility('groups');

        $crawler = $this->client->request('GET', self::SCHEDULE);
        $this->client->submit($crawler->filter('.talk-row button[value="watch_later"]')->first()->form());

        $crawler = $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.mark-visibility', 'Shared with your groups');
        self::assertSame('checked', $crawler->filter('#talk_comment_shared')->attr('checked'));
    }

    public function testChooseTheVisibilityBeforeMarking(): void
    {
        $this->actAs($this->ada);
        $this->setDefaultVisibility('groups');

        // Before marking, the checkbox shows the default, in the list and on the talk page.
        $crawler = $this->client->request('GET', self::SCHEDULE);
        $checkbox = $crawler->filter('.talk-row .mark-form input[type="checkbox"][name="shared"]')->first();
        self::assertNotNull($checkbox->attr('checked'));
        $crawler = $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.mark-visibility', 'Your groups will see your mark');

        // Unticked, the new mark is private, whatever the default.
        $form = $crawler->filter('.mark-form button[value="attending"]')->form();
        $shared = $form['shared'];
        self::assertInstanceOf(ChoiceFormField::class, $shared);
        $shared->untick();
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.mark-visibility', 'Only you see this mark');
        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('#groups li');

        // In the list, a marked talk has the button that changes it right away.
        $this->actAs($this->ada);
        $crawler = $this->client->request('GET', self::SCHEDULE);
        $row = $crawler->filter('.talk-row')->first();
        self::assertSame('Only you see this mark · Share', $row->filter('button.mark-visibility')->attr('title'));
        $this->client->submit($row->filter('button.mark-visibility')->form());
        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('#groups li', 'Ada – Attending');
    }

    public function testSharedNotes(): void
    {
        $this->actAs($this->ada);
        $this->client->request('GET', self::OPENING);
        $this->client->submitForm('Add note', ['talk_comment[body]' => 'Front row!', 'talk_comment[shared]' => true]);
        $this->client->followRedirect();
        $this->client->submitForm('Add note', ['talk_comment[body]' => 'Only for me']);
        $crawler = $this->client->followRedirect();
        $sharedEditUrl = (string) $crawler->filter('#comments .card')->first()->selectLink('Edit')->link()->getUri();
        self::assertSelectorTextContains('#comments .card', 'Shared with your groups');

        $this->actAs($this->grace);
        $crawler = $this->client->request('GET', self::OPENING);
        self::assertCount(1, $crawler->filter('#comments .card'));
        self::assertSelectorTextContains('#comments .is-shared-comment', 'Ada');
        self::assertSelectorTextContains('#comments .is-shared-comment', 'Front row!');
        self::assertSelectorNotExists('#comments .card a');
        self::assertSelectorNotExists('#comments .card form');

        $this->client->request('GET', $sharedEditUrl);
        self::assertResponseStatusCodeSame(404);

        $this->actAs($this->bob);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('#comments .card');

        // Ada makes the note private again.
        $this->actAs($this->ada);
        $this->client->request('GET', $sharedEditUrl);
        $this->client->submitForm('Save note', ['talk_comment[shared]' => false]);
        $this->client->followRedirect();
        self::assertSelectorTextNotContains('#comments', 'edited');

        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('#comments .card');
    }

    public function testUsersWithoutGroupCannotShare(): void
    {
        $loner = self::createUser('loner@example.org', 'Loner');
        $this->actAs($loner);

        $crawler = $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('#groups');
        self::assertSelectorNotExists('#talk_comment_shared');
        self::assertSelectorTextContains('#comments', 'Only you can see your notes.');
        $this->client->submit($crawler->filter('.mark-form button[value="attending"]')->form());
        $crawler = $this->client->followRedirect();
        self::assertSelectorNotExists('.mark-visibility');

        $form = $crawler->filter('.mark-form');
        $this->client->request('POST', (string) $form->attr('action'), ['_token' => $form->filter('input[name="_token"]')->attr('value'), 'visibility' => 'groups']);
        // Nor can a new mark be shared through the form's checkbox.
        $this->client->request('POST', (string) $form->attr('action'), ['_token' => $form->filter('input[name="_token"]')->attr('value'), 'level' => 'none']);
        $this->client->request('POST', (string) $form->attr('action'), ['_token' => $form->filter('input[name="_token"]')->attr('value'), 'level' => 'maybe', 'choose_visibility' => '1', 'shared' => '1']);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorNotExists('.mark-visibility');

        $this->client->request('GET', '/account');
        self::assertSelectorTextContains('#your-groups', 'You are not in a group yet.');
    }

    public function testSharingIsPerConference(): void
    {
        // The same schedule as a second conference, which the group is not for.
        ScheduleServer::queueFixture('example.xml');
        $other = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $otherTalk = '/conferences/'.$other->getSlug().'/talks/5f3c1e2a-7b8d-4c9e-a0f1-000000000101';

        $this->actAs($this->ada);
        $this->setDefaultVisibility('groups');
        foreach ([self::OPENING, $otherTalk] as $talk) {
            $crawler = $this->client->request('GET', $talk);
            $this->client->submit($crawler->filter('.mark-form button[value="attending"]')->form());
        }

        // Shared at both, but only the first conference has an audience.
        $this->client->request('GET', $otherTalk);
        self::assertSelectorTextContains('.mark-visibility', 'Shared, but none of your groups is for this conference');
        self::assertSelectorNotExists('#groups');
        self::assertSelectorNotExists('#talk_comment_shared');
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('.mark-visibility', 'Shared with your groups');

        $this->actAs($this->grace);
        $this->client->request('GET', self::OPENING);
        self::assertSelectorTextContains('#groups', 'Ada');
        $this->client->request('GET', $otherTalk);
        self::assertSelectorNotExists('#groups');
        $this->client->request('GET', self::SCHEDULE);
        self::assertSelectorExists('#filter-group');
        $this->client->request('GET', '/conferences/'.$other->getSlug());
        self::assertSelectorNotExists('#filter-group');

        // Once the group is for the other conference too, Grace sees the mark there.
        $crew = self::entityManager()->find(Group::class, $this->crew->getId());
        $other = self::entityManager()->find(Conference::class, $other->getId());
        self::assertNotNull($crew);
        self::assertNotNull($other);
        $crew->addConference($other);
        self::entityManager()->flush();
        $this->client->request('GET', $otherTalk);
        self::assertSelectorTextContains('#groups', 'Ada');
    }

    /**
     * @param list<string> $titles
     */
    private function assertTitles(array $titles): void
    {
        self::assertSame($titles, $this->client->getCrawler()->filter('.talk-title a')->each(static fn ($node): string => $node->text()));
    }

    private function actAs(User $user): void
    {
        $this->client->loginUser($user);
    }

    private function setDefaultVisibility(string $visibility): void
    {
        $this->client->request('GET', '/account');
        $this->client->submitForm('Save profile', ['profile[defaultVisibility]' => $visibility]);
        self::assertResponseRedirects('/account');
    }
}
