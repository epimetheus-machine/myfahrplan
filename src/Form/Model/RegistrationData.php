<?php

namespace App\Form\Model;

use Symfony\Component\Validator\Constraints as Assert;

final class RegistrationData
{
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public string $email = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $displayName = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 10, max: 4096)]
    public string $plainPassword = '';
}
