<?php

namespace App\Services\Inventory;

use App\Models\CardImport;
use App\Models\Package;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CardImportService
{
    public function import(Package $package, int $userId, UploadedFile $file): CardImport
    {
        $fileHash = hash_file('sha256', $file->getRealPath());
        $path = $file->store('card-imports', 'local');

        try {
            try {
                $import = CardImport::query()->create([
                    'package_id' => $package->id,
                    'uploaded_by' => $userId,
                    'file_path' => $path,
                    'file_hash' => $fileHash,
                    'status' => 'processing',
                ]);
            } catch (QueryException $exception) {
                // The unique package/file hash index is the final guard against concurrent duplicate uploads.
                if ($this->isUniqueConstraintViolation($exception)) {
                    throw ValidationException::withMessages([
                        'file' => 'This file has already been imported for this package.',
                    ]);
                }
                throw $exception;
            }

            DB::transaction(function () use ($import, $package, $path): void {
                [$total, $inserted] = $this->readAndInsert(
                    $import,
                    $package->id,
                    Storage::disk('local')->path($path),
                );

                $import->update([
                    'total_rows' => $total,
                    'imported_rows' => $inserted,
                    'skipped_rows' => $total - $inserted,
                    'status' => 'completed',
                    'completed_at' => now(),
                    'error_summary' => null,
                ]);
            }, attempts: 3);

            return $import->refresh();
        } catch (\Throwable $exception) {
            if (isset($import)) {
                $import->update(['status' => 'failed', 'error_summary' => mb_substr($exception->getMessage(), 0, 1000)]);
            }
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        return in_array($sqlState, ['23000', '23505'], true);
    }

    private function readAndInsert(CardImport $import, int $packageId, string $path): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read uploaded CSV file.');
        }

        try {
            $header = fgetcsv($stream);
            if (!$header) {
                throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
            }

            // CSV files exported by spreadsheet tools may start with a UTF-8 BOM.
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($value) => strtolower(trim((string) $value)), $header);
            if (count(array_filter($header, fn ($value) => $value === 'code')) !== 1) {
                throw ValidationException::withMessages(['file' => 'CSV must contain exactly one code column.']);
            }
            $codeIndex = array_search('code', $header, true);
            $serialIndex = array_search('serial', $header, true);
            if ($codeIndex === false) {
                throw ValidationException::withMessages(['file' => 'CSV must contain a code column.']);
            }

            $total = $inserted = 0;
            $batch = [];
            $chunkSize = max(1, min(2000, (int) config('cards.insert_chunk_size', 500)));
            $hashKey = config('cards.hash_key');
            if (!$hashKey) {
                throw new RuntimeException('CARD_HASH_KEY must be configured before importing cards.');
            }

            while (($row = fgetcsv($stream)) !== false) {
                $total++;
                $code = trim((string) ($row[$codeIndex] ?? ''));
                $serial = $serialIndex === false ? null : trim((string) ($row[$serialIndex] ?? ''));
                if ($code === '' || mb_strlen($code) > 500) {
                    continue;
                }

                $batch[] = [
                    'package_id' => $packageId,
                    'import_id' => $import->id,
                    'code_encrypted' => encrypt($code),
                    'code_hash' => hash_hmac('sha256', $code, $hashKey),
                    'serial_encrypted' => $serial ? encrypt($serial) : null,
                    'status' => 'available',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (count($batch) >= $chunkSize) {
                    $inserted += $this->insertBatch($batch);
                    $batch = [];
                }
            }

            if ($batch) {
                $inserted += $this->insertBatch($batch);
            }

            return [$total, $inserted];
        } finally {
            fclose($stream);
        }
    }

    private function insertBatch(array $rows): int
    {
        return DB::transaction(function () use ($rows): int {
            return DB::table('cards')->insertOrIgnore($rows);
        }, attempts: 3);
    }
}
