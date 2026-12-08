<?php

namespace App\Ems\Contracts;

use App\Ems\Inputs\VerifiedElectionInputs;

interface ElectionInputVerifier
{
    public function execute(?string $electionId = null): VerifiedElectionInputs;
}
