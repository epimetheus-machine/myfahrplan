<?php

namespace App\Tests\Command;

use App\Schedule\ScheduleImporter;
use App\Tests\Schedule\ScheduleServer;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportScheduleCommandTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        ScheduleServer::reset();
        parent::tearDown();
    }

    public function testImportsConference(): void
    {
        $tester = $this->commandTester();
        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        ScheduleServer::queueFixture('example.xml', ['Opening Ceremony' => 'Grand Opening']);

        $tester->execute(['conference' => 'excamp26']);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('excamp26: 0 new, 1 updated, 0 cancelled, 0 reactivated', $tester->getDisplay());
    }

    public function testReportsFailures(): void
    {
        $tester = $this->commandTester();
        ScheduleServer::queueFixture('example.xml');
        self::getContainer()->get(ScheduleImporter::class)->createConference(ScheduleServer::URL, 60);
        ScheduleServer::queueContent('nope');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('excamp26: failed: The file is neither a schedule.xml, a schedule.json nor an iCalendar file.', $tester->getDisplay());
    }

    public function testUnknownConference(): void
    {
        self::assertSame(Command::FAILURE, $this->commandTester()->execute(['conference' => 'nope']));
    }

    private function commandTester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:schedule:import'));
    }
}
