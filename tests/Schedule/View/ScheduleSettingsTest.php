<?php

namespace App\Tests\Schedule\View;

use App\Schedule\View\ScheduleSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ScheduleSettingsTest extends TestCase
{
    public function testDefaults(): void
    {
        $settings = ScheduleSettings::fromRequest(new Request(['view' => 'grid'], cookies: ['schedule_view' => 'grid', 'schedule_stages' => '']));

        self::assertSame('list', $settings->view());
        self::assertFalse($settings->isTimeAcross());
        self::assertTrue($settings->isMainStagesOnly());
        self::assertSame([], $settings->toQuery());
        self::assertSame(['view' => 'list', 'axes' => 'rooms', 'stages' => 'main'], $settings->toFullQuery());
    }

    public function testTheChoiceApplies(): void
    {
        $settings = ScheduleSettings::fromRequest(new Request(cookies: ['schedule_view' => 'timeline', 'schedule_axes' => 'time', 'schedule_stages' => 'all']));

        self::assertSame('timeline', $settings->view());
        self::assertTrue($settings->isTimeAcross());
        self::assertFalse($settings->isMainStagesOnly());
        // Without being in the links.
        self::assertSame([], $settings->toQuery());
    }

    public function testTheQueryWinsOverTheChoice(): void
    {
        $settings = ScheduleSettings::fromRequest(new Request(['view' => 'list'], cookies: ['schedule_view' => 'timeline', 'schedule_axes' => 'time']));

        self::assertSame('list', $settings->view());
        // Only the timeline has axes.
        self::assertFalse($settings->isTimeAcross());
        self::assertSame(['view' => 'list'], $settings->toQuery());
    }

    public function testRemember(): void
    {
        $settings = ScheduleSettings::fromRequest(new Request(['view' => 'timeline', 'axes' => 'diagonal']));

        $cookie = $settings->remember('view', '/');
        self::assertNotNull($cookie);
        self::assertSame(['schedule_view', 'timeline', '/'], [$cookie->getName(), $cookie->getValue(), $cookie->getPath()]);
        self::assertGreaterThan(time() + 86400 * 300, $cookie->getExpiresTime());
        foreach (['', 'axes', 'stages', 'other'] as $name) {
            self::assertNull($settings->remember($name, '/'), $name);
        }
    }
}
