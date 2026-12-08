<?php

namespace App\Ems\Authoring;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use RuntimeException;

final class AuthoringStore
{
    public function role(User $user, string $election): ?string
    {
        if (! $user->fresh()?->ems_active) {
            return null;
        }

        return DB::table('ems_memberships')->where('user_id', $user->id)->where('election_hash', hash('sha256', $election))->value('role');
    }

    public function authorize(User $user, string $election, string $operation): void
    {
        $role = $this->role($user, $election);
        $allowed = match ($operation) {
            'view', 'generate' => ['operator', 'reviewer', 'administrator'],
            'review' => ['reviewer', 'administrator'],
            'create', 'import' => ['administrator'],
            default => [],
        };
        abort_unless(in_array($role, $allowed, true), 403, 'Your election role does not permit this action.');
    }

    public function revision(string $id, bool $lock = false): object
    {
        $query = DB::table('ems_revisions')->where('id', $id);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($row, 404);
        $row->election_code = DB::table('ems_elections')->where('id', $row->election_id)->value('code');
        abort_unless($row->election_code === config('ems.election_id'), 404);

        return $row;
    }

    public function source(object $revision): object
    {
        return DB::table('ems_source_imports')->where('revision_id', $revision->id)->where('revision_version', $revision->version)->first()
            ?? throw new RuntimeException('Import a source for this revision first.');
    }

    public function assertBinding(array $binding, bool $allowPending = false): void
    {
        $revision = $this->revision($binding['revision_id']);
        $source = $this->source($revision);
        if ($revision->state !== 'validated' || $source->id !== $binding['source_id']
            || $this->revisionHash($revision) !== $binding['revision_sha256']
            || $this->sourceHash($source) !== $binding['source_record_sha256']
            || (int) $revision->version !== $binding['revision_version']
            || $source->sha256 !== $binding['source_sha256']
            || $revision->dependencies !== CanonicalJson::encode($binding['dependencies'])
            || hash('sha256', $source->source_bytes) !== $source->sha256) {
            throw new RuntimeException('Database revision no longer matches the OBT source binding.');
        }
        $run = DB::table('ems_generation_runs')->where('id', $binding['run_id'])->first();
        if (! $run || $run->revision_id !== $revision->id || $run->source_id !== $source->id
            || $run->bundle_id !== $binding['bundle_id']
            || ! in_array($run->status, $allowPending ? ['generating', 'generated'] : ['generated'], true)) {
            throw new RuntimeException('OBT generation record is not available.');
        }
    }

    public function event(User $user, string $election, string $action, array $details): void
    {
        DB::table('ems_authoring_events')->insert(['id' => (string) Str::uuid(), 'election_code' => $election, 'actor_id' => $user->id, 'action' => $action, 'details' => CanonicalJson::encode($details), 'created_at' => now()]);
    }

    public function revisionHash(object $revision): string
    {
        return hash('sha256', CanonicalJson::encode(['id' => $revision->id, 'election' => $revision->election_code, 'title' => $revision->title, 'date' => $revision->election_date, 'languages' => json_decode($revision->languages, true, 512, JSON_THROW_ON_ERROR), 'demonstration' => (bool) $revision->demonstration, 'version' => (int) $revision->version, 'dependencies' => json_decode($revision->dependencies, true, 512, JSON_THROW_ON_ERROR)]));
    }

    public function sourceHash(object $source): string
    {
        return hash('sha256', CanonicalJson::encode(['sha256' => $source->sha256, 'reference' => $source->source_reference, 'version' => $source->source_version, 'cluster' => $source->cluster_id, 'label' => $source->label]));
    }

    public function inputSet(object $revision): ?string
    {
        return json_decode($revision->dependencies, true, 512, JSON_THROW_ON_ERROR)['input_set'] ?? null;
    }
}
