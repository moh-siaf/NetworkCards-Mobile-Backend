<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\ImportCardsRequest;
use App\Models\Package;
use App\Services\Inventory\CardImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class CardImportController extends Controller
{
    public function store(ImportCardsRequest $request, CardImportService $service): JsonResponse
    {
        $package = Package::query()
            ->whereKey($request->integer('package_id'))
            ->whereHas('network', fn ($query) => $query->where('owner_id', $request->user()->id))
            ->firstOrFail();

        $file = $request->file('file');
        $fileHash = hash_file('sha256', $file->getRealPath());
        if ($package->cardImports()->where('file_hash', $fileHash)->exists()) {
            throw ValidationException::withMessages(['file' => 'This file has already been imported for this package.']);
        }

        $import = $service->import($package, $request->user()->id, $file);

        return response()->json([
            'message' => 'Card import completed.',
            'data' => [
                'id' => $import->id,
                'status' => $import->status,
                'total_rows' => $import->total_rows,
                'imported_rows' => $import->imported_rows,
                'skipped_rows' => $import->skipped_rows,
            ],
        ], 201);
    }
}
