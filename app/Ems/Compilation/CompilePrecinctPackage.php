<?php

namespace App\Ems\Compilation;

use App\Ems\Contracts\CompilationStore;
use App\Ems\Contracts\ElectionInputVerifier;
use App\Ems\Contracts\JurisdictionLookup;
use App\Ems\Contracts\MountedBallotStyleResolver;
use App\Ems\Contracts\PrecinctCompiler;
use App\Ems\Inputs\ApprovedJurisdictionLookup;
use App\Ems\Inputs\VerifiedElectionInputs;
use LBHurtado\ProjectOfPrecincts\Application\BuildPrecinctPackage;
use LBHurtado\ProjectOfPrecincts\Contracts\PrecinctPackageBuilder;
use RuntimeException;

final class CompilePrecinctPackage implements PrecinctCompiler
{
    private JurisdictionLookup $lookup;

    private MountedBallotStyleResolver $styles;

    private PrecinctPackageBuilder $builder;

    public function __construct(
        private ElectionInputVerifier $verify,
        private CompilationStore $persist,
        ?JurisdictionLookup $lookup = null,
        ?MountedBallotStyleResolver $styles = null,
        ?PrecinctPackageBuilder $builder = null,
    ) {
        $this->lookup = $lookup ?? new ApprovedJurisdictionLookup;
        $this->styles = $styles ?? new ResolveMountedBallotStyle($this->lookup);
        $this->builder = $builder ?? new BuildPrecinctPackage;
    }

    public function execute(string $precinctId, ?string $ballotStyleId = null, ?string $electionId = null): CompilationArtifact
    {
        return $this->prepare($this->verify->execute($electionId), $precinctId, $ballotStyleId);
    }

    /** @return list<CompilationArtifact> */
    public function executeCluster(string $clusterId, ?string $ballotStyleId = null): array
    {
        $inputs = $this->verify->execute();

        return $this->compileVerifiedCluster($inputs, $clusterId, $ballotStyleId);
    }

    public function compileVerifiedCluster(VerifiedElectionInputs $inputs, string $clusterId, ?string $ballotStyleId = null): array
    {
        $cluster = $this->lookup->cluster($inputs->pop, $clusterId);
        if ($cluster->precincts === []) {
            throw new RuntimeException('Selected cluster has no established precincts.');
        }
        $precincts = $cluster->precincts;
        usort($precincts, static fn ($a, $b) => strcmp($a->precinctId, $b->precinctId));

        return array_map(fn ($precinct) => $this->prepare($inputs, $precinct->precinctId, $ballotStyleId, $cluster->clusteredPrecinctId), $precincts);
    }

    private function prepare(VerifiedElectionInputs $inputs, string $precinctId, ?string $ballotStyleId, ?string $clusterId = null): CompilationArtifact
    {
        $resolution = $this->styles->resolve($inputs, $precinctId, $ballotStyleId, $clusterId);
        $package = $this->builder->execute($resolution, $inputs->pop->hash())->toArray();
        $summary = (new BuildPrecinctSummary)->execute($inputs, $package);
        if ($clusterId !== null) {
            $summary['selection'] = 'cluster';
        }
        $artifact = $this->persist->execute($inputs, $precinctId, $package);

        return new CompilationArtifact($artifact->compilationHash, $artifact->directory, $artifact->package, $artifact->manifest, $summary);
    }
}
