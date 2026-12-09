<?php

namespace App\Tests\Controller;

use App\Entity\NotificationChannel;
use App\Entity\NotificationSettings;
use App\Entity\NotificationType;
use App\Entity\User;
use App\Repository\NotificationSettingsRepository;
use App\Tests\AccountFactoryTrait;
use App\Tests\Notification\NtfyServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;

final class NotificationSettingsTest extends WebTestCase
{
    use AccountFactoryTrait;

    private KernelBrowser $client;

    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->user = self::createUser();
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        NtfyServer::reset();
        parent::tearDown();
    }

    public function testDefaultsAreOff(): void
    {
        $crawler = $this->client->request('GET', '/account/notifications');

        self::assertSelectorTextContains('#notifications', 'Sent to ada@example.org.');
        self::assertCount(0, $crawler->filter('#notifications input[type="checkbox"]:checked'));
        // Test buttons appear once something is set up.
        self::assertSelectorNotExists('#notifications button:contains("Send a test")');
    }

    public function testSaveSettings(): void
    {
        $form = $this->form();
        $this->tick($form, 'email', 0);
        $this->tick($form, 'ntfy', 0);
        $this->tick($form, 'ntfy', 2);
        $form['notifications[ntfyUrl]'] = 'https://ntfy.example.org/mfp-ada';
        $form['notifications[ntfyToken]'] = 'tk_secret';
        $this->client->submit($form);

        self::assertResponseRedirects('/account/notifications');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your notification settings have been saved.');
        $settings = $this->settings();
        self::assertSame([NotificationType::TalkChanged], $settings->getTypes(NotificationChannel::Email));
        self::assertSame([NotificationType::TalkChanged, NotificationType::AddedToGroup], $settings->getTypes(NotificationChannel::Ntfy));
        self::assertSame('tk_secret', $settings->getNtfyToken());
        // The token is never shown again.
        self::assertStringNotContainsString('tk_secret', (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('#notifications', 'An access token is saved.');

        // Saving with an empty token field keeps it; the checkbox removes it.
        $this->client->submit($crawler->selectButton('Save notification settings')->form());
        self::assertSame('tk_secret', $this->settings()->getNtfyToken());
        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Save notification settings')->form();
        $remove = $form['notifications[removeNtfyToken]'];
        self::assertInstanceOf(ChoiceFormField::class, $remove);
        $remove->tick();
        $this->client->submit($form);
        self::assertNull($this->settings()->getNtfyToken());
        self::assertSame('https://ntfy.example.org/mfp-ada', $this->settings()->getNtfyUrl());
    }

    public function testNtfyNeedsAValidUrl(): void
    {
        $form = $this->form();
        $this->tick($form, 'ntfy', 0);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#notifications', 'Enter the URL of your ntfy topic to get push messages.');

        $form = $this->form();
        $form['notifications[ntfyUrl]'] = 'http://ntfy.example.org/topic';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#notifications', 'Enter the HTTPS URL of an ntfy topic');
    }

    public function testSendTestMessages(): void
    {
        $form = $this->form();
        $this->tick($form, 'email', 0);
        $form['notifications[ntfyUrl]'] = 'https://ntfy.example.org/mfp-ada';
        $this->client->submit($form);
        $this->client->followRedirect();

        $this->client->submitForm('Send a test message');
        self::assertResponseRedirects('/account/notifications');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'A test message has been sent to your ntfy topic.');
        self::assertSame('Test from myFahrplan', NtfyServer::requests()[0]['body']['title']);

        $this->client->submitForm('Send a test e-mail');
        self::assertEmailCount(1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'A test e-mail is on its way.');

        NtfyServer::failWith(403);
        $this->client->submitForm('Send a test message');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert', 'The test message could not be sent.');
    }

    public function testTestMessagesNeedCsrfToken(): void
    {
        $this->client->request('POST', '/account/notifications/test/ntfy', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/account/notifications/test/pigeon');
        self::assertResponseStatusCodeSame(404);
    }

    private function form(): Form
    {
        $crawler = $this->client->request('GET', '/account/notifications');

        return $crawler->selectButton('Save notification settings')->form();
    }

    private function tick(Form $form, string $channel, int $index): void
    {
        $field = $form[\sprintf('notifications[%s][%d]', $channel, $index)];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->tick();
    }

    private function settings(): NotificationSettings
    {
        self::entityManager()->clear();
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);

        return self::getContainer()->get(NotificationSettingsRepository::class)->findForUser($user);
    }
}
