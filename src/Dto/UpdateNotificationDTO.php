<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class UpdateNotificationDTO
{
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Length(max: 255)]
    public ?string $title = null;

    #[Assert\NotBlank(allowNull: true)]
    public ?string $message = null;

    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Length(max: 50)]
    public ?string $type = null;

    public ?bool $isRead = null;
}
