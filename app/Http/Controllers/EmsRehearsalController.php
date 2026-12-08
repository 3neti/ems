<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\SinipianRehearsal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmsRehearsalController extends Controller
{
    public function show(Request $request, SinipianRehearsal $rehearsal): Response
    {
        $step = $this->step($request);

        return Inertia::render('Ems/Rehearsal', [
            'step' => $step, 'evidence' => $rehearsal->stage($step),
            'workspaceUrl' => route('ems.workspace', absolute: false),
            'advanceUrl' => route('ems.workspace.rehearsal.advance', absolute: false),
            'returnUrl' => $step === 6 ? route('ems.workspace.rehearsal.return', absolute: false) : null,
        ]);
    }

    public function advance(Request $request, SinipianRehearsal $rehearsal): RedirectResponse
    {
        $step = $this->step($request);
        if ($request->boolean('restart')) {
            $request->session()->forget('ems.sinipian_replay');
        } else {
            abort_unless($step < 6 && (string) $request->input('step') === (string) $step, 409);
            $rehearsal->stage($step + 1);
            $request->session()->put('ems.sinipian_replay', $step + 1);
        }

        return to_route('ems.workspace.rehearsal', status: 303);
    }

    public function electionReturn(Request $request, SinipianRehearsal $rehearsal): BinaryFileResponse
    {
        abort_unless($this->step($request) === 6, 404);

        return response()->file($rehearsal->returnPdf(), [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="sinipian-demonstration-election-return.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function step(Request $request): int
    {
        abort_unless(config('ems.access_mode') === 'named' && config('ems.election_id') === '2025NLE' && $request->user(), 404);

        return (int) $request->session()->get('ems.sinipian_replay', 0);
    }
}
