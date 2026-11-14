<?php

namespace App\Ems\Inputs;

use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

final readonly class VerifiedElectionInputs
{
    public function __construct(
        public string $electionId,
        public ProjectOfPrecinctsSnapshotDto $pop,
        public ElectionRules $rules,
        public CandidateRegistry $candidates,
        public string $obtHash,
        public string $ballotStyleId,
    ) {}

    public function toArray(): array
    {
        return [
            'election_id' => $this->electionId,
            'pop_snapshot_sha256' => $this->pop->hash(),
            'rule_set_sha256' => $this->rules->hash(),
            'candidate_registry_sha256' => $this->candidates->hash(),
            'obt_sha256' => $this->obtHash,
            'ballot_style_id' => $this->ballotStyleId,
        ];
    }
}
