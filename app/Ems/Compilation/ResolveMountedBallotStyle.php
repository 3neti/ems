<?php

namespace App\Ems\Compilation;

use App\Ems\Contracts\JurisdictionLookup;
use App\Ems\Contracts\MountedBallotStyleResolver;
use App\Ems\Inputs\VerifiedElectionInputs;
use LBHurtado\ProjectOfPrecincts\Data\BallotStyleResolutionDto;
use RuntimeException;

final readonly class ResolveMountedBallotStyle implements MountedBallotStyleResolver
{
    public function __construct(private JurisdictionLookup $lookup) {}

    public function resolve(VerifiedElectionInputs $inputs, string $precinctId, ?string $styleId = null, ?string $clusterId = null): BallotStyleResolutionDto
    {
        $styleId = trim($styleId ?? '') ?: $inputs->ballotStyleId;
        if ($styleId !== $inputs->ballotStyleId) {
            throw new RuntimeException('Requested ballot style does not match the verified OBT manifest.');
        }
        $cluster = $clusterId === null ? $this->lookup->precinct($inputs->pop, $precinctId) : $this->lookup->cluster($inputs->pop, $clusterId);
        if ($inputs->obtApproval !== null && $inputs->obtApproval['cluster_id'] !== $cluster->clusteredPrecinctId) {
            throw new RuntimeException('Approved OBT does not cover this cluster.');
        }
        if (! in_array($precinctId, array_map(static fn ($p) => $p->precinctId, $cluster->precincts), true)) {
            throw new RuntimeException('Precinct is not a member of the selected cluster.');
        }
        $mode = 'domestic';
        foreach ($inputs->pop->document->operationalGroups as $group) {
            foreach ($group->clusteredPrecincts as $member) {
                if ($member === $cluster) {
                    $mode = $group->mode;
                }
            }
        }

        return new BallotStyleResolutionDto(
            $inputs->electionId, $precinctId, $cluster->clusteredPrecinctId, $styleId,
            $inputs->obtHash, $inputs->pop->hash(), $inputs->rules->hash(), $inputs->candidates->hash(), $mode,
            $cluster->pollingPlace->derivedReference ?? $cluster->pollingPlace->comelecId ?? $cluster->pollingPlace->name,
        );
    }
}
