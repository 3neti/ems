<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\CloseSinipianVoting;
use App\Ems\Authoring\RecordSinipianFtsSeal;
use App\Ems\Authoring\SinipianRetentionOffer;
use App\Ems\Authoring\SinipianVoting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EmsVotingController extends Controller
{
    public function show(Request $request, SinipianVoting $voting): Response
    {
        $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $state = $this->state($request, $opening);
        $code = $request->session()->get('ems.voting_control');

        return Inertia::render('Ems/Voting', [
            'opening' => $opening,
            'status' => $state['status'] ?? 'ready',
            'serial' => $state ? $voting->serial($state) : null,
            'receipt' => $state['receipt'] ?? null,
            'closure' => $state['closure'] ?? null,
            'scan' => ($state['status'] ?? null) === 'closed' ? ($state['scan'] ?? null) : null,
            'electionReturn' => ($state['status'] ?? null) === 'closed' ? ($state['election_return'] ?? null) : null,
            'returnUrl' => route('ems.workspace.voting.return', absolute: false),
            'reconciliationUrl' => route('ems.workspace.voting.reconciliation', absolute: false),
            'evidenceBundleUrl' => route('ems.workspace.voting.evidence-bundle', absolute: false),
            'control' => $state && $state['status'] === 'issued' && is_string($code) ? Crypt::decryptString($code) : null,
            'roles' => RecordSinipianFtsSeal::Roles,
            'workspaceUrl' => route('ems.workspace', absolute: false),
            'openingUrl' => route('ems.workspace.opening', absolute: false),
            'ballotUrl' => route('ems.workspace.voting.ballot', absolute: false),
            'actions' => collect(['issue', 'redeem', 'spoil', 'accept', 'close', 'scan', 'return', 'attest-return', 'handoff'])->mapWithKeys(fn (string $action) => [
                $action => route('ems.workspace.voting.store', ['action' => $action], false),
            ])->all(),
        ]);
    }

    public function electionReturn(Request $request, SinipianVoting $voting): BinaryFileResponse
    {
        $operator = $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $voting->verifyOpening($opening, $operator);
        $state = $this->state($request, $opening);
        abort_unless(($state['status'] ?? null) === 'closed', 404);

        return response()->file($voting->returnPdf($state), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function reconciliation(Request $request, SinipianVoting $voting, SinipianRetentionOffer $retention): JsonResponse
    {
        $operator = $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $voting->verifyOpening($opening, $operator);
        $state = $this->state($request, $opening);
        abort_unless(($state['status'] ?? null) === 'closed', 409);

        $report = $voting->reconciliation($state, $operator);

        return response()->json($report + ['retention_offer' => $retention->forReconciliation($report)], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function evidenceBundle(Request $request, SinipianVoting $voting): BinaryFileResponse
    {
        $operator = $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $voting->verifyOpening($opening, $operator);
        $state = $this->state($request, $opening);
        abort_unless(($state['status'] ?? null) === 'closed', 409);
        $path = $voting->evidenceBundle($state, $operator);

        return response()->download($path, 'sinipian-10270021-'.$state['election_return']['ccs']['receipt'].'.zip',
            ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }

    public function ballot(Request $request, SinipianVoting $voting): BinaryFileResponse
    {
        $operator = $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $voting->verifyOpening($opening, $operator);
        $state = $this->state($request, $opening);
        abort_unless(($state['status'] ?? null) === 'redeemed', 404);
        $path = $voting->ballot($state);
        abort_unless(is_readable($path), 404);

        return response()->download($path, 'sinipian-demo-ballot.pdf', ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, string $action, SinipianVoting $voting, CloseSinipianVoting $close): RedirectResponse
    {
        $operator = $this->requireDemo($request);
        $opening = $request->session()->get('ems.voting_opening_id');
        $voting->verifyOpening($opening, $operator);
        $state = $this->state($request, $opening);
        $status = $state['status'] ?? 'ready';
        $redirect = to_route('ems.workspace.voting', status: 303);
        if ($action === 'issue') {
            abort_unless(in_array($status, ['ready', 'spoiled'], true), 409);
            $state ??= ['id' => (string) Str::uuid(), 'attempt' => 1, 'opening' => $opening];
            $number = $voting->issue($state);
            $request->session()->flash('ems.voting_control', Crypt::encryptString($number));
            $state['status'] = 'issued';
        } elseif ($action === 'redeem') {
            abort_unless($status === 'issued', 409, 'The control number is no longer available.');
            $number = $request->input('control');
            if (! is_string($number) || preg_match('/\A[0-9]{6}\z/', $number) !== 1 || ! $voting->redeem($state, $number)) {
                return $redirect->withErrors(['control' => 'Enter the issued control number.']);
            }
            $request->session()->forget('ems.voting_control');
            $state['status'] = 'redeemed';
        } elseif (in_array($action, ['spoil', 'close', 'attest-return'], true)) {
            abort_unless(match ($action) {
                'attest-return' => $status === 'closed' && isset($state['election_return']),
                'close' => in_array($status, ['accepted', 'closed'], true),
                'spoil' => $status === 'redeemed' && $state['attempt'] === 1,
            }, 409);
            $validator = Validator::make($request->only('full_name', 'mobile', 'role', 'pin'), [
                'full_name' => ['required', 'string', 'max:150'],
                'mobile' => ['required', 'string', 'regex:/\A(?:09|\+639)[0-9]{9}\z/'],
                'role' => ['required', Rule::in(array_keys(RecordSinipianFtsSeal::Roles))],
                'pin' => ['required', 'string', 'regex:/\A[0-9]{4}\z/'],
            ]);
            if ($validator->fails()) {
                return $redirect->withErrors($validator);
            }
            $officer = $validator->validated();
            if (! hash_equals(substr($officer['mobile'], -4), $officer['pin'])) {
                return $redirect->withErrors(['pin' => 'The PIN must match the last four digits of the mobile number.']);
            }
            unset($officer['pin']);
            if (! str_starts_with($officer['mobile'], '+63')) {
                $officer['mobile'] = '+63'.substr($officer['mobile'], 1);
            }
            if ($action === 'close') {
                $state['closure'] = $close->execute($state, $opening, $operator, $officer);
                $state['status'] = 'closed';
            } elseif ($action === 'attest-return') {
                $state['election_return']['attestation_receipt'] = $voting->attestReturn($state, $operator, $officer, $request->input('return_reference'));
            } else {
                $voting->spoil($state, $opening, $operator, $officer);
                $state['attempt'] = 2;
                $state['status'] = 'spoiled';
            }
        } elseif ($action === 'scan') {
            abort_unless($status === 'closed', 409, 'Close Polls before scanning.');
            abort_if(isset($state['election_return']['attestation_receipt']), 409, 'The Election Return is already attested.');
            $state['scan'] = $voting->scan($state);
            unset($state['election_return']);
        } elseif ($action === 'return') {
            abort_unless($status === 'closed', 409, 'Close Polls before generating the Election Return.');
            abort_if(isset($state['election_return']['attestation_receipt']), 409, 'The Election Return is already attested.');
            $state['election_return'] = $voting->generateReturn($state);
        } elseif ($action === 'handoff') {
            abort_unless($status === 'closed' && isset($state['election_return']['attestation_receipt']), 409);
            $state['election_return']['ccs'] ??= $voting->handoffReturn($state, $operator);
        } else {
            abort_unless($action === 'accept' && $status === 'redeemed', 409);
            $validator = Validator::make($request->only('pdf'), ['pdf' => ['required', 'file', 'mimes:pdf', 'max:8192']]);
            if ($validator->fails()) {
                return $redirect->withErrors($validator);
            }
            try {
                $state['receipt'] = $voting->accept($state, $request->file('pdf'));
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 422) {
                    throw $exception;
                }

                return $redirect->withErrors(['pdf' => $exception->getMessage()]);
            }
            $state['status'] = 'accepted';
        }
        $request->session()->put('ems.voting_state', $state);

        return $redirect;
    }

    private function state(Request $request, ?string $opening): ?array
    {
        $state = $request->session()->get('ems.voting_state');

        return ($state['opening'] ?? null) === $opening ? $state : null;
    }

    private function requireDemo(Request $request): string
    {
        abort_unless(config('ems.access_mode') === 'named' && config('ems.election_id') === '2025NLE' && $request->user(), 404);

        return (string) $request->user()->getAuthIdentifier();
    }
}
