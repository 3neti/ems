<?php

namespace App\Ems\Contracts;

use App\Ems\Inputs\VerifiedElectionInputs;
use LBHurtado\ProjectOfPrecincts\Data\BallotStyleResolutionDto;

interface MountedBallotStyleResolver
{
    public function resolve(VerifiedElectionInputs $inputs, string $precinctId, ?string $styleId = null, ?string $clusterId = null): BallotStyleResolutionDto;
}
