<?php

namespace App\Ems\Authoring;

use LBHurtado\TruthQr\Contracts\CandidateCodes;
use LBHurtado\TruthQr\Contracts\SigningKeyProvider;
use LBHurtado\TruthQr\Contracts\TrustedPublicKeyResolver;
use LBHurtado\TruthQr\Core\CanonicalJson;
use LBHurtado\TruthQr\Crypto\Ed25519RecordSigner;
use LBHurtado\TruthQr\Crypto\SigningKey;
use LBHurtado\TruthQr\Election\BallotQrPayload;
use LBHurtado\TruthQr\Election\SignedBallotPayloadEnvelope;
use LBHurtado\TruthQr\Election\SignedBallotQrPayload;
use RuntimeException;

final class SinipianRehearsal
{
    private const Pins = [
        'full/proof.json' => '7d5575d9b979f3792fac6a0c21919abe5aa815d5aad6616996fa0a5dbaf006f2',
        'full/scan-report.json' => '5cbd5493652a6d1574fe66bd4b68ca24a1ea37c04a24a9a5e96aab99037c6bb3',
        'full/voting-events.json' => '8ba953dea3e6eb7231ffaf740a984f0757eb8396b557db610d68da5425a71f62',
        'full/opening-reference.json' => '8503c2a73f80371e454b752536d70fdc926c5215a1f28b0d0c9060bf56e85510',
        'fts/simulated-seal.json' => 'bcacd27cc30ce6e69e54d573581d2ec8409ea6384d3de58f5a2d502c2430c3a8',
    ];

    public function stage(int $step): array
    {
        $proof = $this->json('full/proof.json');

        return match ($step) {
            0 => ['obtSha256' => $proof['obt_sha256'], 'precincts' => ['0066A', '0067A', '0068A']],
            1 => $this->testing(),
            2 => $this->opening(),
            3 => $this->json('full/voting-events.json'),
            4 => ['frozen' => $proof['accepted_count'], 'closeSha256' => $this->json('full/scan-report.json')['election_return']['close_certificate_sha256']],
            5 => ['scans' => $this->scanReplay($proof)],
            6 => ['accepted' => $proof['accepted_count'], 'parts' => $proof['return_qr_parts'], 'sha256' => hash_file('sha256', $this->returnPdf())],
            default => abort(404),
        };
    }

    public function returnPdf(): string
    {
        $proof = $this->json('full/proof.json');
        $path = $this->path('full/election-return.pdf');
        abort_unless(is_readable($path) && $proof['status'] === 'passed'
            && $proof['return_readback']['truth_signature_valid'] === true
            && hash_file('sha256', $path) === $proof['return_pdf_sha256'], 503, 'Verified Election Return unavailable.');

        return $path;
    }

    private function testing(): array
    {
        $seal = $this->json('fts/simulated-seal.json');
        $scan = $this->json('fts/scan-report.json', $seal['scan_report_sha256']);
        abort_unless($scan['reconciled'] && $scan['accepted_count'] === 10 && $seal['status'] === 'sealed_demo', 503);

        return ['verified' => $scan['accepted_count'], 'seal' => $seal['status']];
    }

    private function opening(): array
    {
        $record = $this->json('full/opening-reference.json');
        abort_unless($record['fts_seal_sha256'] === self::Pins['fts/simulated-seal.json'], 503);
        $opening = $this->json('fts/election-day/opening-report.json', $record['fts_opening_sha256']);
        abort_unless($opening['accepted'] === 0 && $opening['status'] === 'open_demo', 503);

        return $opening;
    }

