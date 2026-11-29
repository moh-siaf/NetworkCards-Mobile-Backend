<?php

namespace App\Services\Catalog;

use App\Models\Network;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class NetworkService
{
    public function listForOwner(int $ownerId)
    {
        return Network::query()->where('owner_id', $ownerId)
            ->withCount('packages')->latest()->paginate(20);
    }

    public function create(int $ownerId, array $data): Network
    {
        $base = Str::slug($data['name']) ?: 'network';
        $slug = $base.'-'.Str::lower(Str::random(8));

        return Network::query()->create([
            ...$data,
            'owner_id' => $ownerId,
            'slug' => $slug,
            'status' => 'pending',
        ]);
    }

    public function update(int $ownerId, int $networkId, array $data): Network
    {
        $network = $this->ownedNetwork($ownerId, $networkId);
        $network->update($data);
        return $network->refresh();
    }

    public function delete(int $ownerId, int $networkId): void
    {
        $this->ownedNetwork($ownerId, $networkId)->delete();
    }

    public function ownedNetwork(int $ownerId, int $networkId): Network
    {
        return Network::query()->where('owner_id', $ownerId)->findOrFail($networkId);
    }
}
