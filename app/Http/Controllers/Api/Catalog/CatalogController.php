<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Network;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function networks(): JsonResponse
    {
        $networks = Network::query()
            ->where('status', 'active')
            ->whereHas('packages', fn ($query) => $query->where('is_active', true)
                ->whereHas('cards', fn ($cards) => $cards->where('status', 'available')))
            ->with(['packages' => fn ($query) => $query->where('is_active', true)
                ->whereHas('cards', fn ($cards) => $cards->where('status', 'available'))
                ->select(['id', 'network_id'])])
            ->withCount('packages')
            ->select(['id', 'name', 'description', 'logo_path as logo_url'])
            ->orderBy('name')
            ->paginate(20);

        return response()->json($networks);
    }

    public function packages(int $network): JsonResponse
    {
        $packages = Network::query()
            ->where('status', 'active')
            ->findOrFail($network)
            ->packages()
            ->where('is_active', true)
            ->select(['id', 'network_id', 'name', 'price', 'currency', 'description'])
            ->withCount(['cards as available_cards_count' => fn ($query) => $query->where('status', 'available')])
            ->having('available_cards_count', '>', 0)
            ->orderBy('price')
            ->paginate(20);

        return response()->json($packages);
    }
}
