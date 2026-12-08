<?php

namespace App\Ems\Inputs;

use App\Ems\Contracts\JurisdictionLookup;
use LBHurtado\ProjectOfPrecincts\Data\ClusteredPrecinctDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;
use RuntimeException;

final class ApprovedJurisdictionLookup implements JurisdictionLookup
{
    public function cluster(ProjectOfPrecinctsSnapshotDto $snapshot, string $clusterId): ClusteredPrecinctDto
    {
        $this->requireApproved($snapshot);
        $matches = array_values(array_filter($snapshot->document->clusteredPrecincts(), static fn ($cluster) => $cluster->clusteredPrecinctId === trim($clusterId)));
        if (count($matches) !== 1) {
            throw new RuntimeException('Clustered precinct ID must match exactly one cluster in the approved POP.');
        }

        return $matches[0];
    }

    public function precinct(ProjectOfPrecinctsSnapshotDto $snapshot, string $precinctId): ClusteredPrecinctDto
    {
        $this->requireApproved($snapshot);
        $matches = array_values(array_filter($snapshot->document->clusteredPrecincts(), static fn ($cluster) => in_array($precinctId, array_map(static fn ($p) => $p->precinctId, $cluster->precincts), true)));
        if (count($matches) > 1) {
            throw new RuntimeException('Precinct ID is ambiguous. Select a clustered precinct ID.');
        }
        if ($matches === []) {
            throw new RuntimeException('Precinct ID does not exist in the approved POP.');
        }

        return $matches[0];
    }

    private function requireApproved(ProjectOfPrecinctsSnapshotDto $snapshot): void
    {
        if ($snapshot->status !== 'approved') {
            throw new RuntimeException('Jurisdiction lookup requires an approved POP snapshot.');
        }
    }
}
