<?php

namespace App\Form\Model;

use Symfony\Component\Validator\Constraints as Assert;

final class ResetPasswordData
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 10, max: 4096)]
    public string $newPassword = '';
}
