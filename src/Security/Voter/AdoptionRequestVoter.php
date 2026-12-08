<?php

namespace App\Security\Voter;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW (read + comment): the adopter who sent the request, or whoever manages the animal.
 * UPDATE_STATUS: only whoever manages the animal.
 *
 * @extends Voter<string, AdoptionRequest>
 */
final class AdoptionRequestVoter extends Voter
{
    public const VIEW = 'ADOPTION_REQUEST_VIEW';
    public const UPDATE_STATUS = 'ADOPTION_REQUEST_UPDATE_STATUS';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::UPDATE_STATUS], true)
            && $subject instanceof AdoptionRequest;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $managesAnimal = AnimalVoter::canManage($user, $subject->getAnimal());

        return match ($attribute) {
            self::VIEW => $managesAnimal || $subject->getAdopter() === $user,
            self::UPDATE_STATUS => $managesAnimal,
            default => false,
        };
    }
}
