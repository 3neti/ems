<?php

namespace App\Ems\Authoring;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use LBHurtado\BallotPdf\Application\BuildElectionCloseCertificate;
use LBHurtado\BallotPdf\Infrastructure\Signing\DeterministicRecordSigner;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemAcceptanceLedger;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemWormStore;
use LBHurtado\BallotPdf\Support\CanonicalJson;

final class CloseSinipianVoting
{
    public function __construct(private readonly SinipianVoting $voting) {}

    public function execute(array $state, string $opening, string $operator, array $officer): array
    {
        $serial = $this->voting->serial($state);
        $directory = dirname($this->voting->ballot($state));
        abort_unless(is_dir($directory.'/ledger') && is_dir($directory.'/worm')
            && is_file($directory.'/.session-opened') && is_file($directory.'/.control'), 409, 'Issued ballot evidence is incomplete.');
        $ledger = new FilesystemAcceptanceLedger($directory.'/ledger');
        $store = new FilesystemWormStore($directory.'/worm');
        $records = $ledger->records();
        abort_unless(count($records) === 1 && $ledger->recoveryReport()['stored_sequence'] === $records[0]->sequence, 409, 'The acceptance ledger does not reconcile.');
        $record = $records[0];
        $pdf = $store->pdf($serial);
        $manifest = $store->manifest($serial);
        $receipt = $state['receipt'];
        abort_unless($record->serial === $serial && $record->status === 'accepted'
            && ($record->context['election_id'] ?? null) === '2025NLE' && ($record->context['precinct_id'] ?? null) === '10270021'
            && $receipt['acceptance_id'] === $record->acceptanceId && $receipt['pdf_sha256'] === $record->pdfSha256
            && $pdf !== null && hash('sha256', $pdf) === $record->pdfSha256
            && $manifest?->hash() === $record->manifestSha256 && count(iterator_to_array($store->pdfs(), false)) === 1,
            409, 'Accepted ballot evidence does not reconcile.');

        $spoilId = null;
        if ($state['attempt'] === 2) {
            $first = dirname($directory).'/1';
            abort_unless(is_file($first.'/.control') && is_file($first.'/.session-opened')
                && ! file_exists($first.'/ledger') && ! file_exists($first.'/worm'), 409, 'Spoiled issuance has missing or conflicting evidence.');
            $spoilId = $this->spoilReference($state, $opening, $operator);
        }

        $inputs = config('ems.sinipian_voting_inputs');
        abort_unless(is_readable($inputs) && is_readable($directory.'/demo-public-key.txt'), 503, 'Close verification inputs are unavailable.');
        $approved = json_decode(file_get_contents($inputs), true, flags: JSON_THROW_ON_ERROR);
        $bundle = dirname($approved['obt_pdf']);
        $approval = json_decode(file_get_contents($bundle.'/approval.json'), true, flags: JSON_THROW_ON_ERROR);
        $approvedFiles = [];
        foreach (['manifest.json', 'mapping.json', 'obt.pdf', 'review-request.json', 'source.json', 'style.json'] as $file) {
            $approvedFiles[$file] = hash_file('sha256', $bundle.'/'.$file);
        }
        abort_unless($approval['status'] === 'approved_demo'
            && $approval['bundle_sha256'] === hash('sha256', CanonicalJson::encode($approvedFiles))
            && $approvedFiles['obt.pdf'] === file_get_contents($directory.'/.session-opened'), 409, 'Approved ballot context has changed.');
        $style = json_decode(file_get_contents($bundle.'/style.json'), true, flags: JSON_THROW_ON_ERROR);
        abort_unless($style['ballot_style_id'] === ($record->context['ballot_style_id'] ?? null), 409, 'Accepted ballot style has changed.');
        $key = base64_decode(trim(file_get_contents($directory.'/demo-public-key.txt')), true);
        abort_unless(is_string($key) && strlen($key) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 409, 'Invalid demo ballot key.');
        $counts = ['issued' => $state['attempt'], 'spoiled' => (int) ($spoilId !== null), 'accepted' => count($records)];
        abort_unless($counts['issued'] === $counts['spoiled'] + $counts['accepted'], 409, 'Issued ballot count does not reconcile.');

        $entry = [
            'schema' => 'sinipian-close-attestation.v1',
            'id' => $state['id'],
            'action' => 'polls.close',
            'mode' => 'demonstration',
            'opening_id' => $opening,
            'election_id' => '2025NLE',
            'cluster_id' => '10270021',
            'ems_operator_id' => $operator,
            'declared_full_name' => $officer['full_name'],
            'declared_role' => $officer['role'],
            'mobile_number' => $officer['mobile'],
            'identity_status' => 'self_declared_unverified',
            'accepted_serial' => $serial,
            'spoil_attestation_id' => $spoilId,
            'reconciliation' => $counts,
        ];
        $disk = Storage::disk('local');
        $journal = "ems/restricted-ceremony-journal/{$state['id']}.enc";
        if ($disk->exists($journal)) {
            $stored = $this->readEntry($journal);
            $closedAt = $stored['recorded_at'];
            unset($stored['recorded_at']);
            abort_unless($stored === $entry, 409, 'The close attestation differs from the recorded request.');
        } else {
            abort_if($ledger->isClosed(), 409, 'A closed ledger requires its original attestation.');
            $closedAt = now()->toIso8601String();
            abort_unless($disk->put($journal, Crypt::encryptString(json_encode($entry + ['recorded_at' => $closedAt], JSON_THROW_ON_ERROR)), 'private'),
                503, 'Close attestation could not be recorded.');
        }

        $certificate = (new BuildElectionCloseCertificate(new DeterministicRecordSigner))->execute(
            '2025NLE', '10270021', $closedAt, $records, hash('sha256', CanonicalJson::encode($style['contests'])),
            hash('sha256', $key), $counts + ['attestation_id' => $state['id'], 'mapping_sha256' => $approvedFiles['mapping.json']],
        );
        $certificatePath = $directory.'/worm/closure/election-close.json';
        if (is_file($certificatePath)) {
            abort_unless(hash_file('sha256', $certificatePath) === $certificate->hash(), 409, 'Existing close certificate does not match.');
        } else {
            abort_if($ledger->isClosed(), 409, 'The frozen ledger is missing its close certificate.');
            $store->commitCloseCertificate($certificate);
        }
        $ledger->close($certificate);
        abort_unless($ledger->isClosed() && hash_file('sha256', $directory.'/ledger/.closed.json') === $certificate->hash(),
            503, 'The ledger could not be frozen.');

        return $counts + ['certificate_id' => $certificate->certificateId, 'certificate_sha256' => $certificate->hash()];
    }

    private function spoilReference(array $state, string $opening, string $operator): string
    {
        $serial = $this->voting->serial($state);
        $previous = $this->voting->serial(array_replace($state, ['attempt' => 1]));
        $matches = [];
        foreach (Storage::disk('local')->files('ems/restricted-ceremony-journal') as $path) {
            $entry = $this->readEntry($path);
            if ($entry['action'] === 'ballot.spoil_reissue' && $entry['opening_id'] === $opening
                && $entry['mode'] === 'demonstration' && $entry['election_id'] === '2025NLE' && $entry['cluster_id'] === '10270021'
                && $entry['ems_operator_id'] === $operator && $entry['spoiled_serial'] === $previous && $entry['replacement_serial'] === $serial) {
                $matches[] = $entry['id'];
            }
        }
        abort_unless(count($matches) === 1, 409, 'A matching spoil attestation is required.');

        return $matches[0];
    }

    private function readEntry(string $path): array
    {
        return json_decode(Crypt::decryptString(Storage::disk('local')->get($path)), true, flags: JSON_THROW_ON_ERROR);
    }
}
