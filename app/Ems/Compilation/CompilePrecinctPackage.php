<?php

namespace App\Ems\Compilation;

use App\Ems\Inputs\VerifyElectionInputs;
use LBHurtado\ProjectOfPrecincts\Application\BuildPrecinctPackage;
use LBHurtado\ProjectOfPrecincts\Application\ProjectOfPrecinctsLookup;
use LBHurtado\ProjectOfPrecincts\Application\ResolveBallotStyle;
use LBHurtado\ProjectOfPrecincts\Data\BallotStyleResolutionRequestDto;
use RuntimeException;

final class CompilePrecinctPackage
{
    public function __construct(private VerifyElectionInputs $verify, private PersistCompilationArtifact $persist) {}

    public function execute(string $precinctId, ?string $ballotStyleId = null, ?string $electionId = null): CompilationArtifact
    {
        $inputs = $this->verify->execute($electionId);
        $ballotStyleId ??= $inputs->ballotStyleId;
        if ($ballotStyleId !== $inputs->ballotStyleId) throw new RuntimeException('Requested ballot style does not match the verified OBT manifest.');
        $lookup = new ProjectOfPrecinctsLookup($inputs->pop);
        $resolution = (new ResolveBallotStyle($lookup))->execute(new BallotStyleResolutionRequestDto($precinctId, $ballotStyleId, $inputs->electionId, $inputs->obtHash, $inputs->pop->hash(), $inputs->rules->hash(), $inputs->candidates->hash()));
        $package = (new BuildPrecinctPackage())->execute($resolution, $inputs->pop->hash());
        return $this->persist->execute($inputs, $precinctId, $package->toArray());
    }
}
