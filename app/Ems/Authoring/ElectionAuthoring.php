<?php

namespace App\Ems\Authoring;

use App\Ems\Contracts\ElectionSourceVerifier;
use App\Ems\Contracts\JurisdictionStyleResolver;
use App\Ems\Obt\GenerateReferenceBallotDemo;
use App\Ems\Obt\ReviewObtWorkflow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LBHurtado\BallotPdf\Domain\Obt\BallotDesignTemplate;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use LBHurtado\ElectionRules\Application\LoadJurisdictionConfiguration;
use RuntimeException;

final readonly class ElectionAuthoring
{
    public function __construct(private AuthoringStore $store, private ElectionSourceVerifier $sources, private JurisdictionStyleResolver $resolver) {}

    public function dependencies(?string $inputSet = null): array
    {
        return $this->sources->sources(inputSet: $inputSet)->dependencies();
    }

    public function create(User $user, array $data): string
    {
        $election = (string) config('ems.election_id');
        $this->store->authorize($user, $election, 'create');
        $data = validator($data, ['title' => 'required|string|max:200', 'election_date' => 'required|date_format:Y-m-d', 'languages' => 'required|array|min:1', 'languages.*' => 'required|string|max:30|distinct', 'demonstration' => 'required|boolean', 'input_set' => 'nullable|string|max:100'])->validate();
        $inputSet = $data['input_set'] ?? null;
        if ($inputSet !== null && ! $data['demonstration']) {
            throw new RuntimeException('A registered historical input set requires a demonstration revision.');
        }
        $dependencies = $this->dependencies($inputSet);
        if ($data['languages'] !== ['en']) {
            throw new RuntimeException('This renderer slice supports English only.');
        }

        return DB::transaction(function () use ($user, $election, $data, $dependencies): string {
            DB::table('ems_elections')->insertOrIgnore(['id' => (string) Str::uuid(), 'code' => $election, 'code_hash' => hash('sha256', $election)]);
            $row = DB::table('ems_elections')->where('code_hash', hash('sha256', $election))->lockForUpdate()->first();
            $previous = DB::table('ems_revisions')->where('election_id', $row->id)->orderByDesc('number')->first();
            $id = (string) Str::uuid();
            DB::table('ems_revisions')->insert(['id' => $id, 'election_id' => $row->id, 'parent_id' => $previous?->id, 'number' => ($previous?->number ?? 0) + 1, 'title' => $data['title'], 'election_date' => $data['election_date'], 'languages' => CanonicalJson::encode($data['languages']), 'demonstration' => $data['demonstration'], 'state' => 'draft', 'version' => 1, 'dependencies' => CanonicalJson::encode($dependencies), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->store->event($user, $election, 'revision.created', ['revision_id' => $id]);

            return $id;
        });
    }

    public function import(User $user, string $id, int $version, string $bytes, array $metadata): void
    {
        $metadata = validator($metadata, ['sha256' => 'required|regex:/\A[a-f0-9]{64}\z/', 'reference' => 'required|string|max:500', 'source_version' => 'required|string|max:100', 'cluster_id' => 'required|string|max:100', 'label' => 'required|string|max:200'])->validate();
        if (strlen($bytes) > 2 * 1024 * 1024 || ! mb_check_encoding($bytes, 'UTF-8') || hash('sha256', $bytes) !== $metadata['sha256']) {
            throw new RuntimeException('Source must be UTF-8, at most 2 MiB, and match the supplied SHA-256.');
        }
        DB::transaction(function () use ($user, $id, $version, $bytes, $metadata): void {
            $revision = $this->store->revision($id, true);
            $this->store->authorize($user, $revision->election_code, 'import');
            $this->assertDraft($revision, $version);
            $inputSet = $this->store->inputSet($revision);
            if ($inputSet !== null && (config('ems.input_sets', [])[$inputSet]['cluster_id'] ?? null) !== $metadata['cluster_id']) {
                throw new RuntimeException('The source cluster does not match the registered historical input set.');
            }
            DB::table('ems_source_imports')->insert(['id' => (string) Str::uuid(), 'revision_id' => $id, 'revision_version' => $version + 1, 'source_bytes' => $bytes, 'sha256' => $metadata['sha256'], 'source_reference' => $metadata['reference'], 'source_version' => $metadata['source_version'], 'cluster_id' => $metadata['cluster_id'], 'label' => $metadata['label'], 'imported_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ems_revisions')->where('id', $id)->update(['version' => $version + 1, 'updated_at' => now()]);
            $this->store->event($user, $revision->election_code, 'source.imported', ['revision_id' => $id, 'version' => $version + 1, 'sha256' => $metadata['sha256']]);
        });
    }

    public function validateSource(User $user, string $id, int $version, string $reference): bool
    {
        if (trim($reference) === '' || strlen($reference) > 500) {
            throw new RuntimeException('A review record reference is required (maximum 500 bytes).');
        }

        return DB::transaction(function () use ($user, $id, $version, $reference): bool {
            $revision = $this->store->revision($id, true);
            $this->store->authorize($user, $revision->election_code, 'review');
            $this->assertDraft($revision, $version);
            $source = $this->store->source($revision);
            $issues = [];
            try {
                $this->assertDependencies($revision);
                $configuration = (new LoadJurisdictionConfiguration)->fromJson($source->source_bytes, $source->sha256, $source->source_reference, $source->source_version, $revision->demonstration ? 'reviewed_demo' : 'approved');
                $inputs = $this->sources->sources(inputSet: $this->store->inputSet($revision));
                $this->resolver->resolve($inputs->pop, $inputs->candidates, $configuration, $source->cluster_id, $source->label, (bool) $revision->demonstration);
            } catch (\Throwable $exception) {
                $issues[] = $exception->getMessage();
            }
            DB::table('ems_validation_runs')->insert(['id' => (string) Str::uuid(), 'source_id' => $source->id, 'status' => $issues === [] ? 'validated' : 'rejected', 'issues' => CanonicalJson::encode($issues), 'reviewed_by' => $user->id, 'review_reference' => $reference, 'created_at' => now()]);
            if ($issues === []) {
                DB::table('ems_revisions')->where('id', $id)->update(['state' => 'validated', 'updated_at' => now()]);
            }
            $this->store->event($user, $revision->election_code, 'source.validated', ['revision_id' => $id, 'status' => $issues === [] ? 'validated' : 'rejected', 'issues' => $issues]);

            return $issues === [];
        });
    }

    public function generate(User $user, string $id, ?BallotDesignTemplate $design = null, bool $fullFaceDemo = false): string
    {
        [$revision, $source, $review, $runId, $bundleId] = DB::transaction(function () use ($user, $id, $design, $fullFaceDemo): array {
            $revision = $this->store->revision($id, true);
            $this->store->authorize($user, $revision->election_code, 'generate');
            if ($revision->state !== 'validated') {
                throw new RuntimeException('Validate the current source before generating an OBT.');
            }
            $this->assertDependencies($revision);
            $source = $this->store->source($revision);
            $reference = config('ems.reference_ballot_faces.'.$revision->election_code.'.'.$source->cluster_id);
            if ($fullFaceDemo && (! $revision->demonstration || ! isset($reference['input_set'])
                || $this->store->inputSet($revision) !== $reference['input_set'] || $design !== null)) {
                throw new RuntimeException('Full-face review is available only for the registered historical demonstration.');
            }
            $review = DB::table('ems_validation_runs')->where('source_id', $source->id)->where('status', 'validated')->first()
                ?? throw new RuntimeException('Validated source evidence is missing.');
            if (DB::table('ems_generation_runs')->where('revision_id', $id)->whereIn('status', ['generating', 'recovery_required'])->exists()) {
                throw new RuntimeException('A generation is already running or requires recovery inspection.');
            }
            $runId = (string) Str::uuid();
            $bundleId = bin2hex(random_bytes(32));
            DB::table('ems_generation_runs')->insert(['id' => $runId, 'revision_id' => $id, 'source_id' => $source->id, 'bundle_id' => $bundleId, 'status' => 'generating', 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->store->event($user, $revision->election_code, 'obt.generation_reserved', ['revision_id' => $id, 'run_id' => $runId, 'bundle_id' => $bundleId, 'bdt' => $fullFaceDemo ? app(GenerateReferenceBallotDemo::class)->choice() : $design?->identity()]);

            return [$revision, $source, $review, $runId, $bundleId];
        });
        try {
            $reviewer = User::findOrFail($review->reviewed_by);
            app(ReviewObtWorkflow::class)->generateReviewedSource($source->source_bytes,
                ['reference' => $source->source_reference, 'version' => $source->source_version, 'sha256' => $source->sha256, 'status' => $revision->demonstration ? 'reviewed_demo' : 'approved', 'reviewer' => $reviewer->name, 'review_reference' => $review->review_reference],
                $source->cluster_id, $source->label, ['revision_id' => $id, 'revision_sha256' => $this->store->revisionHash($revision), 'source_record_sha256' => $this->store->sourceHash($source), 'revision_version' => (int) $revision->version, 'source_id' => $source->id, 'source_sha256' => $source->sha256, 'run_id' => $runId, 'bundle_id' => $bundleId, 'dependencies' => json_decode($revision->dependencies, true, 512, JSON_THROW_ON_ERROR)], $bundleId, $revision->title, $design, $fullFaceDemo);
            DB::transaction(function () use ($runId, $user, $revision): void {
                DB::table('ems_generation_runs')->where('id', $runId)->update(['status' => 'generated', 'updated_at' => now()]);
                $this->store->event($user, $revision->election_code, 'obt.generated', ['run_id' => $runId]);
            });

            return $bundleId;
        } catch (\Throwable $exception) {
            DB::table('ems_generation_runs')->where('id', $runId)->update(['status' => 'recovery_required', 'error' => $exception->getMessage(), 'updated_at' => now()]);
            throw new RuntimeException('OBT generation failed; the run requires recovery inspection: '.$exception->getMessage(), 0, $exception);
        }
    }

    public function assertDependencies(object $revision): void
    {
        if ($revision->dependencies !== CanonicalJson::encode($this->dependencies($this->store->inputSet($revision)))) {
            throw new RuntimeException('Mounted package inputs changed; create a new working revision.');
        }
    }

    private function assertDraft(object $revision, int $version): void
    {
        if ($revision->state !== 'draft' || (int) $revision->version !== $version) {
            throw new RuntimeException('Revision is frozen or has changed. Refresh or create a new revision.');
        }
    }
}
