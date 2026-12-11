<?php

namespace App\Tests\Controller;

use App\Account\AvatarImage;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\User;
use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;

final class AvatarTest extends WebTestCase
{
    use AccountFactoryTrait;

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testUploadAvatar(): void
    {
        $client = self::createClient();
        $ada = self::createUser();
        $client->loginUser($ada);

        $url = $this->upload($client, $this->image(400, 200, 'jpeg'));
        self::assertMatchesRegularExpression('#^/avatars/'.$ada->getId()->toRfc4122().'/[0-9a-f]{16}\.webp$#', $url);

        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/webp');
        $cacheControl = (string) $client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('immutable', $cacheControl);
        // Cropped to a square and scaled down.
        $size = getimagesizefromstring((string) $client->getResponse()->getContent());
        self::assertIsArray($size);
        self::assertSame([AvatarImage::SIZE, AvatarImage::SIZE, \IMAGETYPE_WEBP], [$size[0], $size[1], $size[2]]);

        // A new image gets a new URL; the old one is gone.
        $newUrl = $this->upload($client, $this->image(64, 64, 'png'));
        self::assertNotSame($url, $newUrl);
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $newUrl);
        self::assertResponseIsSuccessful();
        // Smaller images are not scaled up.
        $size = getimagesizefromstring((string) $client->getResponse()->getContent());
        self::assertIsArray($size);
        self::assertSame(64, $size[0]);
    }

    public function testRemoveAvatar(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());
        $url = $this->upload($client, $this->image(200, 200, 'png'));

        $client->request('GET', '/account');
        $client->submitForm('Remove avatar');
        self::assertResponseRedirects('/account');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your avatar was removed.');
        // Without an image, the first letter of the name.
        self::assertSelectorTextSame('#avatar-heading + * .avatar-xl', 'A');
        self::assertSelectorNotExists('img.avatar-img');

        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyGroupMembersSeeTheAvatar(): void
    {
        $client = self::createClient();
        $ada = self::createUser();
        $grace = self::createUser('grace@example.org', 'Grace');
        $client->loginUser($ada);
        $url = $this->upload($client, $this->image(200, 200, 'png'));

        $client->loginUser($grace);
        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);

        // A shared group is enough, for whichever conference.
        $entityManager = self::entityManager();
        $now = new \DateTimeImmutable();
        $group = new Group('Hackers', $now);
        $entityManager->persist($group);
        foreach ([$ada, $grace] as $user) {
            $user = $entityManager->find(User::class, $user->getId());
            self::assertNotNull($user);
            $entityManager->persist(new GroupMembership($group, $user, $now));
        }
        $entityManager->flush();

        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public function testRejectsFilesThatAreNoImages(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());

        $path = $this->file('png');
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $crawler = $client->request('GET', '/account');
        $form = $crawler->selectButton('Upload avatar')->form();
        $field = $form['avatar[image]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="avatar"]', 'Upload a JPEG, PNG or WebP image.');
        self::assertSelectorNotExists('img.avatar-img');
    }

    public function testAnonymousUsersGetNoAvatars(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser());
        $url = $this->upload($client, $this->image(200, 200, 'png'));

        $client->restart();
        $client->request('GET', $url);
        self::assertResponseRedirects('http://localhost/login');
    }

    /**
     * Uploads the image on the account page and returns the avatar's URL.
     */
    private function upload(KernelBrowser $client, string $path): string
    {
        $crawler = $client->request('GET', '/account');
        $form = $crawler->selectButton('Upload avatar')->form();
        $field = $form['avatar[image]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
        $client->submit($form);
        self::assertResponseRedirects('/account');

        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Your avatar was saved.');

        return (string) $crawler->filter('.avatar-xl > img.avatar-img')->attr('src');
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function image(int $width, int $height, string $type): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 50, 50));
        $path = $this->file($type);
        'png' === $type ? imagepng($image, $path) : imagejpeg($image, $path);

        return $path;
    }

    private function file(string $extension): string
    {
        $path = sys_get_temp_dir().'/avatar-test-'.bin2hex(random_bytes(6)).'.'.$extension;
        $this->files[] = $path;

        return $path;
    }
}
