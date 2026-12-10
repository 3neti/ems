<?php

namespace App\Ems\Authoring;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class SinipianVoting
{
    public function __construct(private readonly RecordSinipianOpening $opening) {}

    public function verifyOpening(?string $id, string $operator): void
    {
        abort_unless(is_string($id) && Str::isUuid($id), 409, 'Record a verified demo opening first.');
        $journal = Storage::disk('local')->get("ems/restricted-ceremony-journal/{$id}.enc");
        abort_unless(is_string($journal), 409, 'Opening attestation unavailable.');
        $record = json_decode(Crypt::decryptString($journal), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($record['id'] === $id && $record['action'] === 'polls.open'
            && $record['mode'] === 'demonstration' && $record['election_id'] === '2025NLE'
            && $record['cluster_id'] === '10270021' && $record['ems_operator_id'] === $operator
            && $record['zero_report'] === $this->opening->evidence()
            && $record['fts_seal_sha256'] === hash_file('sha256', config('ems.sinipian_rehearsal_root').'/fts/simulated-seal.json'),
            409, 'Opening evidence does not match the verified precinct.');
    }

    public function issue(array $state): string
    {
        $success = Storage::disk('local')->makeDirectory('ems/sinipian-voting/'.$state['id']);
        abort_unless($success, 503, 'Could not create the private exercise directory.');
        $output = $this->worker('issue', $state);
        abort_unless(preg_match('/Private demo control number: ([0-9]{6})/', $output, $match) === 1, 503, 'Control number was not issued.');

        return $match[1];
    }

    public function redeem(array $state, string $number): bool
    {
        $hash = file_get_contents($this->directory($state).'/.control');
        if (! is_string($hash) || ! password_verify($number, $hash)) {
            return false;
        }
        $this->worker('open', $state, [$this->serial($state)], $number.PHP_EOL);

        return true;
    }

    public function ballot(array $state): string
    {
        return $this->directory($state).'/blank-ballot.pdf';
    }

    public function spoil(array $state, string $openingId, string $operator, array $officer): void
    {
        $id = (string) Str::uuid();
        $entry = [
            'schema' => 'sinipian-spoil-attestation.v1',
            'id' => $id,
            'action' => 'ballot.spoil_reissue',
            'mode' => 'demonstration',
            'opening_id' => $openingId,
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'spoiled_serial' => $this->serial($state),
            'replacement_serial' => $this->serial(array_replace($state, ['attempt' => 2])),
            'recorded_at' => now()->toIso8601String(),
            'ems_operator_id' => $operator,
            'declared_full_name' => $officer['full_name'],
            'declared_role' => $officer['role'],
            'mobile_number' => $officer['mobile'],
            'identity_status' => 'self_declared_unverified',
        ];
        abort_unless(Storage::disk('local')->put("ems/restricted-ceremony-journal/{$id}.enc",
            Crypt::encryptString(json_encode($entry, JSON_THROW_ON_ERROR)), 'private'), 503, 'Spoil attestation could not be recorded.');
    }

    public function accept(array $state, UploadedFile $pdf): array
    {
        $receipt = $this->directory($state).'/acceptance-receipt.json';
        if (! is_file($receipt)) {
            $this->worker('accept', $state, [$pdf->getRealPath(), $this->serial($state)]);
        }
        $data = json_decode(file_get_contents($receipt), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($data['ballot_serial'] === $this->serial($state), 503);

        return $data;
    }

    public function scan(array $state): array
    {
        $id = bin2hex(random_bytes(16));
        $this->worker('scan', $state, [$state['closure']['certificate_sha256'], $id]);
        $path = $this->directory($state)."/scan-{$id}.json";
        abort_unless(is_readable($path), 503, 'The scan report was not saved.');
        $report = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($report['close_certificate_sha256'] === $state['closure']['certificate_sha256'], 409, 'The scan report does not match the closed ledger.');

        return [
            'reference' => $id,
            'sha256' => hash_file('sha256', $path),
            'reconciled' => $report['reconciled'],
            'accepted' => $report['accepted_count'],
            'verified' => $report['scanned_count'],
            'events' => array_map(fn (array $event) => [
                'serial' => $event['ballot_serial'],
                'classification' => $event['classification'],
            ], $report['events']),
            'tally' => $report['reconciled'] ? $report['provisional_tally'] : [],
        ];
    }

    public function generateReturn(array $state): array
    {
        $scan = $state['scan'] ?? [];
        abort_unless(($scan['reconciled'] ?? false) && isset($scan['sha256']), 409, 'Run a verified scan tally first.');
        $id = bin2hex(random_bytes(16));
        $this->worker('return', $state, [$state['closure']['certificate_sha256'], $scan['reference'], $scan['sha256'], $id]);
        $proof = json_decode(file_get_contents($this->directory($state)."/return-{$id}/read-back.json"), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($proof['source_scan_sha256'] === $scan['sha256'] && $proof['read_back']['truth_signature_valid'] === true, 503);

        return ['reference' => $id, 'pdf_sha256' => $proof['pdf_sha256'], 'return_sha256' => $proof['return_sha256'],
            'qr_parts' => $proof['qr_parts'], 'source_scan_sha256' => $scan['sha256']];
    }

    public function returnPdf(array $state): string
    {
        $record = $state['election_return'] ?? [];
        abort_unless(isset($record['reference']) && $record['source_scan_sha256'] === ($state['scan']['sha256'] ?? null), 404);
        $path = $this->directory($state).'/return-'.$record['reference'].'/election-return.pdf';
        abort_unless(is_file($path) && hash_file('sha256', $path) === $record['pdf_sha256'], 409, 'Verified Election Return PDF changed.');

        return $path;
    }

    public function attestReturn(array $state, string $operator, array $officer, mixed $reference): string
    {
        $return = $state['election_return'] ?? [];
        abort_unless(is_string($reference) && preg_match('/\A[a-f0-9]{32}\z/', $reference) === 1
            && $reference === ($return['reference'] ?? null) && ($state['scan']['reconciled'] ?? false),
            409, 'Review the current verified Election Return first.');
        $this->returnPdf($state);
        $directory = $this->directory($state);
        $proof = json_decode(file_get_contents($directory."/return-{$reference}/read-back.json"), true, flags: JSON_THROW_ON_ERROR);
        abort_unless(($proof['read_back']['truth_signature_valid'] ?? false)
            && $proof['read_back']['election_id'] === '2025NLE' && $proof['read_back']['precinct_id'] === '10270021'
            && $proof['pdf_sha256'] === $return['pdf_sha256'] && $proof['return_sha256'] === $return['return_sha256']
            && $proof['source_scan_sha256'] === $state['scan']['sha256']
            && $proof['read_back']['accepted_ballots'] === $state['scan']['accepted']
            && $proof['read_back']['candidate_code_totals'] === $state['scan']['tally']
            && hash_file('sha256', $directory.'/scan-'.$state['scan']['reference'].'.json') === $state['scan']['sha256']
            && hash_file('sha256', $directory.'/worm/closure/election-close.json') === $state['closure']['certificate_sha256'],
            409, 'Verified Election Return evidence changed.');
        $entry = [
            'schema' => 'sinipian-election-return-attestation.v1',
            'id' => $reference,
            'action' => 'election_return.attest',
            'mode' => 'demonstration',
            'opening_id' => $state['opening'],
            'voting_run_id' => $state['id'],
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'close_certificate_sha256' => $state['closure']['certificate_sha256'],
            'scan_sha256' => $state['scan']['sha256'],
            'return_sha256' => $return['return_sha256'],
            'pdf_sha256' => $return['pdf_sha256'],
            'ems_operator_id' => $operator,
            'declared_full_name' => $officer['full_name'],
            'declared_role' => $officer['role'],
            'mobile_number' => $officer['mobile'],
            'identity_status' => 'self_declared_unverified',
        ];
        $disk = Storage::disk('local');
        $journal = "ems/restricted-ceremony-journal/return-{$reference}.enc";
        if ($disk->exists($journal)) {
            $previous = json_decode(Crypt::decryptString($disk->get($journal)), true, flags: JSON_THROW_ON_ERROR);
            unset($previous['recorded_at']);
            abort_unless($previous === $entry, 409, 'A different attestation is already recorded for this Return.');
        } else {
            abort_unless($disk->put($journal, Crypt::encryptString(json_encode($entry + ['recorded_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)), 'private'),
                503, 'Election Return attestation could not be recorded.');
        }

        return $reference;
    }

    public function handoffReturn(array $state, string $operator): array
    {
        $return = $state['election_return'] ?? [];
        $reference = $return['attestation_receipt'] ?? null;
        abort_unless(is_string($reference) && $reference === $return['reference']
            && preg_match('/\A[a-f0-9]{32}\z/', $reference) === 1, 409, 'Attest to the verified Election Return first.');
        $this->returnPdf($state);
        $journal = Storage::disk('local')->get("ems/restricted-ceremony-journal/return-{$reference}.enc");
        abort_unless(is_string($journal), 409, 'Return attestation is unavailable.');
        $record = json_decode(Crypt::decryptString($journal), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($record['action'] === 'election_return.attest' && $record['id'] === $reference
            && $record['voting_run_id'] === $state['id'] && $record['ems_operator_id'] === $operator
            && $record['pdf_sha256'] === $return['pdf_sha256'] && $record['return_sha256'] === $return['return_sha256']
            && $record['scan_sha256'] === $state['scan']['sha256']
            && $record['close_certificate_sha256'] === $state['closure']['certificate_sha256'], 409, 'Return attestation does not match the exercise.');
        $id = bin2hex(random_bytes(16));
        $this->worker('receive-return', $state, [$record['close_certificate_sha256'], $state['scan']['reference'],
            $record['scan_sha256'], $reference, $record['pdf_sha256'], $id]);
        $proof = json_decode(file_get_contents($this->directory($state)."/ccs-{$id}/receipt.json"), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($proof['receipt'] === $id && $proof['attestation_receipt'] === $reference
            && $proof['pdf_sha256'] === $record['pdf_sha256'] && $proof['read_back']['truth_signature_valid'] === true, 503);

        return ['receipt' => $id, 'cluster' => $proof['read_back']['precinct_id'],
            'accepted' => $proof['read_back']['accepted_ballots'], 'qr_parts' => $proof['qr_parts']];
    }

    public function serial(array $state): string
    {
        return 'SINIPIAN-VOTING-'.strtoupper(str_replace('-', '', $state['id'])).'-00'.$state['attempt'];
    }

    private function directory(array $state): string
    {
        return Storage::disk('local')->path('ems/sinipian-voting/'.$state['id'].'/'.$state['attempt']);
    }

    private function worker(string $mode, array $state, array $arguments = [], string $input = ''): string
    {
        $script = config('ems.sinipian_voting_worker');
        $source = config('ems.sinipian_voting_inputs');
        abort_unless(is_readable($script) && is_readable($source), 503, 'The demo ballot worker or vetted inputs are not mounted.');
        $siblingCli = preg_replace('/-fpm$/', '', PHP_BINARY);
        $php = config('ems.sinipian_voting_php') ?: (is_executable($siblingCli) ? $siblingCli : 'php');
        $environment = ['BALLOT_PDF_NODE' => config('ems.obt_node')];
        if (in_array($mode, ['scan', 'return', 'receive-return'], true)) {
            if ($path = config('ems.reference_demo.tool_path')) {
                $environment['PATH'] = $path;
            }
        }
        $result = Process::timeout(60)->env($environment)->input($input)->run([
            $php, $script, $mode, $source, $this->directory($state), ...$arguments,
        ]);
        abort_unless($result->successful(), $mode === 'accept' ? 422 : 503, $mode === 'accept'
            ? 'The ballot was not accepted. Check that it is a marked copy of the issued PDF.'
            : 'The local ballot worker did not complete.');

        return $result->output();
    }
}
