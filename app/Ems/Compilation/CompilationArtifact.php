<?php

namespace App\Ems\Compilation;

final readonly class CompilationArtifact
{
    public function __construct(public string $compilationHash, public string $directory, public array $package, public array $manifest, public array $summary = []) {}
}
