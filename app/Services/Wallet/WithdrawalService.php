<?php

namespace App\Services\Wallet;

use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawalService
{
    public function request(int $userId, int $amount, string $provider, string $destination, string $key): Withdrawal
    {
        if ($amount < (int) config('wallet.minimum_withdrawal', 1)
            || !in_array($provider, config('wallet.withdrawal_providers', []), true)
            || trim($destination) === '') {
            throw ValidationException::withMessages(['withdrawal' => 'بيانات طلب السحب غير صالحة.']);
        }

        if ($key === '' || strlen($key) > 100) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مطلوب وبحد أقصى 100 حرف.']);
        }

        return DB::transaction(function () use ($userId, $amount, $provider, $destination, $key): Withdrawal {
            $existing = Withdrawal::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                $sameRequest = $existing->wallet->user_id === $userId
                    && $existing->amount === $amount
                    && $existing->provider === $provider
                    && hash_equals($existing->destination, $destination);
                if (!$sameRequest) {
                    throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مستخدم لطلب سحب مختلف.']);
                }
                return $existing;
            }

            $wallet = Wallet::query()->where('user_id', $userId)->where('currency', config('app.currency', 'YER'))
                ->lockForUpdate()->first();
            if (!$wallet || $wallet->balance < $amount) {
                throw ValidationException::withMessages(['amount' => 'الرصيد المتاح غير كافٍ.']);
            }

            $wallet->balance -= $amount;
            $wallet->save();

            $withdrawal = $wallet->withdrawals()->create([
                'amount' => $amount,
                'provider' => $provider,
                'destination_encrypted' => Crypt::encryptString($destination),
                'status' => 'pending',
                'idempotency_key' => $key,
            ]);

            $wallet->transactions()->create([
                'type' => 'withdrawal',
                'direction' => 'debit',
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'reference_type' => 'withdrawal',
                'reference_id' => $withdrawal->id,
                'idempotency_key' => 'withdrawal-' . $withdrawal->id,
                'description' => 'حجز مبلغ طلب سحب #' . $withdrawal->id,
            ]);

            DB::afterCommit(fn () => $wallet->user->notify(new PlatformNotification(
                'withdrawal_requested', 'تم استلام طلب السحب',
                'تم استلام طلب السحب وسيتم تحديثك عند معالجته.',
                ['withdrawal_id' => $withdrawal->id, 'amount' => $withdrawal->amount],
            )));

            return $withdrawal;
        }, attempts: 3);
    }
}
