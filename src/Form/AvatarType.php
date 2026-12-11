<?php

namespace App\Form;

use App\Account\AvatarImage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Upload of an avatar image.
 *
 * @extends AbstractType<array{image: ?\Symfony\Component\HttpFoundation\File\UploadedFile}>
 */
final class AvatarType extends AbstractType
{
    public const string MAX_SIZE = '8M';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('image', FileType::class, [
            'label' => 'account.avatar.image',
            'help' => 'account.avatar.help',
            'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            'constraints' => [
                new Assert\NotNull(message: 'account.avatar.missing'),
                new Assert\Image(
                    maxSize: self::MAX_SIZE,
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'account.avatar.type',
                    maxPixels: AvatarImage::MAX_PIXELS,
                ),
            ],
        ]);
    }
}
