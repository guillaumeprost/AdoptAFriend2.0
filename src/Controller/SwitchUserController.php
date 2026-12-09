<?php

namespace App\Controller;

use Symfony\Component\Routing\Attribute\Route;

/**
 * The route of "Se connecter en tant que" (config/packages/security.yaml,
 * switch_user): the firewall answers it before any controller runs.
 */
final class SwitchUserController
{
    #[Route('/switch-user', name: 'switch_user', methods: ['POST'])]
    public function __invoke(): never
    {
        throw new \LogicException('Handled by the switch_user listener of the firewall.');
    }
}
