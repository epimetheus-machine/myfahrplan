<?php

namespace App\Twig;

use App\Entity\User;
use Twig\Attribute\AsTwigFunction;

/**
 * The fallback for users without an avatar image: the first letter of the
 * name on a color derived from the user id, so it stays the same when the
 * name or e-mail address changes.
 */
final class AvatarExtension
{
    /** The number of avatar-color-* classes in app.css. */
    public const int COLORS = 8;

    #[AsTwigFunction('avatar_initial')]
    public function initial(User $user): string
    {
        $first = grapheme_substr(trim($user->getDisplayName()), 0, 1);

        return \is_string($first) && '' !== $first ? mb_strtoupper($first) : '?';
    }

    #[AsTwigFunction('avatar_color')]
    public function color(User $user): int
    {
        return crc32($user->getId()->toRfc4122()) % self::COLORS + 1;
    }
}
