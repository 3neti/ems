<?php

namespace App\Ems\Contracts;

use App\Ems\Compilation\BatchCompilationResult;

interface BatchCompiler
{
    /** @param list<string> $precinctIds */
    public function compile(array $precinctIds, ?string $electionId = null): BatchCompilationResult;

    /** @param list<string> $precinctIds @return array{results: list<array<string, mixed>>, successful: int, failed: int} */
    public function execute(array $precinctIds, ?string $electionId = null): array;
}
