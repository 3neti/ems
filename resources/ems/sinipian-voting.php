<?php

declare(strict_types=1);

use LBHurtado\BallotPdf\Application\FinalizeAndAcceptBallot;
use LBHurtado\BallotPdf\Contracts\BallotPayloadCodec;
use LBHurtado\BallotPdf\Contracts\PdfMaterializer;
use LBHurtado\BallotPdf\Domain\Ballot\BallotSession;
use LBHurtado\BallotPdf\Domain\Context\ContestDefinition;
use LBHurtado\BallotPdf\Domain\Context\ElectionContext;
use LBHurtado\BallotPdf\Domain\Stock\BallotSerial;
use LBHurtado\BallotPdf\Domain\Stock\BallotStock;
use LBHurtado\BallotPdf\Infrastructure\Signing\DeterministicPdfSignatureProvider;
use LBHurtado\BallotPdf\Infrastructure\Signing\DeterministicRecordSigner;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemAcceptanceLedger;
use LBHurtado\BallotPdf\Infrastructure\Storage\FilesystemWormStore;
use LBHurtado\BallotPdf\Support\CanonicalJson;
use LBHurtado\TruthQr\Contracts\CandidateCodes;
use LBHurtado\TruthQr\Contracts\SigningKeyProvider;
use LBHurtado\TruthQr\Contracts\TrustedPublicKeyResolver;
use LBHurtado\TruthQr\Core\CanonicalJson as TruthJson;
use LBHurtado\TruthQr\Crypto\Ed25519RecordSigner;
use LBHurtado\TruthQr\Crypto\SigningKey;
use LBHurtado\TruthQr\Election\BallotQrPayload;
use LBHurtado\TruthQr\Election\SignedBallotPayloadEnvelope;
use LBHurtado\TruthQr\Election\SignedBallotQrPayload;
use LBHurtado\TruthQr\Image\StandardQrCode;
use LBHurtado\TruthQr\Image\ZbarPngQrCodeDecoder;

require dirname(__DIR__, 2).'/vendor/autoload.php';

