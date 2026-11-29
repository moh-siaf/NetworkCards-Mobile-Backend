<?php

namespace App\Services\Payments;

use App\Models\Card;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Wallet;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class PaymentService
{
    public function initiate(int $customerId, int $orderId, string $provider, string $key): Payment
    {
        if ($provider === 'mock' && (!config('payment.mock_enabled') || !app()->environment(['local', 'testing']))) {
            abort(404);
        }
        if ($key === '' || strlen($key) > 100) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مطلوب ويجب ألا يتجاوز 100 حرف.']);
        }

        return DB::transaction(function () use ($customerId, $orderId, $provider, $key): Payment {
            $order = Order::query()->whereKey($orderId)->where('customer_id', $customerId)->lockForUpdate()->firstOrFail();

            // Resolve retries before checking the current order state: a successful payment
            // must remain idempotently retrievable after the order transitions to paid.
            $existing = Payment::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                if ($existing->order_id !== $order->id || $existing->provider !== $provider) {
                    throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مستخدم لطلب آخر.']);
                }
                return $existing;
            }

            if ($order->status !== 'pending' || !$order->expires_at || $order->expires_at->isPast()) {
                throw ValidationException::withMessages(['order' => 'الطلب غير صالح للدفع أو انتهت مدة الحجز.']);
            }

            return Payment::query()->create([
                'order_id' => $order->id,
                'provider' => $provider,
                'idempotency_key' => $key,
                'amount' => $order->total,
                'currency' => $order->currency,
                'status' => 'initiated',
            ]);
        }, attempts: 3);
    }

    public function payWithWallet(int $customerId, int $orderId, string $key): Payment
    {
        if ($key === '' || strlen($key) > 100) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مطلوب ويجب ألا يتجاوز 100 حرف.']);
        }

        return DB::transaction(function () use ($customerId, $orderId, $key): Payment {
            $order = Order::query()->whereKey($orderId)->where('customer_id', $customerId)
                ->lockForUpdate()->firstOrFail();
            $existing = Payment::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                if ($existing->order_id !== $order->id || $existing->provider !== 'wallet') {
                    throw ValidationException::withMessages(['Idempotency-Key' => 'مفتاح العملية مستخدم لطلب آخر.']);
                }
                return $existing;
            }

            if ($order->status !== 'pending' || !$order->expires_at || $order->expires_at->isPast()) {
                throw ValidationException::withMessages(['order' => 'الطلب غير صالح للدفع أو انتهت مدة الحجز.']);
            }

            $wallet = Wallet::query()->where('user_id', $customerId)
                ->where('currency', $order->currency)->lockForUpdate()->first();
            if (!$wallet || $wallet->balance < $order->total) {
                throw ValidationException::withMessages(['wallet' => 'رصيد المحفظة غير كافٍ لإتمام الطلب.']);
            }

            $items = $order->items()->with('network:id,owner_id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['inventory' => 'الطلب لا يحتوي على عناصر قابلة للتسليم.']);
            }

            $reservedCards = [];
            foreach ($items as $item) {
                $cards = Card::query()->where('order_item_id', $item->id)->where('status', 'reserved')
                    ->lockForUpdate()->get(['id']);
                if ($cards->count() !== $item->quantity) {
                    throw ValidationException::withMessages(['inventory' => 'المخزون المحجوز غير مكتمل.']);
                }
                $reservedCards[$item->id] = $cards->modelKeys();
            }

            $payment = Payment::query()->create([
                'order_id' => $order->id, 'provider' => 'wallet',
                'idempotency_key' => $key, 'amount' => $order->total,
                'currency' => $order->currency, 'status' => 'initiated',
            ]);

            $wallet->balance -= $order->total;
            $wallet->save();
            $wallet->transactions()->create([
                'type' => 'purchase', 'direction' => 'debit', 'amount' => $order->total,
                'balance_after' => $wallet->balance, 'reference_type' => 'payment',
                'reference_id' => $payment->id, 'idempotency_key' => 'wallet-payment-' . $payment->id,
                'description' => 'دفع الطلب ' . $order->number,
            ]);

            foreach ($items as $item) {
                Card::query()->whereKey($reservedCards[$item->id])->update([
                    'status' => 'sold', 'sold_at' => now(), 'updated_at' => now(),
                ]);
                $sellerWallet = Wallet::query()->firstOrCreate(
                    ['user_id' => $item->network->owner_id, 'currency' => $order->currency], ['balance' => 0],
                );
                $sellerWallet = Wallet::query()->whereKey($sellerWallet->id)->lockForUpdate()->firstOrFail();
                $transactionKey = 'sale-payment-' . $payment->id . '-item-' . $item->id;
                if (!$sellerWallet->transactions()->where('idempotency_key', $transactionKey)->exists()) {
                    $sellerWallet->balance += $item->total_price;
                    $sellerWallet->save();
                    $sellerWallet->transactions()->create([
                        'type' => 'sale', 'direction' => 'credit', 'amount' => $item->total_price,
                        'balance_after' => $sellerWallet->balance, 'reference_type' => 'payment',
                        'reference_id' => $payment->id, 'idempotency_key' => $transactionKey,
                        'description' => 'متحصلات بيع طلب ' . $order->number,
                    ]);
                }
            }

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $payment->update([
                'status' => 'paid', 'provider_reference' => 'WALLET-' . $payment->id,
                'provider_payload' => ['source' => 'customer_wallet'], 'confirmed_at' => now(),
            ]);

            return $payment->fresh();
        }, attempts: 3);
    }

    public function completeMock(int $customerId, int $orderId, int $paymentId, string $result): Payment
    {
        if (!config('payment.mock_enabled') || !app()->environment(['local', 'testing'])) {
            abort(404);
        }

        if (!in_array($result, ['success', 'failed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['result' => 'نتيجة الدفع التجريبي غير مدعومة.']);
        }

        return DB::transaction(function () use ($customerId, $orderId, $paymentId, $result): Payment {
            // Keep the same lock order as provider webhooks (payment, then order)
            // to reduce deadlocks when a mock callback races with a provider callback.
            $payment = Payment::query()->whereKey($paymentId)->where('order_id', $orderId)->lockForUpdate()->firstOrFail();
            $order = Order::query()->whereKey($orderId)->where('customer_id', $customerId)->lockForUpdate()->firstOrFail();
            if ($payment->provider !== 'mock') {
                throw ValidationException::withMessages(['payment' => 'هذه ليست عملية دفع تجريبية.']);
            }
            if ($payment->status === 'paid') {
                if ($result === 'success') return $payment;
                throw ValidationException::withMessages(['payment' => 'تم تأكيد هذه العملية مسبقاً.']);
            }
            if ($payment->status !== 'initiated' || $order->status !== 'pending'
                || !$order->expires_at || $order->expires_at->isPast()) {
                throw ValidationException::withMessages(['order' => 'انتهت صلاحية الطلب أو لم يعد قابلاً للدفع.']);
            }

            if ($result !== 'success') {
                $payment->update(['status' => $result]);
                // The failed attempt cancels this reservation; close every other
                // outstanding attempt so none can later settle against released cards.
                $order->payments()->where('id', '!=', $payment->id)
                    ->where('status', 'initiated')->update([
                        'status' => 'cancelled',
                        'updated_at' => now(),
                    ]);
                $order->update(['status' => 'cancelled']);
                $itemIds = $order->items()->pluck('id');
                Card::query()->whereIn('order_item_id', $itemIds)->where('status', 'reserved')->update([
                    'status' => 'available', 'order_item_id' => null, 'reserved_at' => null, 'updated_at' => now(),
                ]);
                return $payment->fresh();
            }

            $items = $order->items()->with('network:id,owner_id')->get();
            foreach ($items as $item) {
                $cards = Card::query()->where('order_item_id', $item->id)->where('status', 'reserved')
                    ->lockForUpdate()->get(['id']);
                if ($cards->count() !== $item->quantity) {
                    throw ValidationException::withMessages(['inventory' => 'المخزون المحجوز غير مكتمل.']);
                }
                Card::query()->whereKey($cards->modelKeys())->update([
                    'status' => 'sold', 'sold_at' => now(), 'updated_at' => now(),
                ]);

                $wallet = Wallet::query()->firstOrCreate(
                    ['user_id' => $item->network->owner_id, 'currency' => $order->currency], ['balance' => 0],
                );
                $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
                $transactionKey = 'sale-payment-' . $payment->id . '-item-' . $item->id;
                if (!$wallet->transactions()->where('idempotency_key', $transactionKey)->exists()) {
                    $wallet->balance += $item->total_price;
                    $wallet->save();
                    $wallet->transactions()->create([
                        'type' => 'sale', 'direction' => 'credit', 'amount' => $item->total_price,
                        'balance_after' => $wallet->balance, 'reference_type' => 'payment',
                        'reference_id' => $payment->id, 'idempotency_key' => $transactionKey,
                        'description' => 'متحصلات بيع طلب ' . $order->number,
                    ]);
                }
            }

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $payment->update([
                'status' => 'paid', 'provider_reference' => 'MOCK-' . $payment->id,
                'provider_payload' => ['mode' => 'mock', 'result' => 'success'], 'confirmed_at' => now(),
            ]);
            return $payment->fresh();
        }, attempts: 3);
    }

    public function handleWebhook(string $provider, string $rawBody, string $signature): void
    {
        $secret = config("payment.providers.{$provider}.webhook_secret");
        if (!$secret || !$signature || !hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature)) {
            throw new UnauthorizedHttpException('Webhook', 'Invalid webhook signature.');
        }

        $data = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        foreach (['payment_id', 'provider_reference', 'status', 'amount', 'currency'] as $field) {
            if (!array_key_exists($field, $data)) {
                throw ValidationException::withMessages([$field => 'حقل مطلوب في إشعار الدفع.']);
            }
        }

        if (!is_numeric($data['payment_id']) || (int) $data['payment_id'] < 1
            || !is_numeric($data['amount']) || (int) $data['amount'] < 1
            || !is_string($data['provider_reference']) || trim($data['provider_reference']) === ''
            || strlen($data['provider_reference']) > 120
            || !is_string($data['currency']) || strlen($data['currency']) !== 3) {
            throw ValidationException::withMessages(['payment' => 'بيانات إشعار الدفع غير صالحة.']);
        }

        if (!in_array($data['status'], ['paid', 'failed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'حالة الدفع غير مدعومة.']);
        }

        DB::transaction(function () use ($provider, $data): void {
            $payment = Payment::query()->whereKey((int) $data['payment_id'])->lockForUpdate()->firstOrFail();
            if ($payment->provider !== $provider) {
                throw ValidationException::withMessages(['provider' => 'مزود الدفع غير مطابق.']);
            }
            if ($payment->status === 'paid') {
                $sameEvent = $data['status'] === 'paid'
                    && $payment->provider_reference === (string) $data['provider_reference']
                    && $payment->amount === (int) $data['amount']
                    && $payment->currency === strtoupper((string) $data['currency']);
                if ($sameEvent) {
                    return;
                }

                throw ValidationException::withMessages(['payment' => 'إشعار الدفع لا يطابق عملية الدفع المؤكدة.']);
            }
            if ($data['status'] !== 'paid') {
                if ($payment->status === 'initiated') {
                    $payment->update(['status' => $data['status'], 'provider_reference' => (string) $data['provider_reference']]);
                }
                return;
            }
            if ($payment->status !== 'initiated'
                || (int) $data['amount'] !== $payment->amount
                || strtoupper((string) $data['currency']) !== $payment->currency) {
                throw ValidationException::withMessages(['payment' => 'بيانات الدفع لا تطابق العملية المسجلة.']);
            }

            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'pending' || !$order->expires_at || $order->expires_at->isPast()) {
                // A late provider confirmation must never deliver cards after their reservation expired.
                // Reconciliation/refund is handled separately from inventory settlement.
                throw ValidationException::withMessages(['order' => 'انتهت صلاحية حجز الطلب؛ يلزم التحقق من عملية الدفع ومعالجتها بشكل منفصل.']);
            }

            $items = $order->items()->with('network:id,owner_id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['inventory' => 'الطلب لا يحتوي على عناصر قابلة للتسليم.']);
            }

            // Validate every reservation before changing any card or wallet balance.
            $reservedCards = [];
            foreach ($items as $item) {
                $cards = Card::query()->where('order_item_id', $item->id)->where('status', 'reserved')
                    ->lockForUpdate()->get(['id']);
                if ($cards->count() !== $item->quantity) {
                    throw ValidationException::withMessages(['inventory' => 'المخزون المحجوز غير مكتمل.']);
                }
                $reservedCards[$item->id] = $cards->modelKeys();
            }

            foreach ($items as $item) {
                Card::query()->whereKey($reservedCards[$item->id])->update([
                    'status' => 'sold', 'sold_at' => now(), 'updated_at' => now(),
                ]);

                // Seller proceeds are credited internally; external payouts are a separate integration.
                $wallet = Wallet::query()->firstOrCreate(
                    ['user_id' => $item->network->owner_id, 'currency' => $order->currency],
                    ['balance' => 0],
                );
                $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
                $transactionKey = 'sale-payment-' . $payment->id . '-item-' . $item->id;
                if (!$wallet->transactions()->where('idempotency_key', $transactionKey)->exists()) {
                    $wallet->balance += $item->total_price;
                    $wallet->save();
                    $wallet->transactions()->create([
                        'type' => 'sale', 'direction' => 'credit', 'amount' => $item->total_price,
                        'balance_after' => $wallet->balance, 'reference_type' => 'payment',
                        'reference_id' => $payment->id, 'idempotency_key' => $transactionKey,
                        'description' => 'متحصلات بيع طلب ' . $order->number,
                    ]);
                }
            }

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $payment->update([
                'status' => 'paid',
                'provider_reference' => (string) $data['provider_reference'],
                'provider_payload' => ['status' => 'paid'],
                'confirmed_at' => now(),
            ]);

            DB::afterCommit(function () use ($order, $items, $payment): void {
                $order->customer->notify(new PlatformNotification(
                    'payment_succeeded', 'تم الدفع بنجاح',
                    'تم تأكيد الدفع وتجهيز كروت طلبك.',
                    ['order_id' => $order->id, 'order_number' => $order->number],
                ));
                foreach ($items as $item) {
                    $item->network->owner->notify(new PlatformNotification(
                        'sale_completed', 'عملية بيع جديدة',
                        'تم بيع باقة من شبكتك وإضافة مستحقاتها إلى محفظتك.',
                        ['order_id' => $order->id, 'payment_id' => $payment->id],
                    ));
                }
            });
        }, attempts: 3);
    }
}
