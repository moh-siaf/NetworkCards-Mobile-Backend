<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\StoreWithdrawalRequest;
use App\Models\Wallet;
use App\Services\Wallet\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $wallet = Wallet::query()->firstOrCreate(
            ['user_id' => $request->user()->id, 'currency' => config('app.currency', 'YER')],
            ['balance' => 0],
        );

        return response()->json(['data' => [
            'currency' => $wallet->currency,
            'balance' => $wallet->balance,
        ]]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = Wallet::query()->where('user_id', $request->user()->id)
            ->where('currency', config('app.currency', 'YER'))->first();

        $transactions = $wallet
            ? $wallet->transactions()->latest('id')->paginate(20)
            : collect();

        return response()->json(['data' => $transactions]);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $wallet = Wallet::query()->where('user_id', $request->user()->id)
            ->where('currency', config('app.currency', 'YER'))->first();

        $withdrawals = $wallet
            ? $wallet->withdrawals()->latest('id')->paginate(20)->through(fn ($item) => [
                'id' => $item->id,
                'amount' => $item->amount,
                'provider' => $item->provider,
                'status' => $item->status,
                'provider_reference' => $item->provider_reference,
                'created_at' => $item->created_at,
            ])
            : collect();

        return response()->json(['data' => $withdrawals]);
    }

    public function requestWithdrawal(StoreWithdrawalRequest $request, WithdrawalService $service): JsonResponse
    {
        $withdrawal = $service->request(
            (int) $request->user()->id,
            (int) $request->integer('amount'),
            $request->string('provider')->toString(),
            $request->string('destination')->toString(),
            (string) $request->header('Idempotency-Key'),
        );

        return response()->json(['data' => [
            'id' => $withdrawal->id,
            'amount' => $withdrawal->amount,
            'provider' => $withdrawal->provider,
            'status' => $withdrawal->status,
            'created_at' => $withdrawal->created_at,
        ]], 201);
    }
}
