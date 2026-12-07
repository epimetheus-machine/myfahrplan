<?php

namespace App\Form\Model;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

final class ChangePasswordData
{
    #[UserPassword(message: 'account.current_password.wrong')]
    public string $currentPassword = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 10, max: 4096)]
    public string $newPassword = '';
}
