<?php

namespace App\Account;

/**
 * Turns an uploaded image into an avatar: cropped to a centered square,
 * scaled down and encoded as WebP.
 *
 * Re-encoding means the stored image holds nothing of the upload but its
 * pixels: no metadata such as the location a photo was taken, and nothing
 * that a browser could take for another type of file.
 */
final class AvatarImage
{
    public const int SIZE = 128;
    /** Larger images are refused before they are decoded. */
    public const int MAX_PIXELS = 40_000_000;

    /**
     * @throws \InvalidArgumentException if the data is no image GD can read
     */
    public function create(string $data): string
    {
        $info = @getimagesizefromstring($data);
        if (false === $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Not a supported image.');
        }

        $source = @imagecreatefromstring($data);
        if (false === $source) {
            throw new \InvalidArgumentException('Not a supported image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $size = min(self::SIZE, $side);

        $avatar = imagecreatetruecolor($size, $size);
        // Transparent areas become white rather than black.
        imagefill($avatar, 0, 0, (int) imagecolorallocate($avatar, 255, 255, 255));
        imagecopyresampled($avatar, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), $size, $size, $side, $side);

        ob_start();
        imagewebp($avatar, null, 85);

        return (string) ob_get_clean();
    }
}
