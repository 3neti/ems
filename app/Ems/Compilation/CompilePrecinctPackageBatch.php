<?php

namespace App\Ems\Compilation;

use App\Ems\Contracts\BatchCompiler;
use App\Ems\Contracts\PrecinctCompiler;

final class CompilePrecinctPackageBatch implements BatchCompiler
{
    public function __construct(private PrecinctCompiler $compile) {}

    /** @param list<string> $precinctIds @return array{results: list<array<string, mixed>>, successful: int, failed: int} */
    public function execute(array $precinctIds, ?string $electionId = null): array
    {
        return $this->compile($precinctIds, $electionId)->toArray();
    }

    /** @param list<string> $precinctIds */
    public function compile(array $precinctIds, ?string $electionId = null): BatchCompilationResult
    {
        $results = [];
        sort($precinctIds, SORT_STRING);
        foreach (array_values(array_unique($precinctIds)) as $precinctId) {
            try {
                $artifact = $this->compile->execute($precinctId, electionId: $electionId);
                $results[] = ['precinct_id' => $precinctId, 'status' => 'compiled', 'compilation_hash' => $artifact->compilationHash, 'directory' => $artifact->directory];
            } catch (\Throwable $exception) {
                $results[] = ['precinct_id' => $precinctId, 'status' => 'failed', 'error' => $exception->getMessage()];
            }
        }

        return new BatchCompilationResult($results);
    }
}
