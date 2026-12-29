<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class CreateNotificationDTO
{
    #[Assert\Uuid]
    public ?string $userId = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $title = null;

    #[Assert\NotBlank]
    public ?string $message = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public string $type = 'info';
}
