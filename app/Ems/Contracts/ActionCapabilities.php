<?php

namespace App\Ems\Contracts;

use App\Ems\Capabilities\ActionCapability;

interface ActionCapabilities
{
    /** @return list<ActionCapability> */
    public function all(): array;

    public function requireOperation(string $action, string $operation): ActionCapability;
}
