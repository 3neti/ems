<?php

namespace App\Ems\Inputs;

use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\PhilippineReferenceData\Data\ReferenceDatasetDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

final readonly class VerifiedElectionSources
{
    public function __construct(public string $electionId, public ProjectOfPrecinctsSnapshotDto $pop, public ElectionRules $rules, public CandidateRegistry $candidates, public ReferenceDatasetDto $referenceData) {}
}
