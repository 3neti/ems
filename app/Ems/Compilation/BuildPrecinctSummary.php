<?php

namespace App\Ems\Compilation;

use App\Ems\Inputs\VerifiedElectionInputs;
use LBHurtado\ProjectOfPrecincts\Data\ClusteredPrecinctDto;
use RuntimeException;

final class BuildPrecinctSummary
{
    public function execute(VerifiedElectionInputs $inputs, array $package): array
    {
        $selected = null;
        $matches = 0;
        $inspect = function (ClusteredPrecinctDto $cluster, array $location, string $mode) use ($package, &$selected, &$matches): void {
            $ids = array_map(static fn ($precinct): string => $precinct->precinctId, $cluster->precincts);
            if (! in_array($package['precinct_id'], $ids, true)) {
                return;
            }
            $matches++;
            if ($cluster->clusteredPrecinctId !== $package['clustered_precinct_id']) {
                return;
            }
            if ($selected !== null) {
                throw new RuntimeException('Compiled cluster identity is ambiguous in the POP snapshot.');
            }
            $selected = [
                'location' => $location,
                'mode' => $mode,
                'polling_place' => $cluster->pollingPlace->name,
                'registered_voters' => $cluster->registeredVoters,
                'constituent_precincts' => $ids,
                'source' => $cluster->source->toArray(),
            ];
        };

        foreach ($inputs->pop->document->regions as $region) {
            foreach ($region->provinces as $province) {
                foreach ($province->localities as $locality) {
                    foreach ($locality->barangays as $barangay) {
                        foreach ($barangay->clusteredPrecincts as $cluster) {
                            $inspect($cluster, ['Region' => $region->name, 'Province' => $province->name, 'City / municipality' => $locality->name, 'Barangay' => $barangay->name], 'domestic');
                        }
                    }
                }
            }
        }
        foreach ($inputs->pop->document->operationalGroups as $group) {
            foreach ($group->clusteredPrecincts as $cluster) {
                $inspect($cluster, ['Area' => $group->area, 'Post / group' => $group->postOrLabel], $group->mode);
            }
        }
        if ($selected === null) {
            throw new RuntimeException('Compiled precinct could not be reconciled to its POP location.');
        }

        $contests = [];
        foreach ($inputs->rules->toArray()['contests'] as $contest) {
            $candidates = [];
            foreach ($contest['candidate_codes'] as $code) {
                $candidate = $inputs->candidates->find($code);
                $candidates[] = ['code' => $code, 'name' => $candidate?->ballotName ?? $code];
            }
            $contests[] = ['code' => $contest['contest_code'], 'title' => $contest['title'], 'maximum_selections' => $contest['maximum_selections'], 'candidates' => $candidates];
        }

        return $selected + [
            'precinct_id' => $package['precinct_id'],
            'clustered_precinct_id' => $package['clustered_precinct_id'],
            'ballot_style_id' => $inputs->ballotStyleId,
            'matching_clusters' => $matches,
            'demonstration' => ($inputs->obtApproval['approval_status'] ?? '') === 'approved_demo' || ($inputs->ballotStyleId === 'STYLE-2025-DEMO' && $inputs->obtHash === str_repeat('a', 64)),
            'contests' => $inputs->obtContests === null ? $contests : array_map(static fn ($contest) => ['code' => $contest['contest_id']] + $contest, $inputs->obtContests),
            'pop_status' => $inputs->pop->status,
            'source_reference' => $inputs->pop->document->metadata->sourceReference,
        ];
    }
}
