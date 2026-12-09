<?php

namespace App\Tests\Command;

use App\Tests\AccountFactoryTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateUserCommandTest extends KernelTestCase
{
    use AccountFactoryTrait;

    public function testCreateAdmin(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs([self::PASSWORD]);

        $tester->execute(['email' => 'ada@example.org', 'display-name' => 'Ada', '--admin' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Created the admin "Ada"', $tester->getDisplay());
        $user = self::findUser('ada@example.org');
        self::assertNotNull($user);
        self::assertTrue($user->isAdmin());
        // The admin vouches for the address.
        self::assertTrue($user->isEmailVerified());
    }

    public function testRejectsShortPassword(): void
    {
        $tester = $this->commandTester();
        $tester->setInputs(['short']);

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'ada@example.org', 'display-name' => 'Ada']));
        self::assertNull(self::findUser('ada@example.org'));
    }

    public function testRejectsExistingEmail(): void
    {
        $tester = $this->commandTester();
        self::createUser();
        $tester->setInputs([self::PASSWORD]);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'Ada@example.org', 'display-name' => 'Ada']));
        self::assertStringContainsString('already exists', $tester->getDisplay());
    }

    private function commandTester(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:user:create'));
    }
}
