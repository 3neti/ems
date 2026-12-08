<?php

namespace App\Ems\Contracts;

use App\Ems\Compilation\CompilationArtifact;
use App\Ems\Inputs\VerifiedElectionInputs;

interface CompilationStore
{
    /** @param array<string, mixed> $package */
    public function execute(VerifiedElectionInputs $inputs, string $precinctId, array $package): CompilationArtifact;
}
