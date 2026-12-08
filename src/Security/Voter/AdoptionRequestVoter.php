<?php

namespace App\Security\Voter;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW (read, write messages): the adopter who sent the request, or whoever manages the animal.
 * MANAGE (change its step, read and write internal notes): only whoever manages the animal.
 *
 * @extends Voter<string, AdoptionRequest>
 */
final class AdoptionRequestVoter extends Voter
{
    public const VIEW = 'ADOPTION_REQUEST_VIEW';
    public const MANAGE = 'ADOPTION_REQUEST_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::MANAGE], true)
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
            self::MANAGE => $managesAnimal,
            default => false,
        };
    }
}
