<?php

namespace App\Ems\Authoring;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LBHurtado\BallotPdf\Application\BuildElectionCloseCertificate;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemAcceptanceLedger;
use LBHurtado\BallotPdf\Support\CanonicalJson;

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
        $record = $this->returnAttestation($state, $operator);
        $reference = $record['id'];
        $id = bin2hex(random_bytes(16));
        $this->worker('receive-return', $state, [$record['close_certificate_sha256'], $state['scan']['reference'],
            $record['scan_sha256'], $reference, $record['pdf_sha256'], $id]);
        $proof = $this->evidence($this->directory($state)."/ccs-{$id}/receipt.json");
        abort_unless($proof['receipt'] === $id && $proof['attestation_receipt'] === $reference
            && $proof['pdf_sha256'] === $record['pdf_sha256'] && $proof['read_back']['truth_signature_valid'] === true, 503);

        return ['receipt' => $id, 'cluster' => $proof['read_back']['precinct_id'],
            'accepted' => $proof['read_back']['accepted_ballots'], 'qr_parts' => $proof['qr_parts']];
    }

    private function returnAttestation(array $state, string $operator): array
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

        return $record;
    }

    public function reconciliation(array $state, string $operator): array
    {
        $return = $state['election_return'] ?? [];
        $ccs = $return['ccs'] ?? [];
        $id = $ccs['receipt'] ?? '';
        abort_unless(preg_match('/\A[a-f0-9]{32}\z/', $id) === 1, 409, 'Complete simulated CCS handoff first.');
        $attestation = $this->returnAttestation($state, $operator);
        $root = $this->directory($state);
        $closeHash = $attestation['close_certificate_sha256'];
        $close = $this->evidence($root.'/worm/closure/election-close.json', $closeHash);
        $this->evidence($root.'/ledger/.closed.json', $closeHash);
        $ledger = new FilesystemAcceptanceLedger($root.'/ledger');
        $counts = $close['reconciliation'];
        $frozen = (new BuildElectionCloseCertificate)->execute('2025NLE', '10270021', $close['closed_at'], $ledger->records(),
            $close['tally_rules_hash'], $close['trust_roster_hash'], $counts);
        $scan = $this->evidence($root.'/scan-'.$state['scan']['reference'].'.json', $attestation['scan_sha256']);
        $returnRoot = $root.'/return-'.$return['reference'];
        $returnData = $this->evidence($returnRoot.'/election-return.json', $attestation['return_sha256']);
        $sender = $this->evidence($returnRoot.'/read-back.json');
        $receipt = $this->evidence($root."/ccs-{$id}/receipt.json");
        $decoded = $receipt['read_back'] ?? [];
        $tally = $scan['provisional_tally'];
        $received = $root."/ccs-{$id}/received-return.pdf";
        abort_unless($frozen->acceptedSerials === $close['accepted_serials'] && count($frozen->acceptedSerials) === $counts['accepted']
            && $frozen->castSetCommitment === $close['cast_set_commitment'] && $frozen->lastAcceptanceSequence === $close['last_acceptance_sequence']
            && $counts['issued'] === $counts['spoiled'] + $counts['accepted']
            && $scan['reconciled'] === true && $scan['close_certificate_sha256'] === $closeHash
            && $scan['accepted_count'] === $counts['accepted'] && $scan['scanned_count'] === $counts['accepted']
            && $returnData['close_certificate_sha256'] === $closeHash && $returnData['source_scan_sha256'] === $attestation['scan_sha256']
            && $returnData['tally'] === $tally && $returnData['accepted_ballots'] === $counts['accepted']
            && ($receipt['schema'] ?? null) === 'sinipian-demo-ccs-receipt.v1' && ($receipt['receipt'] ?? null) === $id
            && ($receipt['attestation_receipt'] ?? null) === $attestation['id'] && ($receipt['source_scan_sha256'] ?? null) === $attestation['scan_sha256']
            && ($receipt['return_sha256'] ?? null) === $attestation['return_sha256'] && ($receipt['pdf_sha256'] ?? null) === $attestation['pdf_sha256']
            && is_file($received) && hash_file('sha256', $received) === $attestation['pdf_sha256']
            && ($receipt['qr_parts'] ?? null) === $ccs['qr_parts'] && $decoded === ($sender['read_back'] ?? null)
            && ($decoded['truth_signature_valid'] ?? false) === true && $decoded['election_id'] === '2025NLE' && $decoded['precinct_id'] === '10270021'
            && $decoded['return_hash'] === $attestation['return_sha256']
            && $decoded['tally_hash'] === hash('sha256', CanonicalJson::encode($tally))
            && $decoded['candidate_code_totals'] === $tally && $decoded['accepted_ballots'] === $counts['accepted'],
            409, 'Post-handoff evidence does not reconcile.');
        $excluded = array_count_values(array_filter(array_column($scan['events'], 'classification'), static fn ($value) => $value !== 'verified'));

        return [
            'schema' => 'sinipian-post-handoff-reconciliation.v1', 'mode' => 'demonstration', 'status' => 'reconciled',
            'election_id' => '2025NLE', 'cluster_id' => '10270021',
            'ballots' => ['issued' => $counts['issued'], 'spoiled' => $counts['spoiled'], 'accepted' => $counts['accepted'], 'verified' => $scan['scanned_count']],
            'excluded_scans' => $excluded, 'tally' => $tally, 'qr_parts' => $receipt['qr_parts'],
            'references' => array_intersect_key($attestation, array_flip(['close_certificate_sha256', 'scan_sha256', 'return_sha256', 'pdf_sha256']))
                + ['attestation_receipt' => $attestation['id'], 'ccs_receipt' => $id],
            'not_tested' => ['physical_paper_read_back', 'live_ccs_transmission'],
        ];
    }

    private function evidence(string $path, ?string $hash = null): array
    {
        $bytes = is_readable($path) ? file_get_contents($path) : false;
        abort_unless(is_string($bytes) && ($hash === null || hash('sha256', $bytes) === $hash), 409, 'Reconciliation evidence is missing or changed.');
        $data = json_decode($bytes, true);
        abort_unless(is_array($data), 409, 'Invalid reconciliation evidence.');

        return $data;
    }

    public function evidenceBundle(array $state, string $operator): string
    {
        $report = $this->reconciliation($state, $operator);
        $references = $report['references'];
        $root = $this->directory($state);
        $receipt = $this->evidence($root.'/ccs-'.$references['ccs_receipt'].'/receipt.json');
        $pdf = file_get_contents($this->returnPdf($state));
        abort_unless(is_string($pdf) && hash('sha256', $pdf) === $references['pdf_sha256'], 409, 'Return PDF changed.');
        $close = $this->evidence($root.'/worm/closure/election-close.json', $references['close_certificate_sha256']);
        $returnData = $this->evidence($root.'/return-'.$references['attestation_receipt'].'/election-return.json', $references['return_sha256']);
        $files = [
            'election-close.json' => CanonicalJson::encode($close),
            'scan-summary.json' => CanonicalJson::encode([
                'source_scan_sha256' => $references['scan_sha256'], 'close_certificate_sha256' => $references['close_certificate_sha256'],
                'ballots' => $report['ballots'], 'excluded_scans' => $report['excluded_scans'], 'tally' => $report['tally'],
            ]),
            'election-return.json' => CanonicalJson::encode($returnData),
            'election-return.pdf' => $pdf,
            'ccs-receipt.json' => CanonicalJson::encode($receipt),
            'reconciliation.json' => CanonicalJson::encode($report),
            'README.txt' => "Sinipian rehearsal | cluster 10270021 | demonstration only\n\n"
                ."Extract this ZIP into a separate directory and run:\n  shasum -a 256 -c SHA256SUMS\n\n"
                ."Hashes check file integrity, not ZIP issuer identity. The scan summary omits individual scan records.\n"
                ."The Return PDF contains the tally and both Truth QR parts. The CCS receipt records its local read-back.\n"
                ."Physical paper read-back and live CCS transmission were not tested.\n",
        ];
        ksort($files, SORT_STRING);
        $manifest = '';
        foreach ($files as $name => $bytes) {
            $manifest .= hash('sha256', $bytes).'  '.$name."\n";
        }
        $files['SHA256SUMS'] = $manifest;
        abort_unless(class_exists(\ZipArchive::class), 503, 'ZIP export requires PHP ZIP support.');
        $path = tempnam(sys_get_temp_dir(), 'sinipian-zip-');
        abort_unless(is_string($path), 503, 'Could not create the evidence bundle.');
        try {
            $zip = new \ZipArchive;
            abort_unless($zip->open($path, \ZipArchive::OVERWRITE) === true, 503, 'Could not open the evidence bundle.');
            foreach ($files as $name => $bytes) {
                abort_unless($zip->addFromString($name, $bytes), 503, 'Could not add bundle evidence.');
            }
            abort_unless($zip->close(), 503, 'Could not finish the evidence bundle.');
        } catch (\Throwable $error) {
            unlink($path);
            throw $error;
        }

        return $path;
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
