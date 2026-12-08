<?php

namespace App\Ems\Contracts;

use App\Ems\Compilation\CompilationArtifact;

interface PrecinctCompiler
{
    public function execute(string $precinctId, ?string $ballotStyleId = null, ?string $electionId = null): CompilationArtifact;

    /** @return list<CompilationArtifact> */
    public function executeCluster(string $clusterId, ?string $ballotStyleId = null): array;
}
