<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Package\StorePackageRequest;
use App\Http\Requests\Package\UpdatePackageRequest;
use App\Services\Catalog\PackageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    public function __construct(private readonly PackageService $packages) {}

    public function index(Request $request, int $network): JsonResponse
    {
        return response()->json($this->packages->listForNetwork((int) $request->user()->id, $network));
    }

    public function store(StorePackageRequest $request, int $network): JsonResponse
    {
        $package = $this->packages->create((int) $request->user()->id, $network, $request->validated());
        return response()->json(['data' => $package], 201);
    }

    public function update(UpdatePackageRequest $request, int $network, int $package): JsonResponse
    {
        return response()->json(['data' => $this->packages->update((int) $request->user()->id, $network, $package, $request->validated())]);
    }

    public function destroy(Request $request, int $network, int $package): JsonResponse
    {
        $this->packages->delete((int) $request->user()->id, $network, $package);
        return response()->json(status: 204);
    }
}
