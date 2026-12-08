<?php

namespace App\Ems\Capabilities;

final readonly class ActionCapability
{
    /** @param list<string> $operations */
    public function __construct(public string $id, public string $name, public array $operations, public ?string $contract, public string $limitation) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'status' => $this->operations === [] ? 'unavailable' : 'partial', 'operations' => $this->operations, 'contract' => $this->contract, 'limitation' => $this->limitation];
    }
}