function requireProof(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function readProofJson(string $file): array
{
    return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
}

function writeProofFile(string $file, string $bytes): void
{
    $handle = fopen($file, 'xb');
    requireProof(is_resource($handle), 'Refusing to overwrite proof evidence.');
    try {
        requireProof(fwrite($handle, $bytes) === strlen($bytes), 'Incomplete evidence write.');
    } finally {
        fclose($handle);
    }
}

function proofRenderer(string ...$arguments): void
{
    $process = proc_open([getenv('BALLOT_PDF_NODE') ?: 'node', __DIR__.'/sinipian-voting.mjs', ...$arguments], [], $pipes);
    requireProof(is_resource($process) && proc_close($process) === 0, 'PDF proof renderer failed.');
}

[$mode, $reportPath, $root] = array_pad(array_slice($argv, 1), 3, '');
requireProof(PHP_SAPI === 'cli' && in_array($mode, ['issue', 'open', 'accept'], true) && $root !== '', 'Usage: issue|open|accept EMS-report.json run-directory [serial|marked.pdf] [serial]');
$report = readProofJson($reportPath);
$bundle = dirname($report['obt_pdf']);
$manifest = readProofJson($bundle.'/manifest.json');
$approval = readProofJson($bundle.'/approval.json');
$mapPath = $bundle.'/mapping.json';
$mapping = readProofJson($mapPath);
$style = readProofJson($bundle.'/style.json');
$obtHash = $manifest['obt_sha256'];
$mappingHash = $manifest['mapping_sha256'];
requireProof($report['cluster'] === '10270021' && $manifest['demonstration'] === true
    && $approval['status'] === 'approved_demo' && $approval['bundle_sha256'] === $report['approval']['bundle_sha256']
    && hash_file('sha256', $bundle.'/approval.json') === $report['approval']['approval_sha256']
    && hash_file('sha256', $report['obt_pdf']) === $obtHash && hash_file('sha256', $mapPath) === $mappingHash
    && count($mapping['fields']) === 254 && count($style['contests']) === 9, 'EMS OBT, mapping or approval mismatch.');
$bundleFiles = ['approval.json', 'manifest.json', 'mapping.json', 'obt.pdf', 'review-request.json', 'source.json', 'style.json'];
$bundleHashes = [];
foreach ($bundleFiles as $file) {
    $bundleHashes[$file] = hash_file('sha256', $bundle.'/'.$file);
}
$approvedFiles = $bundleHashes;
unset($approvedFiles['approval.json']);
requireProof(hash('sha256', CanonicalJson::encode($approvedFiles)) === $approval['bundle_sha256'], 'Approved review fingerprint does not match its files.');
requireProof(array_keys($report['packages']) === ['0066A', '0067A', '0068A'], 'Unexpected precinct package membership.');
foreach ($report['packages'] as $precinct => $record) {
    $package = readProofJson($record['artifact']);
    requireProof(hash_file('sha256', $record['artifact']) === $record['artifact_sha256'] && $package['obt_hash'] === $obtHash
        && $package['ballot_style_id'] === $style['ballot_style_id'] && $package['precinct_id'] === $precinct
        && $package['clustered_precinct_id'] === '10270021', 'EMS precinct package binding mismatch.');
}

if ($mode === 'issue') {
    requireProof(mkdir($root, 0700), 'Issue into a new private run directory.');
    $previous = basename($root) === '2' ? dirname($root).'/1/.control' : '';
    $previousHash = is_file($previous) ? file_get_contents($previous) : false;
    do {
        $number = (string) random_int(100000, 999999);
    } while (is_string($previousHash) && password_verify($number, $previousHash));
    writeProofFile($root.'/.control', password_hash($number, PASSWORD_DEFAULT));
    chmod($root.'/.control', 0600);
    echo "Private demo control number: {$number}", PHP_EOL;
    exit;
}

$sessionReference = $root.'/.session-opened';
if ($mode === 'open') {
    fwrite(STDERR, 'Demo control number: ');
    $number = trim((string) fgets(STDIN));
    requireProof(password_verify($number, file_get_contents($root.'/.control')), 'Invalid demo control number.');
    unset($number);
    $serial = $argv[4] ?? '';
    requireProof(preg_match('/\ASINIPIAN-VOTING-[A-F0-9]{32}-00[12]\z/', $serial) === 1, 'Invalid voting exercise serial.');
    proofRenderer('bind', $report['obt_pdf'], $mapPath, $root.'/blank-ballot.pdf', $serial);
    writeProofFile($sessionReference, $obtHash);
    exit;
}

requireProof(is_file($sessionReference) && file_get_contents($sessionReference) === $obtHash, 'Open this approved demo ballot with the issued control number first.');
requireProof(isset($argv[4]) && is_file($argv[4]), 'Provide a marked copy of the issued ballot.');
$serial = $argv[5] ?? '';
requireProof(preg_match('/\ASINIPIAN-VOTING-[A-F0-9]{32}-00[12]\z/', $serial) === 1, 'Invalid voting exercise serial.');
$fieldsPath = $root.'/'.'marked-fields-'.bin2hex(random_bytes(8)).'.json';
proofRenderer('read', $argv[4], $mapPath, $fieldsPath, $serial);
$marked = readProofJson($fieldsPath);
requireProof($marked !== [], 'Select at least one choice for this rehearsal.');
$context = new ElectionContext('2025NLE', '10270021', $style['ballot_style_id'], $mappingHash, 'pdf-authoritative');
$contests = $codeToContest = [];
foreach ($style['contests'] as $contest) {
    $id = $contest['contest_id'];
    $codes = array_column($contest['candidates'], 'code');
    $contests[$id] = new ContestDefinition($id, $contest['maximum_selections'], $codes);
    foreach ($codes as $code) {
        $codeToContest[$code] = $id;
    }
}
$candidateCodes = new class($codeToContest) implements CandidateCodes
{
    public function __construct(private array $mapping) {}

    public function codesForPayload(array $payload): array
    {
        return $payload['candidate_codes'];
    }

    public function selectionsForCodes(array $codes): array
    {
        $out = [];
        foreach ($codes as $code) {
            $out[$this->mapping[$code]][] = $code;
        }

        return $out;
    }

    public function codeTotalsForTally(array $tally): array
    {
        return array_merge(...array_values($tally));
    }

    public function tallyForCodeTotals(array $codeTotals): array
    {
        $out = [];
        foreach ($codeTotals as $code => $total) {
            $out[$this->mapping[$code]][$code] = $total;
        }

        return $out;
    }
};
$pair = sodium_crypto_sign_keypair();
$keys = new class($pair) implements SigningKeyProvider, TrustedPublicKeyResolver
{
    public function __construct(private string $pair) {}

    public function forRecord(string $purpose, string $electionId, string $precinctId): SigningKey
    {
        return new SigningKey('sinipian-demo-only', sodium_crypto_sign_secretkey($this->pair));
    }

    public function resolve(string $keyId, string $purpose, string $electionId, string $precinctId): ?string
    {
        return $keyId === 'sinipian-demo-only' && $electionId === '2025NLE' && $precinctId === '10270021' ? sodium_crypto_sign_publickey($this->pair) : null;
    }
};
$signed = new SignedBallotQrPayload(new BallotQrPayload(new TruthJson, $candidateCodes), new Ed25519RecordSigner($keys, $keys));
$codec = new class($signed) implements BallotPayloadCodec
{
    public function __construct(private SignedBallotQrPayload $signed) {}

    public function encode(array $payload): array
    {
        return [(new SignedBallotPayloadEnvelope)->wrap($this->signed->encode($payload))];
    }

    public function decode(array $scans): array
    {
        return $this->signed->decode((new SignedBallotPayloadEnvelope)->unwrap($scans[0]));
    }
};
$qr = new StandardQrCode(new ZbarPngQrCodeDecoder);
$materializer = new class($report['obt_pdf'], $mapPath, $root, $qr) implements PdfMaterializer
{
    public function __construct(private string $obt, private string $mapping, private string $root, private StandardQrCode $qr) {}

    public function materialize(array $payload, array $truthQrScans): string
    {
        $started = hrtime(true);
        $scratch = $this->root.'/materialize-'.bin2hex(random_bytes(4));
        mkdir($scratch, 0700);
        $paths = [];
        foreach ($truthQrScans as $index => $scan) {
            $paths[] = $path = $scratch.'/qr-'.$index.'.png';
            // This QR is scanned from PDF bytes, not from a printed page.
            writeProofFile($path, $this->qr->renderPng($scan));
        }
        writeProofFile($scratch.'/payload.json', CanonicalJson::encode($payload));
        proofRenderer('finalize', $this->obt, $this->mapping, $scratch.'/finalized.pdf', $scratch.'/payload.json', ...$paths);

        return file_get_contents($scratch.'/finalized.pdf');
    }
};
$store = new FilesystemWormStore($root.'/worm');
$ledger = new FilesystemAcceptanceLedger($root.'/ledger');
requireProof(! $ledger->isClosed() && $ledger->records() === [], 'Rehearsal ledger must start open at zero.');
$referenceSigner = new DeterministicRecordSigner;
$pdfSignature = new DeterministicPdfSignatureProvider;
$finalize = new FinalizeAndAcceptBallot($codec, $materializer, $pdfSignature, $referenceSigner, $ledger, $store);
$stock = new BallotStock(new BallotSerial($serial), $context, 'SINIPIAN-DEMO-OBT', $obtHash, $report['approval']['bundle_id'], $approval['bundle_sha256']);
$session = new BallotSession($serial, $stock, $contests, 'private-demo-control-authorized');
foreach ($candidateCodes->selectionsForCodes(array_column($marked, 'candidate_code')) as $contest => $choices) {
    $session->select($contest, $choices);
}
$record = $finalize->execute($session, $serial, gmdate(DATE_ATOM))['acceptance'];
writeProofFile($root.'/demo-public-key.txt', base64_encode(sodium_crypto_sign_publickey($pair)).PHP_EOL);
writeProofFile($root.'/acceptance-receipt.json', CanonicalJson::encode([
    'acceptance_id' => $record->acceptanceId,
    'ballot_serial' => $serial,
    'pdf_sha256' => $record->pdfSha256,
]));
