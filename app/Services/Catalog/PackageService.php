<?php

namespace App\Services\Catalog;

use App\Models\Package;
use Illuminate\Validation\ValidationException;

class PackageService
{
    public function listForNetwork(int $ownerId, int $networkId)
    {
        $network = app(NetworkService::class)->ownedNetwork($ownerId, $networkId);
        return $network->packages()->withCount(['cards as available_cards_count' => fn ($query) => $query->where('status', 'available')])
            ->latest()->paginate(20);
    }

    public function create(int $ownerId, int $networkId, array $data): Package
    {
        $network = app(NetworkService::class)->ownedNetwork($ownerId, $networkId);
        return $network->packages()->create($data + ['currency' => 'YER']);
    }

    public function update(int $ownerId, int $networkId, int $packageId, array $data): Package
    {
        $package = $this->ownedPackage($ownerId, $networkId, $packageId);
        $package->update($data);
        return $package->refresh();
    }

    public function delete(int $ownerId, int $networkId, int $packageId): void
    {
        $package = $this->ownedPackage($ownerId, $networkId, $packageId);
        if ($package->cards()->whereIn('status', ['available', 'reserved'])->exists()) {
            throw ValidationException::withMessages(['package' => 'لا يمكن حذف باقة لديها كروت متاحة أو محجوزة.']);
        }
        $package->delete();
    }

    private function ownedPackage(int $ownerId, int $networkId, int $packageId): Package
    {
        $network = app(NetworkService::class)->ownedNetwork($ownerId, $networkId);
        return $network->packages()->findOrFail($packageId);
    }
}
