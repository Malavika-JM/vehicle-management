<?php

namespace App\Jobs;

use App\Models\Import;
use App\Models\Staff;
use App\Models\Vehicle;
use App\Models\QrCode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessStaffVehicleImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $importId;
    protected $filename;

    /**
     * Create a new job instance.
     */
    public function __construct($importId, $filename)
    {
        $this->importId = $importId;
        $this->filename = $filename;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        $import = Import::find($this->importId);
        if (!$import) {
            Log::error("Import record not found: {$this->importId}");
            return;
        }

        $filePath = storage_path('app/imports/' . $this->filename);
        if (!file_exists($filePath)) {
            $import->update([
                'status' => 'failed',
                'error_message' => 'File not found: ' . $filePath,
            ]);
            return;
        }

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            $import->update(['status' => 'failed', 'error_message' => 'Cannot open file.']);
            return;
        }

        $header = fgetcsv($handle);
        if (!$header) {
            $import->update(['status' => 'failed', 'error_message' => 'Invalid or empty header row.']);
            fclose($handle);
            return;
        }
        // ✅ Rename duplicate headers (slug → slug_1, slug_2, etc.)
        $uniqueHeader = [];
        foreach ($header as $column) {
            $original = $column;
            $i = 1;
            while (in_array($column, $uniqueHeader)) {
                $column = $original . '_' . $i;
                $i++;
            }
            $uniqueHeader[] = $column;
        }
        $header = $uniqueHeader;

        $total = $success = $failed = 0;
        $batchSize = 10;
        $batch = [];

        while (($row = fgetcsv($handle)) !== false) {
            $total++;
            if (count($row) !== count($header)) {
                $failed++;
                continue;
            }
            $rowData = array_combine($header, $row);
            $batch[] = $rowData;
            if (count($batch) === $batchSize) {
                $this->processBatch($batch, $success, $failed);
                $batch = [];
            }
        }
        if (!empty($batch)) {
            $this->processBatch($batch, $success, $failed);
        }
        fclose($handle);

        $import->update([
            'total_records' => $total,
            'successful_records' => $success,
            'failed_records' => $failed,
            'status' => 'completed',
        ]);

        Log::info("CSV Import #{$this->importId} finished. Success: $success, Failed: $failed.");
    }

    private function processBatch(array $batch, int &$success, int &$failed)
    {
        foreach ($batch as $row) {
            try {
                // Skip rows where registration number is missing
                if (!isset($row['registration_number']) || trim($row['registration_number']) === '') {
                    $failed++;
                    Log::warning('Skipping row: registration number missing', ['row' => $row]);
                    continue; // completely skip this row
                }
                DB::beginTransaction();

                $staff = Staff::firstOrCreate(
                    ['slug' => Str::slug($row['name'])],
                    [
                        'name' => $row['name'],
                        'position' => $row['position'],
                        'department' => $row['department'],
                        'phone' => $row['phone'],
                        'status' => $row['status'],
                    ]
                );

                $vehicle = Vehicle::updateOrCreate(
                    ['registration_number' => trim($row['registration_number'])],
                    [
                        'staff_id' => $staff->id,
                        'make' => $row['make'],
                        'model' => $row['model'],
                        'color' => $row['color'],
                        'vin' => $row['vin'],
                        'slug' => Str::slug($row['registration_number']),
                        'status' => $row['status_1'],
                    ]
                );

                QrCode::updateOrCreate(
                    ['vehicle_id' => $vehicle->id],
                    [
                        'unique_key' => Str::uuid(),
                        'generated_at' => now(),
                    ]
                );

                DB::commit();
                $success++;
            } catch (\Exception $e) {
                // Always rollback if transaction started
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                $failed++;
                Log::error("Failed to import row: " . $e->getMessage(), ['row' => $row]);
            }
        }
    }
}
