<?php

declare(strict_types=1);

use LBHurtado\BallotPdf\Domain\Context\ElectionContext;
use LBHurtado\BallotPdf\Infrastructure\Verification\ZbarPdfQrScanner;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use LBHurtado\TruthQr\Contracts\DocumentReferences;
use LBHurtado\TruthQr\Contracts\ElectionContext as TruthContext;
use LBHurtado\TruthQr\Contracts\SignatureProvider;
use LBHurtado\TruthQr\Core\CanonicalJson as TruthJson;
use LBHurtado\TruthQr\Election\ElectionReturnContestScopes;
use LBHurtado\TruthQr\Election\ElectionReturnPayloadEnvelope;
use LBHurtado\TruthQr\Election\ElectionReturnQrPayload;
use LBHurtado\TruthQr\Image\StandardQrCode;
use LBHurtado\TruthQr\Image\ZbarPngQrCodeDecoder;

[$closeHash, $scanId, $scanHash, $returnId] = array_pad(array_slice($argv, 4), 4, '');
foreach ([$scanId, $returnId] as $id) {
    requireProof(preg_match('/\A[a-f0-9]{32}\z/', $id) === 1, 'Invalid evidence reference.');
}
$scanFile = $root.'/scan-'.$scanId.'.json';
$closeFile = $root.'/worm/closure/election-close.json';
requireProof(is_file($scanFile) && hash_file('sha256', $scanFile) === $scanHash
    && is_file($closeFile) && hash_file('sha256', $closeFile) === $closeHash, 'Scan or closure evidence changed.');
$report = readProofJson($scanFile);
$source = $report['election_return'] ?? null;
requireProof($report['reconciled'] === true && $report['close_certificate_sha256'] === $closeHash
    && is_array($source) && $source['tally'] === $report['provisional_tally']
    && $source['eligible_ballot_count'] === $report['accepted_count']
    && $source['election_context'] === json_decode(CanonicalJson::encode($context->toArray()), true, flags: JSON_THROW_ON_ERROR),
    'Election Return requires a reconciled scan for the active precinct.');
