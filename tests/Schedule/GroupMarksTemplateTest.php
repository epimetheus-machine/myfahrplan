<?php

namespace App\Tests\Schedule;

use App\Entity\MarkLevel;
use App\Entity\Talk;
use App\Entity\TalkMark;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

final class GroupMarksTemplateTest extends KernelTestCase
{
    public function testShowsAvatarsUpToTheLimitThenTheNumberOfOthers(): void
    {
        $this->assertStack(5, 5, ['A', 'B', 'C', 'D', 'E'], null);
        // With one more than fit, the last place shows how many are left.
        $this->assertStack(6, 5, ['A', 'B', 'C', 'D'], '+2');
        $this->assertStack(4, 3, ['A', 'B'], '+2');
    }

    /**
     * @param list<string> $initials
     */
    private function assertStack(int $count, int $max, array $initials, ?string $more): void
    {
        $now = new \DateTimeImmutable();
        $talk = $this->createStub(Talk::class);
        $marks = [];
        foreach (\array_slice(range('A', 'Z'), 0, $count) as $name) {
            $marks[] = new TalkMark(new User(strtolower($name).'@example.org', $name, $now), $talk, MarkLevel::Maybe, $now);
        }

        $html = self::getContainer()->get(Environment::class)->render('schedule/_group_marks.html.twig', ['marks' => $marks, 'size' => 'sm', 'max' => $max]);
        $crawler = new Crawler($html);

        // The stack runs right to left, so the first avatar comes last.
        $shown = $crawler->filter('.avatar:has(> .avatar-status.marked-maybe)')->each(static fn (Crawler $node): string => $node->text());
        self::assertSame($initials, array_reverse($shown));
        if (null !== $more) {
            self::assertSame(0, $crawler->filter('.avatar-stack > .avatar-more')->siblings()->filter('.avatar-more')->count());
            self::assertSame('avatar avatar-more', $crawler->filter('.avatar-stack > .avatar')->first()->attr('class'));
        }
        self::assertSame($more, $crawler->filter('.avatar-more')->count() > 0 ? $crawler->filter('.avatar-more')->text() : null);
        self::assertStringContainsString($count.' people from your groups marked this talk', $crawler->filter('.visually-hidden')->text());
    }
}
