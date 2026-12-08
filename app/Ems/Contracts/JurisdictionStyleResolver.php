<?php

namespace App\Ems\Contracts;

use App\Ems\Obt\ResolvedObtStyle;
use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\Jurisdiction\JurisdictionConfiguration;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

interface JurisdictionStyleResolver
{
    public function resolve(ProjectOfPrecinctsSnapshotDto $pop, CandidateRegistry $candidates, JurisdictionConfiguration $configuration, string $clusterId, string $label, bool $allowDemonstration = false): ResolvedObtStyle;
}
