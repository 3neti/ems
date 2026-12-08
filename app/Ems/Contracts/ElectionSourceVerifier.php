<?php

namespace App\Ems\Contracts;

use App\Ems\Inputs\VerifiedElectionSources;

interface ElectionSourceVerifier
{
    public function sources(?string $electionId = null): VerifiedElectionSources;
}
