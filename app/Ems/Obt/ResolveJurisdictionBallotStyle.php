<?php

namespace App\Ems\Obt;

use App\Ems\Contracts\JurisdictionLookup;
use App\Ems\Contracts\JurisdictionStyleResolver;
use LBHurtado\BallotPdf\Domain\Obt\ObtDefinition;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Contracts\JurisdictionContestResolver;
use LBHurtado\ElectionRules\Domain\Jurisdiction\JurisdictionConfiguration;
use LBHurtado\ProjectOfPrecincts\Data\ProjectOfPrecinctsSnapshotDto;

final readonly class ResolveJurisdictionBallotStyle implements JurisdictionStyleResolver
{
    public function __construct(private JurisdictionLookup $lookup, private JurisdictionContestResolver $resolver) {}

    public function resolve(ProjectOfPrecinctsSnapshotDto $pop, CandidateRegistry $candidates, JurisdictionConfiguration $configuration, string $clusterId, string $label, bool $allowDemonstration = false): ResolvedObtStyle
    {
        $election = $pop->document->metadata->electionId;
        if ($candidates->electionId !== $election) {
            throw new \InvalidArgumentException('Candidate registry election mismatch.');
        }
        // Verify every declared assignment exists in this exact approved snapshot.
        $popClusters = [];
        foreach ($pop->document->clusteredPrecincts() as $cluster) {
            $popClusters[$cluster->clusteredPrecinctId] = ($popClusters[$cluster->clusteredPrecinctId] ?? 0) + 1;
        }
        foreach ($configuration->assignments->assignments as $assignment) {
            if (($popClusters[$assignment->clusterId] ?? 0) !== 1) {
                throw new \InvalidArgumentException('Assignment references an unknown or ambiguous POP cluster.');
            }
        }
        $this->lookup->cluster($pop, $clusterId);
        $membership = $configuration->assignments->forCluster($clusterId);
        $mode = 'domestic';
        foreach ($pop->document->operationalGroups as $group) {
            foreach ($group->clusteredPrecincts as $cluster) {
                if ($cluster->clusteredPrecinctId === $clusterId) {
                    $mode = $group->mode;
                }
            }
        }
        if ($membership->mode !== $mode) {
            throw new \InvalidArgumentException('Assignment voting mode does not match POP.');
        }
        $applicable = $this->resolver->resolve($configuration->assignments, $election, $pop->hash(), $clusterId, $configuration->contests, $configuration->assignments->source, $allowDemonstration);
        $contests = [];
        foreach ($applicable as $contest) {
            $rows = [];
            foreach ($contest->rule->candidateCodes as $code) {
                $candidate = $candidates->find($code);
                if ($candidate === null || ! $candidate->isEligible() || $candidate->officeCode !== $contest->rule->contestCode) {
                    throw new \InvalidArgumentException('Unknown, ineligible or incompatible candidate: '.$code);
                }
                if (($contest->jurisdictionType === 'locality' && $candidate->localityCode !== $contest->jurisdictionId)
                    || (in_array($contest->jurisdictionType, ['legislative_district', 'councilor_district'], true) && $candidate->districtCode !== $contest->jurisdictionId)) {
                    throw new \InvalidArgumentException('Candidate jurisdiction mismatch: '.$code);
                }
                $rows[] = ['code' => $code, 'name' => $candidate->ballotName];
            }
            $contests[] = ['contest_id' => $contest->contestId, 'title' => $contest->rule->title, 'maximum_selections' => $contest->rule->maximumSelections, 'candidates' => $rows];
        }
        $evidence = ['election_id' => $election, 'pop_snapshot_sha256' => $pop->hash(), 'candidate_registry_sha256' => $candidates->hash(), 'jurisdiction_configuration_sha256' => $configuration->hash(), 'jurisdiction_source' => $configuration->assignments->source->toArray(), 'rendering_profile' => 'obt-acroform-a4.v1'];
        $styleHash = hash('sha256', CanonicalJson::encode(['evidence' => $evidence, 'label' => $label, 'contests' => $contests]));

        return new ResolvedObtStyle(new ObtDefinition($election, 'STYLE-'.$styleHash, $label, $contests, $configuration->assignments->source->status === 'reviewed_demo'), $evidence);
    }
}
