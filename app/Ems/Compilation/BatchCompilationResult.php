<?php

namespace App\Ems\Compilation;

final readonly class BatchCompilationResult
{
    /** @param list<array<string, mixed>> $results */
    public function __construct(public array $results) {}

    /** @return array{results: list<array<string, mixed>>, successful: int, failed: int} */
    public function toArray(): array
    {
        $successful = count(array_filter($this->results, static fn (array $result): bool => $result['status'] === 'compiled'));

        return ['results' => $this->results, 'successful' => $successful, 'failed' => count($this->results) - $successful];
    }
}
