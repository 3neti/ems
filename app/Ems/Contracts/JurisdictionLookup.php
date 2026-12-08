<?php

namespace App\Ems\Contracts;

use LBHurtado\ProjectOfPrecincts\Data\ClusteredPrecinctDto;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

interface JurisdictionLookup
{
    public function cluster(ProjectOfPrecinctsSnapshotDto $snapshot, string $clusterId): ClusteredPrecinctDto;

    public function precinct(ProjectOfPrecinctsSnapshotDto $snapshot, string $precinctId): ClusteredPrecinctDto;
}
