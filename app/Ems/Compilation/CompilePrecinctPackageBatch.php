<?php

namespace App\Ems\Compilation;

final class CompilePrecinctPackageBatch
{
    public function __construct(private CompilePrecinctPackage $compile) {}

    /** @param list<string> $precinctIds @return array{results: list<array<string, mixed>>, successful: int, failed: int} */
    public function execute(array $precinctIds, ?string $electionId = null): array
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
        return ['results' => $results, 'successful' => count(array_filter($results, static fn (array $result): bool => $result['status'] === 'compiled')), 'failed' => count(array_filter($results, static fn (array $result): bool => $result['status'] === 'failed'))];
    }
}
