<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Ouvrier;
use App\Services\DocumentGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function index()
    {
        $employees = Ouvrier::orderBy('full_name')->get();
        return view('pages.recrutement.index', compact('employees'));
    }

    public function generate(Request $request)
    {
        // Generating many PDFs needs more time and memory than the defaults
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $request->validate([
            'start_date'     => ['required', 'date'],
            'end_date'       => ['required', 'date', 'after_or_equal:start_date'],
            'signature_date' => ['nullable', 'date'],
            'price_per_day'  => ['required', 'numeric', 'min:1'],
            'working_days'   => ['required', 'integer', 'min:1', 'max:31'],
            'employee_ids'   => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['exists:ouvriers,id'],
        ], [
            'start_date.required'     => 'La date de début est obligatoire.',
            'end_date.required'       => 'La date de fin est obligatoire.',
            'end_date.after_or_equal' => 'La date de fin doit être après la date de début.',
            'price_per_day.required'  => 'Le prix par jour est obligatoire.',
            'price_per_day.min'       => 'Le prix doit être supérieur à 0.',
            'working_days.required'   => 'Le nombre de jours est obligatoire.',
            'working_days.integer'    => 'Le nombre de jours doit être un entier.',
            'working_days.min'        => 'Le nombre de jours doit être au moins 1.',
            'working_days.max'        => 'Le nombre de jours ne peut pas dépasser 31.',
            'employee_ids.required'   => 'Veuillez sélectionner au moins un employé.',
            'employee_ids.min'        => 'Veuillez sélectionner au moins un employé.',
        ]);

        $brut = $request->price_per_day * $request->working_days;
        $rcar = $brut * 0.06;
        $net  = $brut - $rcar;

        // 1) Save the generation
        DB::beginTransaction();
        try {
            $generation = Document::create([
                'start_date'     => $request->start_date,
                'end_date'       => $request->end_date,
                'signature_date' => $request->signature_date,
                'price_per_day'  => $request->price_per_day,
                'working_days'   => $request->working_days,
                'salaire_brut'   => $brut,
                'rcar'           => $rcar,
                'salaire_net'    => $net,
                'employee_count' => count($request->employee_ids),
                'created_by'     => Auth::id(),
            ]);

            $generation->ouvriers()->attach($request->employee_ids);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->withErrors([
                'general' => 'Erreur lors de l\'enregistrement. Veuillez réessayer.',
            ]);
        }

        // 2) Generate the file and keep it (one PDF, or a zip of PDF parts for many workers)
        try {
            $relative = (new DocumentGenerator())->generate(
                $generation,
                array_map('intval', $request->employee_ids)
            );
            $generation->update(['zip_filename' => basename($relative)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors([
                'general' => $e->getMessage() . ' (Session enregistrée #' . $generation->id . ')',
            ]);
        }

        $name = basename($relative);
        $mime = str_ends_with($name, '.zip') ? 'application/zip' : 'application/pdf';

        $response = Storage::disk('local')->download($relative, $name, ['Content-Type' => $mime]);

        // Tells the browser (loader) that the download has started
        $token = preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('dl_token'));
        if ($token !== '') {
            $response->headers->setCookie(cookie('dl_' . $token, '1', 1, '/', null, false, false));
        }

        return $response;
    }

    // ───────────────────────── History ─────────────────────────

    public function history()
    {
        $generations = Document::with(['creator:id,name', 'ouvriers:id,full_name'])
            ->latest()
            ->paginate(15);

        $generations->getCollection()->each(function ($g) {
            $rel    = $this->storedPath($g);
            $exists = $rel && Storage::disk('local')->exists($rel);

            $g->file_exists = $exists;
            $g->file_size   = $exists ? Storage::disk('local')->size($rel) : null;
            $g->file_ext    = $g->zip_filename ? strtoupper(pathinfo($g->zip_filename, PATHINFO_EXTENSION)) : null;
        });

        return view('pages.recrutement.history', compact('generations'));
    }

    public function download(Document $document)
    {
        $rel = $this->storedPath($document);

        abort_unless($rel && Storage::disk('local')->exists($rel), 404, 'Fichier introuvable.');

        return Storage::disk('local')->download($rel, basename($rel));
    }

    /**
     * Rebuild the file of an older generation whose file was not kept.
     * Uses the saved parameters and the CURRENT data of the workers.
     */
    public function regenerate(Document $document)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $ids = $document->ouvriers()
            ->orderBy('document_generation_ouvrier.id')
            ->pluck('ouvriers.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($ids)) {
            return back()->withErrors(['general' => 'Aucun ouvrier associé à cette génération.']);
        }

        try {
            $relative = (new DocumentGenerator())->generate($document, $ids);
            $document->update(['zip_filename' => basename($relative)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Fichier régénéré (génération #' . $document->id . ').');
    }

    public function destroy(Document $document)
    {
        Storage::disk('local')->deleteDirectory('generations/' . $document->id);
        $document->delete();

        return back()->with('success', 'Génération #' . $document->id . ' supprimée.');
    }

    private function storedPath(Document $document): ?string
    {
        return $document->zip_filename
            ? 'generations/' . $document->id . '/' . $document->zip_filename
            : null;
    }
}
