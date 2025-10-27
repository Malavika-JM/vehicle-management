<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Import;
use App\Jobs\ProcessStaffVehicleImportJob;
use Illuminate\Support\Facades\Storage;

class ImportController extends Controller
{
    public function importStaffAndVehicleCSV(Request $request)
    {
        if (!$request->hasFile('file')) {
            return redirect()->back()->with('error', 'No file uploaded');
        }

        $uploadedFile = $request->file('file');
        $filename = time() . '_' . $uploadedFile->getClientOriginalName();

        // Folder for CSV files
        $csvDir = storage_path('app/imports');
        if (!is_dir($csvDir)) {
            mkdir($csvDir, 0775, true);
        }

        $uploadedFile->move($csvDir, $filename);

        // Create import record
        $import = Import::create([
            'user_id' => auth()->id() ?? null,
            'type' => 'csv',
            'file_name' => $filename,
            'status' => 'pending',
            'total_records' => 0,
            'successful_records' => 0,
            'failed_records' => 0,
            'error_message' => null,
        ]);

        // Dispatch job for batch processing
        ProcessStaffVehicleImportJob::dispatch($import->id, $filename);

        return redirect()->back()->with('success', 'CSV import started. Processing may take some time.');
    }
}