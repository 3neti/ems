<?php

namespace App\Ems\Authoring;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class RecordSinipianOpening
{
    public function __construct(private readonly SinipianRehearsal $rehearsal) {}

    public function evidence(): array
    {
        $fts = $this->rehearsal->stage(1);
        $opening = $this->rehearsal->stage(2);
        $directory = config('ems.sinipian_rehearsal_root').'/fts/election-day/ledger';
        abort_unless(is_dir($directory) && is_readable($directory), 503, 'Election-day ledger unavailable.');
        abort_unless(scandir($directory) === ['.', '..'], 409, 'The election-day ledger must be empty before opening.');

        return [
            'verified' => $fts['verified'],
            'accepted' => $opening['accepted'],
            'votes' => 0,
            'serial_prefix' => $opening['serial_prefix'],
        ];
    }

    public function execute(string $fullName, string $mobile, string $role, string $operatorId): array
    {
        $evidence = $this->evidence();
        $id = (string) Str::uuid();
        $recordedAt = now()->toIso8601String();
        $entry = [
            'schema' => 'sinipian-opening-attestation.v1',
            'id' => $id,
            'mode' => 'demonstration',
            'action' => 'polls.open',
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'recorded_at' => $recordedAt,
            'ems_operator_id' => $operatorId,
            'declared_full_name' => $fullName,
            'declared_role' => $role,
            'mobile_number' => $mobile,
            'identity_status' => 'self_declared_unverified',
            'zero_report' => $evidence,
            'fts_seal_sha256' => hash_file('sha256', config('ems.sinipian_rehearsal_root').'/fts/simulated-seal.json'),
        ];
        $encrypted = Crypt::encryptString(json_encode($entry, JSON_THROW_ON_ERROR));
        abort_unless(Storage::disk('local')->put("ems/restricted-ceremony-journal/{$id}.enc", $encrypted, 'private'), 503, 'Unable to record the opening attestation.');

        return ['id' => $id, 'recorded_at' => $recordedAt] + $evidence;
    }
}
