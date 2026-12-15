<?php

namespace App\Tests\Controller;

use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\User;
use App\Entity\Visibility;
use App\Schedule\ScheduleImporter;
use App\Tests\AccountFactoryTrait;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountControllerTest extends WebTestCase
{
    use AccountFactoryTrait;

    public function testAnonymousUsersAreSentToLogin(): void
    {
        $client = self::createClient();

        $client->request('GET', '/account');
        self::assertResponseRedirects('http://localhost/login');
    }

    public function testTabs(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $pages = [
            '/account' => 'Profile',
            '/account/password' => 'Password',
            '/account/calendar' => 'Calendar',
            '/account/notifications' => 'Notifications',
            '/account/data' => 'Your data',
        ];
        foreach ($pages as $path => $tab) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', 'Your account');
            self::assertCount(5, $crawler->filter('main .nav-underline .nav-link'));
            self::assertSelectorTextSame('main .nav-underline a[aria-current="page"]', $tab);
            self::assertSelectorExists('main .nav-underline a.active[href="'.$path.'"]');
            self::assertPageTitleContains($tab.' – Your account');
        }
    }

    public function testChangeDisplayName(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        self::assertResponseIsSuccessful();

        $client->submitForm('Save profile', ['profile[displayName]' => 'Ada L.']);
        self::assertResponseRedirects('/account');

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your profile has been saved.');
        self::assertSame('Ada L.', self::findUser('ada@example.org')?->getDisplayName());
    }

    public function testChangeTheVisibilityOfAllMarks(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $user = self::createUser();
        $client->loginUser($user);

        $client->request('GET', '/account');
        self::assertSelectorNotExists('#marks-visibility');
        self::assertSelectorTextNotContains('#profile', 'Your existing marks keep theirs');

        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        $now = new \DateTimeImmutable('-1 hour');
        foreach (['101' => Visibility::Groups, '102' => Visibility::Private, '103' => Visibility::Private] as $suffix => $visibility) {
            $talk = self::entityManager()->getRepository(Talk::class)->findOneBy(['guid' => '5f3c1e2a-7b8d-4c9e-a0f1-000000000'.$suffix]);
            self::assertNotNull($talk);
            self::entityManager()->persist(new TalkMark($user, $talk, MarkLevel::Attending, $now, $visibility));
        }
        self::entityManager()->flush();

        $client->request('GET', '/account');
        self::assertSelectorTextContains('#marks-visibility', 'You marked 3 talks; 1 of them are shared with your groups.');
        self::assertSelectorTextContains('#profile', 'Applies to the marks and notes you add from now on.');
        self::assertSelectorTextContains('#profile', 'to change them all, use the buttons under “Your marks” below.');

        $client->submitForm('Share all with my groups');
        self::assertResponseRedirects('/account#marks-visibility');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', '2 more marks are now shared with your groups.');
        self::assertSelectorTextContains('#marks-visibility', '3 of them are shared');
        self::assertSelectorExists('#marks-visibility button[value="groups"][disabled]');
        self::assertSame([Visibility::Groups], self::visibilities($user));

        $client->submitForm('Make all private');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', '3 more marks are now private.');
        self::assertSelectorTextContains('#marks-visibility', 'all marks are private');
        self::assertSelectorExists('#marks-visibility button[value="private"][disabled]');
        self::assertSame([Visibility::Private], self::visibilities($user, touched: true));

        // Without a valid token, nothing changes.
        $client->request('POST', '/account/marks/visibility', ['visibility' => 'groups', '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([Visibility::Private], self::visibilities($user));
    }

    /**
     * @return list<Visibility> the distinct visibilities of the user's marks
     */
    private static function visibilities(User $user, bool $touched = false): array
    {
        self::entityManager()->clear();
        $marks = self::entityManager()->getRepository(TalkMark::class)->findBy(['user' => $user->getId()]);
        foreach ($marks as $mark) {
            // Like changing one mark (TalkMark::setVisibility()).
            if ($touched) {
                self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), $mark->getUpdatedAt());
            }
        }

        return array_values(array_unique(array_map(static fn (TalkMark $mark): Visibility => $mark->getVisibility(), $marks), \SORT_REGULAR));
    }

    public function testInvalidDisplayNameIsNotShown(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account');
        $client->submitForm('Save profile', ['profile[displayName]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#nav-drawer-title', 'Ada');
    }

    public function testChangePassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account/password');
        $client->submitForm('Change password', [
            'password[currentPassword]' => self::PASSWORD,
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);
        self::assertResponseRedirects('/account/password');

        // The user stays logged in with the new password hash.
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'Your password has been changed.');

        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'a much better password'));
    }

    public function testChangePasswordRequiresCurrentPassword(): void
    {
        $client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $client->loginUser(self::createUser());

        $client->request('GET', '/account/password');
        $client->submitForm('Change password', [
            'password[currentPassword]' => 'not my password',
            'password[newPassword][first]' => 'a much better password',
            'password[newPassword][second]' => 'a much better password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'This is not your current password.');
    }
}
