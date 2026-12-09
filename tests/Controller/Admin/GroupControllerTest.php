<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Conference;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class GroupControllerTest extends WebTestCase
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

        $client->request('GET', '/admin/groups');
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreateGroupAndManageMembers(): void
    {
        $client = $this->createAdminClient();
        $grace = self::createUser('grace@example.org', 'Grace');

        $crawler = $client->request('GET', '/admin/groups');
        self::assertSelectorTextContains('main', 'No groups yet.');
        self::assertSelectorExists('nav a[href="/admin/groups"][aria-current="page"]');

        $client->submitForm('Create group', ['group[name]' => '  Hackers  ', 'group[description]' => 'The usual crowd']);
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The group has been created.');
        self::assertSelectorTextContains('h2', 'Hackers');
        self::assertSelectorTextContains('#members', 'This group has no members yet.');

        $client->submitForm('Add', ['user' => $grace->getId()->toRfc4122()]);
        $client->followRedirect();
        self::assertSelectorTextContains('.member-list', 'Grace');
        // Members are not offered again.
        self::assertSelectorNotExists('#member-user option[value="'.$grace->getId()->toRfc4122().'"]');

        $client->request('GET', '/admin/groups');
        self::assertSelectorTextContains('tbody tr', 'Hackers');
        self::assertSelectorTextContains('tbody tr', '1');

        $client->request('GET', '/admin/users');
        self::assertSelectorTextContains('tbody', 'Hackers');

        $client->request('GET', $this->groupUrl('Hackers'));
        $client->submitForm('Remove');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The member has been removed.');
        self::assertSame(0, self::entityManager()->getRepository(GroupMembership::class)->count([]));
    }

    public function testChooseConferences(): void
    {
        $client = $this->createAdminClient();
        ScheduleServer::queueFixture('example.xml');
        $conference = self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $grace = self::createUser('grace@example.org', 'Grace');
        $this->createGroup($client, 'Hackers');

        // Nothing is chosen by default.
        $crawler = $client->request('GET', $this->groupUrl('Hackers'));
        self::assertCount(0, $crawler->filter('input[name="group[conferences][]"]:checked'));
        $form = $crawler->selectButton('Save group')->form();
        $checkbox = $form['group[conferences]'];
        self::assertIsArray($checkbox);
        self::assertInstanceOf(ChoiceFormField::class, $checkbox[0]);
        $checkbox[0]->tick();
        $client->submit($form);
        self::assertResponseRedirects($this->groupUrl('Hackers'));

        $group = self::entityManager()->getRepository(Group::class)->findOneBy(['name' => 'Hackers']);
        self::assertNotNull($group);
        // Compared by id: the conference was loaded before the request.
        self::assertSame([$conference->getId()->toRfc4122()], array_map(static fn (Conference $c): string => $c->getId()->toRfc4122(), $group->getConferences()->toArray()));

        $client->request('GET', '/admin/groups');
        self::assertSelectorTextContains('tbody tr', 'Example Camp 2026');

        // New members learn which conferences the group is for.
        $client->request('GET', $this->groupUrl('Hackers'));
        $client->submitForm('Add', ['user' => $grace->getId()->toRfc4122()]);
        $client->loginUser($grace);
        $client->request('GET', '/notifications');
        self::assertSelectorTextContains('main', 'You were added to the group "Hackers".');
        self::assertSelectorTextContains('main', 'You share marks and notes with its members at: Example Camp 2026');
        $client->request('GET', '/account');
        self::assertSelectorTextContains('#your-groups', 'Hackers: Example Camp 2026');
    }

    public function testAddingAMemberTwiceKeepsOneMembership(): void
    {
        $client = $this->createAdminClient();
        $grace = self::createUser('grace@example.org', 'Grace');
        $this->createGroup($client, 'Hackers');
        $crawler = $client->request('GET', $this->groupUrl('Hackers'));
        $form = $crawler->selectButton('Add')->form(['user' => $grace->getId()->toRfc4122()]);

        $client->submit($form);
        $client->submit($form);

        self::assertSame(1, self::entityManager()->getRepository(GroupMembership::class)->count([]));
    }

    public function testGroupNamesAreUnique(): void
    {
        $client = $this->createAdminClient();
        $this->createGroup($client, 'Hackers');

        $client->request('GET', '/admin/groups');
        $client->submitForm('Create group', ['group[name]' => 'Hackers']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Another group already has this name.');

        $client->submitForm('Create group', ['group[name]' => '']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testRenameAndDeleteGroup(): void
    {
        $client = $this->createAdminClient();
        $this->createGroup($client, 'Hackers');

        $client->request('GET', $this->groupUrl('Hackers'));
        $client->submitForm('Save group', ['group[name]' => 'Makers']);
        $client->followRedirect();
        self::assertSelectorTextContains('h2', 'Makers');

        $client->submitForm('Delete "Makers"');
        self::assertResponseRedirects('/admin/groups');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The group has been deleted.');
        self::assertSame(0, self::entityManager()->getRepository(Group::class)->count([]));
    }

    public function testDeleteRequiresCsrfToken(): void
    {
        $client = $this->createAdminClient();
        $this->createGroup($client, 'Hackers');

        $client->request('POST', $this->groupUrl('Hackers').'/delete', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testInvitedUsersJoinTheInvitationsGroups(): void
    {
        $client = $this->createAdminClient();
        $this->createGroup($client, 'Hackers');
        $this->createGroup($client, 'Makers');

        $crawler = $client->request('GET', '/admin/invitations');
        $form = $crawler->selectButton('Create invitation link')->form();
        $groups = $form['invitation[groups]'];
        self::assertIsArray($groups);
        $makers = $groups[1];
        self::assertInstanceOf(ChoiceFormField::class, $makers);
        $makers->tick();
        $client->submit($form);
        $crawler = $client->followRedirect();
        $url = (string) $crawler->filter('input[readonly]')->attr('value');
        self::assertSelectorTextContains('tbody tr', 'Makers');

        $client->getCookieJar()->clear();
        $client->request('GET', $url);
        $client->submitForm('Create account', [
            'registration[email]' => 'grace@example.org',
            'registration[displayName]' => 'Grace',
            'registration[plainPassword][first]' => self::PASSWORD,
            'registration[plainPassword][second]' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/');

        $grace = self::findUser('grace@example.org');
        self::assertNotNull($grace);
        $memberships = self::entityManager()->getRepository(GroupMembership::class)->findBy(['user' => $grace]);
        self::assertSame(['Makers'], array_map(static fn (GroupMembership $membership): string => $membership->getGroup()->getName(), $memberships));

        $client->request('GET', '/account');
        self::assertSelectorTextContains('#your-groups', 'Your group and its conferences:');
        self::assertSelectorTextContains('#your-groups', 'Makers: no conferences yet');
    }

    private function createAdminClient(): KernelBrowser
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser('admin@example.org', 'Admin', admin: true));

        return $client;
    }

    private function createGroup(KernelBrowser $client, string $name): void
    {
        $client->request('GET', '/admin/groups');
        $client->submitForm('Create group', ['group[name]' => $name]);
        self::assertResponseRedirects();
    }

    private function groupUrl(string $name): string
    {
        $group = self::entityManager()->getRepository(Group::class)->findOneBy(['name' => $name]);
        self::assertNotNull($group);

        return '/admin/groups/'.$group->getId()->toRfc4122();
    }
}
