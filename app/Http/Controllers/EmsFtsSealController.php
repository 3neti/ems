<?php

namespace App\Http\Controllers;

use App\Ems\Authoring\RecordSinipianFtsSeal;
use App\Ems\Authoring\RecordSinipianOpening;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class EmsFtsSealController extends Controller
{
    public function show(Request $request, RecordSinipianFtsSeal $seal, RecordSinipianOpening $opening): Response
    {
        $this->requireDemonstration($request);
        $isOpening = $request->routeIs('ems.workspace.opening');

        return Inertia::render('Ems/FtsSeal', [
            'evidence' => $isOpening ? $opening->evidence() : $seal->evidence(),
            'isOpening' => $isOpening,
            'zeroReport' => $isOpening ? $request->session()->get('ems.opening_report') : null,
            'roles' => RecordSinipianFtsSeal::Roles,
            'receipt' => $isOpening ? null : $request->session()->get('ems.fts_receipt'),
            'submitUrl' => route($isOpening ? 'ems.workspace.opening.store' : 'ems.workspace.fts-seal.store', absolute: false),
            'workspaceUrl' => route('ems.workspace', absolute: false),
        ]);
    }

    public function store(Request $request, RecordSinipianFtsSeal $seal, RecordSinipianOpening $opening): RedirectResponse
    {
        $this->requireDemonstration($request);
        $isOpening = $request->routeIs('ems.workspace.opening.store');
        $destination = $isOpening ? 'ems.workspace.opening' : 'ems.workspace.fts-seal';
        $validator = Validator::make($request->only('full_name', 'mobile', 'role', 'pin'), [
            'full_name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'regex:/\A(?:09|\+639)[0-9]{9}\z/'],
            'role' => ['required', Rule::in(array_keys(RecordSinipianFtsSeal::Roles))],
            'pin' => ['required', 'string', 'regex:/\A[0-9]{4}\z/'],
        ], [
            'mobile.regex' => 'Enter a Philippine mobile number starting with 09 or +639.',
            'pin.regex' => 'Enter the four-digit PIN.',
        ]);
        if ($validator->fails()) {
            return to_route($destination, status: 303)->withErrors($validator);
        }
        $data = $validator->validated();
        if (! hash_equals(substr($data['mobile'], -4), $data['pin'])) {
            return to_route($destination, status: 303)->withErrors(['pin' => 'The PIN must match the last four digits of the mobile number.']);
        }
        $mobile = str_starts_with($data['mobile'], '+63') ? $data['mobile'] : '+63'.substr($data['mobile'], 1);
        $operator = (string) $request->user()->getAuthIdentifier();
        if ($isOpening) {
            $report = $opening->execute($data['full_name'], $mobile, $data['role'], $operator);
            $request->session()->put('ems.voting_opening_id', $report['id']);

            return to_route($destination, status: 303)->with('ems.opening_report', $report);
        }
        $id = $seal->execute($data['full_name'], $mobile, $data['role'], $operator);

        return to_route($destination, status: 303)->with('ems.fts_receipt', $id);
    }

    private function requireDemonstration(Request $request): void
    {
        abort_unless(config('ems.access_mode') === 'named' && config('ems.election_id') === '2025NLE' && $request->user(), 404);
    }
}
