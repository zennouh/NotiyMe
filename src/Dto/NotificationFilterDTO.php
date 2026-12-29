<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

class NotificationFilterDTO
{
    public ?bool $isRead = null;

    #[Assert\Length(max: 50)]
    public ?string $type = null;

    #[Assert\Positive]
    public int $page = 1;

    #[Assert\Range(min: 1, max: 100)]
    public int $limit = 20;
}
