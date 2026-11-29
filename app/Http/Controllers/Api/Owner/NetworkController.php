<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreNetworkRequest;
use App\Http\Requests\Network\UpdateNetworkRequest;
use App\Services\Catalog\NetworkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NetworkController extends Controller
{
    public function __construct(private readonly NetworkService $networks) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->networks->listForOwner((int) $request->user()->id));
    }

    public function store(StoreNetworkRequest $request): JsonResponse
    {
        $network = $this->networks->create((int) $request->user()->id, $request->validated());
        return response()->json(['data' => $network], 201);
    }

    public function update(UpdateNetworkRequest $request, int $network): JsonResponse
    {
        return response()->json(['data' => $this->networks->update((int) $request->user()->id, $network, $request->validated())]);
    }

    public function destroy(Request $request, int $network): JsonResponse
    {
        $this->networks->delete((int) $request->user()->id, $network);
        return response()->json(status: 204);
    }
}
