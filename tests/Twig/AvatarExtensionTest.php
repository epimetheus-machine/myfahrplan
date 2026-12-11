<?php

namespace App\Tests\Twig;

use App\Entity\User;
use App\Twig\AvatarExtension;
use PHPUnit\Framework\TestCase;

final class AvatarExtensionTest extends TestCase
{
    public function testInitialIsTheFirstCharacterOfTheName(): void
    {
        $extension = new AvatarExtension();
        $initial = static fn (string $name): string => $extension->initial(new User('a@example.org', $name, new \DateTimeImmutable()));

        self::assertSame('A', $initial('ada'));
        self::assertSame('Ö', $initial(' ömer'));
        // Whole characters, not bytes or code points.
        self::assertSame("E\u{301}", $initial("e\u{301}va"));
        self::assertSame('👩‍💻', $initial('👩‍💻 Coder'));
    }

    public function testColorIsStablePerUser(): void
    {
        $extension = new AvatarExtension();
        $user = new User('a@example.org', 'Ada', new \DateTimeImmutable());
        $color = $extension->color($user);

        self::assertGreaterThanOrEqual(1, $color);
        self::assertLessThanOrEqual(AvatarExtension::COLORS, $color);
        $user->setDisplayName('Ada Lovelace');
        $user->setEmail('ada@example.org');
        self::assertSame($color, $extension->color($user));
    }
}