$totals = $source['tally'];
ksort($totals, SORT_STRING);
$return = [
    'election_id' => $context->electionId, 'precinct_id' => $context->precinctId,
    'mapping_hash' => $mappingHash, 'mode' => 'demonstration', 'accepted_ballots' => $source['eligible_ballot_count'],
    'tally' => $totals, 'source_scan_sha256' => $scanHash, 'close_certificate_sha256' => $closeHash,
];
$bytes = CanonicalJson::encode($return);
$returnHash = hash('sha256', $bytes);
$tallyHash = hash('sha256', CanonicalJson::encode($totals));
$truthContext = new class($context) implements TruthContext
{
    public function __construct(private ElectionContext $context) {}

    public function activePrecinct(): array
    {
        return $this->context->toArray();
    }

    public function emlProfile(): string
    {
        return 'demo-reconciled-return-json.v1';
    }
};
$documents = new class($returnHash, $approval['bundle_sha256']) implements DocumentReferences
{
    public function __construct(private string $hash, private string $bundleHash) {}

    public function electionReturnReference(): array
    {
        return ['type' => 'election-return', 'id' => 'SINIPIAN-DEMO-ER', 'hash' => $this->hash,
            'asset_bundle_id' => 'SINIPIAN-DEMO', 'asset_bundle_hash' => $this->bundleHash];
    }
};
$receiving = $mode === 'receive-return';
$directory = $root.'/return-'.$returnId;
$expectedPdfHash = $argv[8] ?? '';
$receiveId = $argv[9] ?? '';
$trustedPublic = null;
if ($receiving) {
    requireProof(preg_match('/\A[a-f0-9]{32}\z/', $receiveId) === 1, 'Invalid CCS intake reference.');
    $proof = readProofJson($directory.'/read-back.json');
    requireProof($proof['read_back']['truth_signature_valid'] === true && $proof['pdf_sha256'] === $expectedPdfHash
        && $proof['source_scan_sha256'] === $scanHash && $proof['return_sha256'] === $returnHash, 'Demo sender proof does not match the attested package.');
    $trustedPublic = base64_decode($proof['read_back']['truth_signature']['public_key'], true);
    requireProof(is_string($trustedPublic) && strlen($trustedPublic) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, 'Demo sender key is missing.');
}
$signer = new class($trustedPublic) implements SignatureProvider
{
    private ?string $pair;

    public function __construct(private ?string $trustedPublic)
    {
        $this->pair = $trustedPublic === null ? sodium_crypto_sign_keypair() : null;
    }

    public function sign(string $bytes): array
    {
        requireProof($this->pair !== null, 'The CCS worker cannot sign the sender Return.');

        return ['public_key' => base64_encode(sodium_crypto_sign_publickey($this->pair)),
            'signature' => base64_encode(sodium_crypto_sign_detached($bytes, sodium_crypto_sign_secretkey($this->pair)))];
    }

    public function verify(string $bytes, array $signature): bool
    {
        $public = $this->trustedPublic ?? sodium_crypto_sign_publickey($this->pair);
        $signed = base64_decode($signature['signature'] ?? '', true);

        return ($signature['key_id'] ?? null) === 'sinipian-demo-return'
            && ($signature['public_key'] ?? null) === base64_encode($public)
            && is_string($signed) && strlen($signed) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($signed, $bytes, $public);
    }
};
$payload = new ElectionReturnQrPayload(new TruthJson, $candidateCodes, $documents, new ElectionReturnContestScopes, $truthContext, $signer);
$envelope = new ElectionReturnPayloadEnvelope;
if ($receiving) {
    $received = $root.'/ccs-'.$receiveId;
    requireProof(mkdir($received, 0700), 'Could not reserve CCS intake directory.');
    $pdf = $received.'/received-return.pdf';
    $receivedBytes = file_get_contents($directory.'/election-return.pdf');
    requireProof(is_string($receivedBytes) && hash('sha256', $receivedBytes) === $expectedPdfHash, 'Attested Return bytes changed.');
    writeProofFile($pdf, $receivedBytes);
} else {
    $parts = $envelope->wrap($payload->encode($context->toArray() + [
        'accepted_ballots' => $return['accepted_ballots'], 'rejected_ballots' => 0,
        'tally_hash' => $tallyHash, 'return_hash' => $returnHash,
        'tally' => $candidateCodes->tallyForCodeTotals($totals),
        'eml' => ['profile' => $truthContext->emlProfile(), 'scopes' => ['combined' => ['sha256' => $returnHash, 'signing_key_id' => 'sinipian-demo-return']]],
    ]));
    requireProof(mkdir($directory, 0700), 'Could not reserve Election Return evidence directory.');
    $qr = new StandardQrCode(new ZbarPngQrCodeDecoder);
    $images = [];
    foreach ($parts as $index => $part) {
        $images[] = $path = $directory.'/qr-'.$index.'.png';
        writeProofFile($path, $qr->renderPng($part, true));
    }
    writeProofFile($directory.'/election-return.json', $bytes);
    $pdf = $directory.'/election-return.pdf';
    proofRenderer('return', $directory.'/election-return.json', $mapPath, $pdf, ...$images);
}
$scans = (new ZbarPdfQrScanner)->scans($pdf);
requireProof(count($scans) === ($receiving ? $proof['qr_parts'] : count($parts)), 'Unexpected number of QR parts.');
$readBack = $payload->decode($envelope->reassemble($scans));
$actual = $readBack['candidate_code_totals'];
ksort($actual, SORT_STRING);
requireProof($readBack['truth_signature_valid'] && $readBack['election_id'] === $return['election_id']
    && $readBack['precinct_id'] === $return['precinct_id'] && $readBack['mapping_hash'] === $mappingHash
    && $readBack['return_hash'] === $returnHash && $readBack['tally_hash'] === $tallyHash
    && $readBack['accepted_ballots'] === $return['accepted_ballots'] && $actual === $totals,
    'Election Return QR read-back differs from the verified scan tally.');
writeProofFile($receiving ? $received.'/receipt.json' : $directory.'/read-back.json', CanonicalJson::encode([
    'pdf_sha256' => hash_file('sha256', $pdf), 'source_scan_sha256' => $scanHash,
    'qr_parts' => count($scans), 'return_sha256' => $returnHash, 'read_back' => $readBack,
] + ($receiving ? ['schema' => 'sinipian-demo-ccs-receipt.v1', 'receipt' => $receiveId, 'attestation_receipt' => $returnId] : [])));
