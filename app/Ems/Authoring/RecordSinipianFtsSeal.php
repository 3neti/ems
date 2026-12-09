<?php

namespace App\Ems\Authoring;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class RecordSinipianFtsSeal
{
    public const Roles = ['chairperson' => 'Chairperson', 'poll_clerk' => 'Poll Clerk', 'member' => 'Member'];

    public function __construct(private readonly SinipianRehearsal $rehearsal) {}

    public function evidence(): array
    {
        $evidence = $this->rehearsal->stage(1);
        abort_unless($evidence['verified'] === 10 && $evidence['seal'] === 'sealed_demo', 503, 'FTS reconciliation is required.');

        return $evidence;
    }

    public function execute(string $fullName, string $mobile, string $role, string $operatorId): string
    {
        $evidence = $this->evidence();
        $id = (string) Str::uuid();
        $entry = [
            'schema' => 'sinipian-fts-attestation.v1',
            'id' => $id,
            'mode' => 'demonstration',
            'action' => 'fts.seal',
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'recorded_at' => now()->toIso8601String(),
            'ems_operator_id' => $operatorId,
            'declared_full_name' => $fullName,
            'declared_role' => $role,
            'mobile_number' => $mobile,
            'identity_status' => 'self_declared_unverified',
            'verified_fts_ballots' => $evidence['verified'],
            'fts_seal_sha256' => hash_file('sha256', config('ems.sinipian_rehearsal_root').'/fts/simulated-seal.json'),
        ];
        $encrypted = Crypt::encryptString(json_encode($entry, JSON_THROW_ON_ERROR));
        abort_unless(Storage::disk('local')->put("ems/restricted-ceremony-journal/{$id}.enc", $encrypted, 'private'), 503, 'Unable to record the attestation.');

        return $id;
    }
}
