<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    public function mockTopUp(Request $request): JsonResponse
    {
        abort_unless(config('payment.mock_enabled') && app()->environment(['local', 'testing']), 404);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:10000000'],
            'provider' => ['required', 'string', 'in:jeeb,one_cash,flousak,jawali'],
        ]);
        $key = (string) $request->header('Idempotency-Key');
        if ($key === '' || strlen($key) > 70) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مطلوب وبحد أقصى 100 حرف.']);
        }

        $result = DB::transaction(function () use ($request, $validated, $key): array {
            $wallet = Wallet::query()->where('user_id', $request->user()->id)
                ->where('currency', config('app.currency', 'YER'))->lockForUpdate()->first();
            if (!$wallet) {
                $wallet = Wallet::query()->create([
                    'user_id' => $request->user()->id,
                    'currency' => config('app.currency', 'YER'),
                    'balance' => 0,
                ]);
                $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            }

            $transactionKey = 'mock-topup-' . $request->user()->id . '-' . $key;
            $existing = $wallet->transactions()->where('idempotency_key', $transactionKey)->first();
            if ($existing) {
                return ['balance' => $wallet->balance, 'transaction_id' => $existing->id, 'replayed' => true];
            }

            $wallet->balance += (int) $validated['amount'];
            $wallet->save();
            $transaction = $wallet->transactions()->create([
                'type' => 'top_up',
                'direction' => 'credit',
                'amount' => (int) $validated['amount'],
                'balance_after' => $wallet->balance,
                'reference_type' => 'mock_provider',
                'reference_id' => null,
                'idempotency_key' => $transactionKey,
                'description' => 'شحن تجريبي عبر ' . (['jeeb' => 'جيب', 'one_cash' => 'ون كاش', 'flousak' => 'فلوسك', 'jawali' => 'محفظة جوالي'][$validated['provider']] ?? 'محفظة تجريبية'),
            ]);

            return ['balance' => $wallet->balance, 'transaction_id' => $transaction->id, 'replayed' => false];
        }, 3);

        return response()->json(['message' => 'تمت إضافة الرصيد التجريبي.', 'data' => [
            'balance' => $result['balance'],
            'currency' => config('app.currency', 'YER'),
            'transaction_id' => $result['transaction_id'],
            'replayed' => $result['replayed'],
            'demo' => true,
        ]]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $wallet = Wallet::query()->where('user_id', $request->user()->id)
            ->where('currency', config('app.currency', 'YER'))->first();

        $transactions = $wallet
            ? $wallet->transactions()->latest('id')->paginate(20)->through(fn ($transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type,
                'direction' => $transaction->direction,
                'amount' => $transaction->amount,
                'balance_after' => $transaction->balance_after,
                'reference_type' => $transaction->reference_type,
                'reference_id' => $transaction->reference_id,
                'description' => $transaction->description,
                'created_at' => $transaction->created_at,
            ])
            : collect();

        return response()->json(['data' => $transactions]);
    }
}
