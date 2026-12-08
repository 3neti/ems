<?php

namespace App\Ems\Inputs;

use App\Ems\Contracts\ElectionInputVerifier;
use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Obt\ReviewObtWorkflow;
use Illuminate\Support\Facades\File;
use LBHurtado\CandidateRegistry\Application\CheckRuleSetCompatibility;
use LBHurtado\CandidateRegistry\Domain\Candidate;
use LBHurtado\CandidateRegistry\Domain\CandidateRegistry;
use LBHurtado\ElectionRules\Domain\ContestRule;
use LBHurtado\ElectionRules\Domain\ElectionRules;
use LBHurtado\PhilippineReferenceData\Contracts\ReferenceDatasetRepository;
use LBHurtado\PhilippineReferenceData\Infrastructure\JsonReferenceDatasetRepository;
use LBHurtado\ProjectOfPrecincts\Application\ApprovedProjectOfPrecincts;
use LBHurtado\ProjectOfPrecincts\Contracts\ProjectOfPrecinctsSnapshotRepository;
use LBHurtado\ProjectOfPrecincts\Infrastructure\Storage\FilesystemProjectOfPrecinctsSnapshotRepository;
use RuntimeException;

final class VerifyElectionInputs implements ElectionInputVerifier, ElectionSourceVerifier
{
    public function __construct(
        private ?ProjectOfPrecinctsSnapshotRepository $snapshots = null,
        private ?ReferenceDatasetRepository $references = null,
        private ?CheckRuleSetCompatibility $compatibility = null,
    ) {}

    public function execute(?string $electionId = null): VerifiedElectionInputs
    {
        $sources = $this->sources($electionId);
        $obt = $this->readJson((string) config('ems.obt_root')."/{$sources->electionId}/obt.json");
        if (($obt['election_id'] ?? null) !== $sources->electionId) {
            throw new RuntimeException('Input election identity mismatch.');
        }
        if (array_key_exists('approved_bundle_id', $obt)) {
            $approved = app(ReviewObtWorkflow::class)->inputs($obt['approved_bundle_id']);
            if ($approved->electionId !== $sources->electionId) {
                throw new RuntimeException('Approved OBT election identity mismatch.');
            }

            return $approved;
        }
        $obtHash = (string) ($obt['obt_sha256'] ?? '');
        if (! preg_match('/^[a-f0-9]{64}$/i', $obtHash)) {
            throw new RuntimeException('OBT manifest must contain a valid obt_sha256.');
        }
        $ballotStyleId = (string) ($obt['ballot_style_id'] ?? '');
        if ($ballotStyleId === '') {
            throw new RuntimeException('OBT manifest must contain ballot_style_id.');
        }

        return new VerifiedElectionInputs($sources->electionId, $sources->pop, $sources->rules, $sources->candidates, $obtHash, $ballotStyleId, $sources->referenceData);
    }

    public function sources(?string $electionId = null, ?string $inputSet = null): VerifiedElectionSources
    {
        $electionId ??= (string) config('ems.election_id');
        if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]*\z/', $electionId)) {
            throw new RuntimeException('Election identity must be a non-empty safe identifier.');
        }
        $pop = (new ApprovedProjectOfPrecincts($this->snapshots ?? new FilesystemProjectOfPrecinctsSnapshotRepository((string) config('ems.pop_root'))))->forElection($electionId);
        if ($pop->document->metadata->electionId !== $electionId) {
            throw new RuntimeException('POP election identity does not match configured election.');
        }

        $mount = $inputSet === null ? null : (config('ems.input_sets', [])[$inputSet] ?? null);
        if ($inputSet !== null && ($mount === null || $mount['election_id'] !== $electionId)) {
            throw new RuntimeException('The revision input set is unavailable for this election.');
        }
        $rulesRoot = $mount ? $mount['root'].'/rules' : config('ems.rules_root');
        $candidateRoot = $mount ? $mount['root'].'/candidates' : config('ems.candidate_root');
        $rulesData = $this->readJson($rulesRoot."/{$electionId}/rules.json");
        $candidateData = $this->readJson($candidateRoot."/{$electionId}/candidates.json");
        $reference = ($this->references ?? new JsonReferenceDatasetRepository((string) config('ems.reference_root')))->find((string) config('ems.reference_dataset'), (string) config('ems.reference_version'))
            ?? throw new RuntimeException('Configured geographic reference dataset is missing.');
        if (($rulesData['election_id'] ?? null) !== $electionId || ($candidateData['election_id'] ?? null) !== $electionId) {
            throw new RuntimeException('Input election identity mismatch.');
        }

        $rules = new ElectionRules($electionId, array_map(static fn (array $item): ContestRule => new ContestRule($item['contest_code'], $item['title'], (int) $item['maximum_selections'], array_values($item['candidate_codes'] ?? []), $item['scope'] ?? 'national', (int) ($item['display_order'] ?? 0)), $rulesData['contests'] ?? []), $rulesData['scope'] ?? 'national', $rulesData['schema_version'] ?? 'election-rules.v1');
        $candidates = new CandidateRegistry($electionId, array_map(static fn (array $item): Candidate => new Candidate($item['candidate_code'], $item['ballot_name'], $item['legal_name'], $item['office_code'], $item['party_code'] ?? null, $item['district_code'] ?? null, $item['locality_code'] ?? null, $item['source_reference'] ?? null, $item['status'] ?? 'active'), $candidateData['candidates'] ?? []), $candidateData['source_reference'] ?? 'candidate-registry', $candidateData['schema_version'] ?? 'candidate-registry.v1');
        $compatibility = ($this->compatibility ?? new CheckRuleSetCompatibility)->execute($candidates, $rules->toArray());
        if (! $compatibility->isCompatible()) {
            throw new RuntimeException('Election rules and candidate registry are incompatible: '.json_encode($compatibility->toArray(), JSON_THROW_ON_ERROR));
        }

        return new VerifiedElectionSources($electionId, $pop, $rules, $candidates, $reference, $inputSet);
    }

    /** @return array<string, mixed> */
    private function readJson(string $path): array
    {
        if (! File::exists($path)) {
            throw new RuntimeException("Required EMS input is missing: {$path}");
        }
        $data = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new RuntimeException("EMS input must be a JSON object: {$path}");
        }

        return $data;
    }
}
