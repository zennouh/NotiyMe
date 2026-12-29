<?php

namespace App\Security\Voter;

use App\Entity\Notification;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class NotificationVoter extends Voter
{
    public const VIEW = 'NOTIFICATION_VIEW';
    public const UPDATE = 'NOTIFICATION_UPDATE';
    public const DELETE = 'NOTIFICATION_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::UPDATE, self::DELETE], true)
            && $subject instanceof Notification;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $currentUser = $token->getUser();

        if (!$currentUser instanceof User) {
            return false;
        }

        $owner = $subject->getUser();

        return $owner !== null
            && $owner->getId() !== null
            && $currentUser->getId() !== null
            && $owner->getId()->equals($currentUser->getId());
    }
}
