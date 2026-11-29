<?php

namespace App\Services\Wallet;

use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawalSettlementService
{
    public function settle(int $withdrawalId, string $result, ?string $providerReference = null): Withdrawal
    {
        if (!in_array($result, ['paid', 'failed'], true)) {
            throw ValidationException::withMessages(['status' => 'حالة التسوية يجب أن تكون paid أو failed.']);
        }

        if ($result === 'paid' && (!$providerReference || strlen($providerReference) > 120)) {
            throw ValidationException::withMessages(['provider_reference' => 'مرجع التحويل مطلوب وبحد أقصى 120 حرفاً.']);
        }

        return DB::transaction(function () use ($withdrawalId, $result, $providerReference): Withdrawal {
            $withdrawal = Withdrawal::query()->whereKey($withdrawalId)->lockForUpdate()->firstOrFail();
            $wallet = $withdrawal->wallet()->lockForUpdate()->firstOrFail();

            if ($withdrawal->status === $result) {
                return $withdrawal;
            }

            if ($withdrawal->status !== 'pending') {
                throw ValidationException::withMessages(['withdrawal' => 'طلب السحب تمت تسويته مسبقاً بحالة مختلفة.']);
            }

            if ($result === 'paid') {
                $withdrawal->update([
                    'status' => 'paid',
                    'provider_reference' => $providerReference,
                    'processed_at' => now(),
                ]);
            } else {
                $wallet->balance += $withdrawal->amount;
                $wallet->save();

                $wallet->transactions()->create([
                    'type' => 'withdrawal_refund',
                    'direction' => 'credit',
                    'amount' => $withdrawal->amount,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'withdrawal',
                    'reference_id' => $withdrawal->id,
                    'idempotency_key' => 'withdrawal-refund-' . $withdrawal->id,
                    'description' => 'إعادة مبلغ طلب السحب الفاشل #' . $withdrawal->id,
                ]);

                $withdrawal->update([
                    'status' => 'failed',
                    'failure_reason' => 'تم رفض أو فشل التحويل من جهة المعالجة.',
                    'processed_at' => now(),
                ]);
            }

            return $withdrawal->refresh();
        }, attempts: 3);
    }
}
