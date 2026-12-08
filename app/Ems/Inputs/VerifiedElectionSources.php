<?php

namespace App\Ems\Inputs;

use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\PhilippineReferenceData\Data\ReferenceDatasetDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

final readonly class VerifiedElectionSources
{
    public function __construct(public string $electionId, public ProjectOfPrecinctsSnapshotDto $pop, public ElectionRules $rules, public CandidateRegistry $candidates, public ReferenceDatasetDto $referenceData, public ?string $inputSet = null) {}

    public function dependencies(): array
    {
        $hashes = ['election_id' => $this->electionId, 'pop_sha256' => $this->pop->hash(), 'rules_sha256' => $this->rules->hash(), 'candidates_sha256' => $this->candidates->hash(), 'reference_sha256' => $this->referenceData->hash()];

        return $this->inputSet === null ? $hashes : $hashes + ['input_set' => $this->inputSet];
    }
}