    private function scanReplay(array $proof): array
    {
        $report = $this->json('full/scan-report.json');
        $return = $report['election_return'];
        $readBack = $proof['return_readback'];
        abort_unless($report['reconciled'] && $return['eligible_ballot_count'] === 565 && $readBack['accepted_ballots'] === 565, 503);
        $eligible = array_column($return['eligible_ballots'], null, 'ballot_serial');
        $codec = $this->codec(base64_decode($readBack['truth_signature']['public_key'], true));
        $envelope = new SignedBallotPayloadEnvelope;
        $totals = $seen = $events = [];
        foreach ($report['events'] as $event) {
            $serial = $event['ballot_serial'];
            abort_unless(is_string($serial) && preg_match('/^SINIPIAN-ELECTION-[0-9]{6}$/D', $serial) && isset($eligible[$serial]), 503);
            if ($event['classification'] === 'duplicate_exact') {
                abort_unless(isset($seen[$serial]), 503);
                $events[] = $event + ['codes' => []];

                continue;
            }
            abort_unless($event['classification'] === 'verified' && ! isset($seen[$serial]), 503);
            $record = $eligible[$serial];
            $manifest = $this->json("full/worm/manifest/{$serial}.json");
            abort_unless($manifest['ballot_serial'] === $serial && $manifest['status'] === 'accepted'
                && $manifest['pdf_sha256'] === $record['pdf_sha256'] && $manifest['payload_sha256'] === $record['payload_sha256']
                && count($manifest['truth_qr_scans']) === 1, 503);
            // The pinned strict scan report certifies exact scanned-QR/manifest agreement.
            $ballot = $codec->decode($envelope->unwrap($manifest['truth_qr_scans'][0]));
            abort_unless($ballot['paper_ballot_serial'] === $serial && $ballot['mapping_hash'] === $readBack['mapping_hash'], 503);
            $codes = $ballot['candidate_codes'];
            foreach ($codes as $code) {
                $totals[$code] = ($totals[$code] ?? 0) + 1;
            }
            $seen[$serial] = true;
            $events[] = $event + ['codes' => $codes];
        }
        ksort($totals, SORT_STRING);
        $returnTotals = $readBack['candidate_code_totals'];
        ksort($returnTotals, SORT_STRING);
        abort_unless(count($seen) === 565 && $totals === $return['tally'] && $totals === $returnTotals, 503);

        return $events;
    }

    private function codec(string $publicKey): SignedBallotQrPayload
    {
        $keys = new class($publicKey) implements SigningKeyProvider, TrustedPublicKeyResolver
        {
            public function __construct(private readonly string $publicKey) {}

            public function forRecord(string $purpose, string $electionId, string $precinctId): SigningKey
            {
                throw new RuntimeException('The rehearsal replay cannot sign.');
            }

            public function resolve(string $keyId, string $purpose, string $electionId, string $precinctId): ?string
            {
                return $keyId === 'sinipian-demo-only' && $purpose === 'election.ballot.v2'
                    && $electionId === '2025NLE' && $precinctId === '10270021' ? $this->publicKey : null;
            }
        };
        $codes = new class implements CandidateCodes
        {
            public function codesForPayload(array $payload): array
            {
                return $payload['candidate_codes'];
            }

            public function selectionsForCodes(array $codes): array
            {
                return [];
            }

            public function codeTotalsForTally(array $tally): array
            {
                return [];
            }

            public function tallyForCodeTotals(array $codeTotals): array
            {
                return [];
            }
        };

        return new SignedBallotQrPayload(new BallotQrPayload(new CanonicalJson, $codes), new Ed25519RecordSigner($keys, $keys));
    }

    private function path(string $relative): string
    {
        return config('ems.sinipian_rehearsal_root').'/'.$relative;
    }

    private function json(string $relative, ?string $hash = null): array
    {
        $path = $this->path($relative);
        abort_unless(is_readable($path), 503, 'Sinipian rehearsal evidence is not mounted.');
        $bytes = file_get_contents($path);
        $hash ??= self::Pins[$relative] ?? null;
        abort_unless($bytes !== false && ($hash === null || hash('sha256', $bytes) === $hash), 503, 'Sinipian rehearsal evidence failed its integrity check.');

        return json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    }
}
