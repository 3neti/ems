<?php

namespace App\Ems\Inputs;

use LBHurtado\CandidateRegistry\Application\CheckRuleSetCompatibility;
use LBHurtado\CandidateRegistry\Domain\Candidate;
use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\ContestRule;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\ProjectOfPrecincts\Application\ApprovedProjectOfPrecincts;
use LBHurtado\ProjectOfPrecincts\Infrastructure\Storage\FilesystemProjectOfPrecinctsSnapshotRepository;
use LBHurtado\PhilippineReferenceData\Infrastructure\JsonReferenceDatasetRepository;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class VerifyElectionInputs
{
    public function execute(?string $electionId = null): VerifiedElectionInputs
    {
        $electionId ??= (string) config('ems.election_id');
        $pop = (new ApprovedProjectOfPrecincts(new FilesystemProjectOfPrecinctsSnapshotRepository((string) config('ems.pop_root'))))->forElection($electionId);
        if ($pop->document->metadata->electionId !== $electionId) throw new RuntimeException('POP election identity does not match configured election.');

        $rulesData = $this->readJson((string) config('ems.rules_root') . "/{$electionId}/rules.json");
        $candidateData = $this->readJson((string) config('ems.candidate_root') . "/{$electionId}/candidates.json");
        $obt = $this->readJson((string) config('ems.obt_root') . "/{$electionId}/obt.json");
        $reference = (new JsonReferenceDatasetRepository((string) config('ems.reference_root')))->find((string) config('ems.reference_dataset'), (string) config('ems.reference_version'))
            ?? throw new RuntimeException('Configured geographic reference dataset is missing.');
        if (($rulesData['election_id'] ?? null) !== $electionId || ($candidateData['election_id'] ?? null) !== $electionId || ($obt['election_id'] ?? null) !== $electionId) throw new RuntimeException('Input election identity mismatch.');

        $rules = new ElectionRules($electionId, array_map(static fn (array $item): ContestRule => new ContestRule($item['contest_code'], $item['title'], (int) $item['maximum_selections'], array_values($item['candidate_codes'] ?? []), $item['scope'] ?? 'national', (int) ($item['display_order'] ?? 0)), $rulesData['contests'] ?? []), $rulesData['scope'] ?? 'national', $rulesData['schema_version'] ?? 'election-rules.v1');
        $candidates = new CandidateRegistry($electionId, array_map(static fn (array $item): Candidate => new Candidate($item['candidate_code'], $item['ballot_name'], $item['legal_name'], $item['office_code'], $item['party_code'] ?? null, $item['district_code'] ?? null, $item['locality_code'] ?? null, $item['source_reference'] ?? null, $item['status'] ?? 'active'), $candidateData['candidates'] ?? []), $candidateData['source_reference'] ?? 'candidate-registry', $candidateData['schema_version'] ?? 'candidate-registry.v1');
        $compatibility = (new CheckRuleSetCompatibility())->execute($candidates, $rules->toArray());
        if (! $compatibility->isCompatible()) throw new RuntimeException('Election rules and candidate registry are incompatible: ' . json_encode($compatibility->toArray(), JSON_THROW_ON_ERROR));
        $obtHash = (string) ($obt['obt_sha256'] ?? '');
        if (! preg_match('/^[a-f0-9]{64}$/i', $obtHash)) throw new RuntimeException('OBT manifest must contain a valid obt_sha256.');
        $ballotStyleId = (string) ($obt['ballot_style_id'] ?? '');
        if ($ballotStyleId === '') throw new RuntimeException('OBT manifest must contain ballot_style_id.');

        return new VerifiedElectionInputs($electionId, $pop, $rules, $candidates, $obtHash, $ballotStyleId, $reference);
    }

    /** @return array<string, mixed> */
    private function readJson(string $path): array
    {
        if (! File::exists($path)) throw new RuntimeException("Required EMS input is missing: {$path}");
        $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) throw new RuntimeException("EMS input must be a JSON object: {$path}");
        return $data;
    }
}
