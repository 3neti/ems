<?php

namespace App\Http\Controllers;

use App\Ems\Compilation\CompilePrecinctPackage;
use App\Ems\Compilation\CompilePrecinctPackageBatch;
use App\Ems\Inputs\VerifyElectionInputs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmsCompilationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id')]);
    }

    public function preview(VerifyElectionInputs $verify): Response
    {
        try {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'inputs' => $verify->execute()->toArray()]);
        } catch (\Throwable $exception) {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'error' => $exception->getMessage()]);
        }
    }

    public function compile(Request $request, CompilePrecinctPackage $compile): Response
    {
        try {
            $artifact = $compile->execute((string) $request->string('precinct_id'), $request->input('ballot_style_id'));
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'result' => ['status' => 'compiled', 'compilation_hash' => $artifact->compilationHash, 'directory' => $artifact->directory, 'package' => $artifact->package]]);
        } catch (\Throwable $exception) {
            return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'error' => $exception->getMessage()]);
        }
    }

    public function batch(Request $request, CompilePrecinctPackageBatch $batch): Response
    {
        $ids = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $request->input('precinct_ids', '')) ?: [])));
        return Inertia::render('Ems/Compile', ['electionId' => config('ems.election_id'), 'batch' => $batch->execute($ids)]);
    }
}
