<?php

namespace Database\Seeders;

use App\Models\CardImport;
use App\Models\Network;
use App\Models\Order;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\PlatformNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Test@12345';
    private const EMAIL_DOMAIN = '@demo.networkcards.test';

    public function run(): void
    {
        $hashKey = (string) config('cards.hash_key');
        if (strlen($hashKey) < 32) {
            throw new RuntimeException('Set CARD_HASH_KEY to a stable secret of at least 32 characters before running demo seeders.');
        }

        DB::transaction(function () use ($hashKey): void {
            $this->cleanPreviousDemoData();

            $owners = $this->createOwners();
            $customers = $this->createCustomers();
            $pendingCustomer = $this->createPendingCustomer();
            $networks = $this->createNetworksAndPackages($owners);
            $cardsByPackage = $this->createInventory($networks, $owners, $hashKey);
            $wallets = $this->createWallets($owners);
            $this->createOrdersAndPayments($customers, $networks, $cardsByPackage, $wallets);
            $this->createWithdrawals($wallets);
            $this->createNotifications($owners, $customers);
            $this->createVerificationCodes($pendingCustomer, $customers[0]);
        }, attempts: 3);

        $this->command?->info('NetworkCards demo data created successfully.');
        $this->command?->line('Demo password for all demo accounts: ' . self::PASSWORD);
        $this->command?->line('Customer: customer01' . self::EMAIL_DOMAIN);
        $this->command?->line('Owners: owner01' . self::EMAIL_DOMAIN . ' through owner05' . self::EMAIL_DOMAIN);
        $this->command?->line('Pending verification test: pending' . self::EMAIL_DOMAIN . ' / code 123456');
        $this->command?->warn('Demo records only. Never use these accounts or credentials in production.');
    }

    private function cleanPreviousDemoData(): void
    {
        $userIds = User::query()->where('email', 'like', '%' . self::EMAIL_DOMAIN)->pluck('id');
        $networkIds = Network::query()->where('slug', 'like', 'demo-%')->pluck('id');
        $packageIds = Package::query()->whereIn('network_id', $networkIds)->pluck('id');
        $importIds = CardImport::query()->whereIn('package_id', $packageIds)->pluck('id');
        $orderIds = Order::query()->whereIn('customer_id', $userIds)->pluck('id');
        $walletIds = Wallet::query()->whereIn('user_id', $userIds)->pluck('id');

        if ($userIds->isEmpty() && $networkIds->isEmpty()) {
            return;
        }

        DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();
        DB::table('auth_verification_codes')->whereIn('email', User::query()->whereIn('id', $userIds)->pluck('email'))->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();

        DB::table('payments')->whereIn('order_id', $orderIds)->delete();
        DB::table('cards')->whereIn('package_id', $packageIds)->delete();
        DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();

        DB::table('withdrawals')->whereIn('wallet_id', $walletIds)->delete();
        DB::table('wallet_transactions')->whereIn('wallet_id', $walletIds)->delete();
        DB::table('wallets')->whereIn('id', $walletIds)->delete();

        DB::table('card_imports')->whereIn('id', $importIds)->delete();
        DB::table('packages')->whereIn('id', $packageIds)->delete();
        DB::table('networks')->whereIn('id', $networkIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
    }

    private function createOwners(): array
    {
        $owners = [];
        $names = ['أحمد الشبكي', 'محمد الاتصالات', 'سالم الراوتر', 'خالد نت', 'عبدالله التقنية'];

        foreach ($names as $index => $name) {
            $number = $index + 1;
            $owners[] = User::query()->create([
                'name' => $name,
                'email' => sprintf('owner%02d%s', $number, self::EMAIL_DOMAIN),
                'phone' => sprintf('967770100%03d', $number),
                'password' => self::PASSWORD,
                'account_type' => 'owner',
                'status' => 'active',
                'email_verified_at' => now()->subDays(30 - $number),
            ]);
        }

        return $owners;
    }

    private function createCustomers(): array
    {
        $customers = [];
        $firstNames = ['علي', 'محمد', 'عبدالله', 'ياسر', 'إبراهيم', 'سامي', 'فهد', 'مازن', 'أنس', 'وليد', 'صالح', 'رامي', 'طارق', 'بشير', 'عماد'];
        $lastNames = ['محمد', 'أحمد', 'صالح', 'القحطاني', 'الحضرمي', 'اليماني', 'العريقي', 'الشميري'];

        for ($index = 1; $index <= 30; $index++) {
            $customers[] = User::query()->create([
                'name' => $firstNames[($index - 1) % count($firstNames)] . ' ' . $lastNames[($index * 3) % count($lastNames)],
                'email' => sprintf('customer%02d%s', $index, self::EMAIL_DOMAIN),
                'phone' => sprintf('967771200%03d', $index),
                'password' => self::PASSWORD,
                'account_type' => 'customer',
                'status' => 'active',
                'email_verified_at' => now()->subDays(($index % 25) + 1),
            ]);
        }

        return $customers;
    }

    private function createPendingCustomer(): User
    {
        return User::query()->create([
            'name' => 'مستخدم بانتظار التحقق',
            'email' => 'pending' . self::EMAIL_DOMAIN,
            'phone' => '967779999999',
            'password' => self::PASSWORD,
            'account_type' => 'customer',
            'status' => 'pending',
            'email_verified_at' => null,
        ]);
    }

    private function createNetworksAndPackages(array $owners): array
    {
        $networkNames = [
            ['Capital Net', 'Sanaa Connect'],
            ['Al Rawda Network', 'Speed Link'],
            ['Hadda Online', 'Yemen Wave'],
            ['Al Safia Net', 'City Fiber'],
            ['Al Thawra Network', 'Smart Zone'],
        ];
        $networkDescriptions = [
            ['تغطية افتراضية في أحياء التحرير والسبعين، مع باقات يومية وأسبوعية تناسب الاستخدام المنزلي.', 'خدمة إنترنت للمنازل والمتاجر في نطاق صنعاء، مع خيارات متعددة للسرعة ومدة الاشتراك.'],
            ['شبكة محلية تخدم نطاق الروضة والأحياء المجاورة، وتوفر كروت اتصال بفترات استخدام مختلفة.', 'اتصال لاسلكي للمشتركين في عدد من المناطق السكنية، مع باقات مرنة حسب احتياج المستخدم.'],
            ['خدمة إنترنت ضمن نطاق حدة، بباقات متنوعة للاستخدام اليومي والتصفح والعمل.', 'شبكة لاسلكية محلية توفر خيارات اشتراك قصيرة وطويلة المدة للمنازل والمتاجر.'],
            ['تغطية افتراضية في نطاق الصافية، مع باقات متعددة تناسب الهواتف والأجهزة المنزلية.', 'خدمة اتصال محلية بخيارات متنوعة من حيث السعة ومدة الصلاحية.'],
            ['شبكة محلية في نطاق الثورة، تقدم باقات إنترنت للاستخدام الشخصي والمنزلي.', 'خدمة إنترنت للمشتركين في نطاق المدينة، مع خيارات يومية وأسبوعية وشهرية.'],
        ];
        $packageDefinitions = [
            ['باقة ساعة', 100, 'ساعة واحدة'],
            ['باقة 3 ساعات', 200, 'ثلاث ساعات'],
            ['باقة يوم', 500, 'صالحة لمدة 24 ساعة'],
            ['باقة 3 أيام', 1200, 'صالحة لمدة ثلاثة أيام'],
            ['باقة أسبوع', 2500, 'صالحة لمدة سبعة أيام'],
        ];

        $networks = [];
        foreach ($owners as $ownerIndex => $owner) {
            foreach ($networkNames[$ownerIndex] as $networkIndex => $networkName) {
                $network = Network::query()->create([
                    'owner_id' => $owner->id,
                    'name' => $networkName,
                    'slug' => sprintf('demo-owner-%02d-network-%02d', $ownerIndex + 1, $networkIndex + 1),
                    'description' => $networkDescriptions[$ownerIndex][$networkIndex],
                    'logo_path' => null,
                    'status' => 'active',
                ]);

                $packages = [];
                foreach ($packageDefinitions as $packageIndex => [$name, $price, $description]) {
                    $packages[] = Package::query()->create([
                        'network_id' => $network->id,
                        'name' => $name,
                        'code' => sprintf('DEMO-%02d-%02d-%02d', $ownerIndex + 1, $networkIndex + 1, $packageIndex + 1),
                        'price' => $price * 100,
                        'currency' => 'YER',
                        'description' => $description,
                        'is_active' => $packageIndex !== 4 || $networkIndex === 0,
                    ]);
                }

                $networks[] = ['model' => $network, 'packages' => $packages, 'owner' => $owner];
            }
        }

        return $networks;
    }

    private function createInventory(array $networks, array $owners, string $hashKey): array
    {
        $cardsByPackage = [];
        $sequence = 1;

        foreach ($networks as $networkData) {
            foreach ($networkData['packages'] as $package) {
                $owner = $networkData['owner'];
                $rows = [];
                $packageCards = [];
                $csvStream = fopen('php://temp', 'w+');
                fputcsv($csvStream, ['code', 'serial']);

                for ($cardIndex = 1; $cardIndex <= 80; $cardIndex++) {
                    $code = sprintf('NC-%s-%05d', str_replace('-', '', $package->code), $cardIndex);
                    $serial = sprintf('SN-%08d', $sequence++);
                    fputcsv($csvStream, [$code, $serial]);
                    $rows[] = [
                        'package_id' => $package->id,
                        'code_encrypted' => Crypt::encryptString($code),
                        'code_hash' => hash_hmac('sha256', $code, $hashKey),
                        'serial_encrypted' => Crypt::encryptString($serial),
                        'status' => 'available',
                        'order_item_id' => null,
                        'reserved_at' => null,
                        'sold_at' => null,
                        'created_at' => now()->subDays(($cardIndex % 20) + 1),
                        'updated_at' => now(),
                    ];
                    $packageCards[] = $code;
                }

                rewind($csvStream);
                $csvContent = stream_get_contents($csvStream);
                fclose($csvStream);
                $filePath = 'demo/card-imports/' . $package->code . '.csv';
                Storage::disk('local')->put($filePath, $csvContent);

                $import = CardImport::query()->create([
                    'package_id' => $package->id,
                    'uploaded_by' => $owner->id,
                    'file_path' => $filePath,
                    'file_hash' => hash('sha256', $csvContent),
                    'total_rows' => 80,
                    'imported_rows' => 80,
                    'skipped_rows' => 0,
                    'status' => 'completed',
                    'error_summary' => null,
                    'completed_at' => now()->subDays(($sequence % 20) + 1),
                ]);

                foreach (array_chunk($rows, 400) as $chunk) {
                    foreach ($chunk as &$row) {
                        $row['import_id'] = $import->id;
                    }
                    unset($row);
                    DB::table('cards')->insert($chunk);
                }

                $cardsByPackage[$package->id] = [
                    'codes' => $packageCards,
                    'network' => $networkData['model'],
                    'package' => $package,
                    'owner' => $owner,
                ];
            }
        }

        return $cardsByPackage;
    }

    private function createWallets(array $owners): array
    {
        $wallets = [];
        foreach ($owners as $owner) {
            $wallets[$owner->id] = Wallet::query()->create([
                'user_id' => $owner->id,
                'currency' => 'YER',
                'balance' => 0,
            ]);
        }

        return $wallets;
    }

    private function createOrdersAndPayments(array $customers, array $networks, array $cardsByPackage, array $wallets): void
    {
        $packageIds = array_keys($cardsByPackage);
        $ordersToCreate = 60;

        for ($index = 1; $index <= $ordersToCreate; $index++) {
            $packageId = $packageIds[($index * 7) % count($packageIds)];
            $packageData = $cardsByPackage[$packageId];
            $package = $packageData['package'];
            $network = $packageData['network'];
            $owner = $packageData['owner'];
            $customer = $customers[($index * 11) % count($customers)];
            $quantity = ($index % 4) + 1;
            $total = $package->price * $quantity;
            $state = $index % 10;
            $status = $state < 5 ? 'paid' : ($state < 8 ? 'pending' : ($state === 8 ? 'cancelled' : 'expired'));
            $createdAt = now()->subDays(($index % 25) + 1)->subHours($index % 18);

            $order = Order::query()->create([
                'number' => sprintf('NC-DEMO-%06d', $index),
                'customer_id' => $customer->id,
                'subtotal' => $total,
                'total' => $total,
                'currency' => 'YER',
                'status' => $status,
                'paid_at' => $status === 'paid' ? $createdAt->copy()->addMinutes(3) : null,
                'expires_at' => $status === 'pending' ? now()->addMinutes(10) : $createdAt->copy()->addMinutes(10),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            $item = $order->items()->create([
                'network_id' => $network->id,
                'package_id' => $package->id,
                'network_name' => $network->name,
                'package_name' => $package->name,
                'unit_price' => $package->price,
                'quantity' => $quantity,
                'total_price' => $total,
            ]);

            $paymentStatus = match ($status) {
                'paid' => 'paid',
                'pending' => 'initiated',
                'cancelled' => 'cancelled',
                default => 'failed',
            };
            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'provider' => 'generic',
                'provider_reference' => $paymentStatus === 'initiated' ? null : 'DEMO-PAY-' . $index,
                'idempotency_key' => 'demo-payment-' . $index,
                'amount' => $total,
                'currency' => 'YER',
                'status' => $paymentStatus,
                'provider_payload' => ['demo' => true, 'scenario' => $paymentStatus],
                'confirmed_at' => $paymentStatus === 'paid' ? $createdAt->copy()->addMinutes(3) : null,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            if (in_array($status, ['paid', 'pending'], true)) {
                $cardRows = DB::table('cards')->where('package_id', $packageId)
                    ->where('status', 'available')->whereNull('order_item_id')
                    ->orderBy('id')->limit($quantity)->get(['id']);
                if ($cardRows->count() === $quantity) {
                    $cardIds = $cardRows->pluck('id')->all();
                    DB::table('cards')->whereIn('id', $cardIds)->update([
                        'status' => $status === 'paid' ? 'sold' : 'reserved',
                        'order_item_id' => $item->id,
                        'reserved_at' => $status === 'pending' ? $createdAt : null,
                        'sold_at' => $status === 'paid' ? $createdAt->copy()->addMinutes(3) : null,
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($status === 'paid') {
                $wallet = $wallets[$owner->id];
                $wallet->balance += $total;
                $wallet->save();
                $wallet->transactions()->create([
                    'type' => 'sale',
                    'direction' => 'credit',
                    'amount' => $total,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'payment',
                    'reference_id' => $payment->id,
                    'idempotency_key' => 'demo-sale-' . $payment->id,
                    'description' => 'متحصلات بيع تجريبية للطلب ' . $order->number,
                    'created_at' => $createdAt->copy()->addMinutes(3),
                    'updated_at' => $createdAt->copy()->addMinutes(3),
                ]);
            }
        }
    }

    private function createWithdrawals(array $wallets): void
    {
        $counter = 1;
        foreach ($wallets as $wallet) {
            if ($wallet->fresh()->balance < 1000) {
                continue;
            }

            $baseAmount = min(500, intdiv($wallet->balance, 3));
            foreach (['pending', 'paid', 'failed'] as $status) {
                $amount = min($baseAmount, $wallet->fresh()->balance);
                if ($amount < 100) {
                    break;
                }

                $wallet->refresh();
                $wallet->balance -= $amount;
                $wallet->save();
                $withdrawal = Withdrawal::query()->create([
                    'wallet_id' => $wallet->id,
                    'amount' => $amount,
                    'provider' => 'generic',
                    'destination_encrypted' => Crypt::encryptString('DEMO-WALLET-' . str_pad((string) $counter, 6, '0', STR_PAD_LEFT)),
                    'status' => $status,
                    'provider_reference' => $status === 'paid' ? 'DEMO-WD-PAID-' . $counter : null,
                    'idempotency_key' => 'demo-withdrawal-' . $counter,
                    'failure_reason' => $status === 'failed' ? 'حالة فشل تجريبية لاختبار واجهة السحب.' : null,
                    'processed_at' => $status === 'pending' ? null : now()->subDays($counter % 10),
                ]);

                $wallet->transactions()->create([
                    'type' => 'withdrawal',
                    'direction' => 'debit',
                    'amount' => $amount,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'withdrawal',
                    'reference_id' => $withdrawal->id,
                    'idempotency_key' => 'demo-withdrawal-debit-' . $counter,
                    'description' => 'حجز مبلغ سحب تجريبي #' . $withdrawal->id,
                ]);

                if ($status === 'failed') {
                    $wallet->balance += $amount;
                    $wallet->save();
                    $wallet->transactions()->create([
                        'type' => 'withdrawal_refund',
                        'direction' => 'credit',
                        'amount' => $amount,
                        'balance_after' => $wallet->balance,
                        'reference_type' => 'withdrawal',
                        'reference_id' => $withdrawal->id,
                        'idempotency_key' => 'demo-withdrawal-refund-' . $counter,
                        'description' => 'إعادة مبلغ سحب تجريبي فاشل #' . $withdrawal->id,
                    ]);
                }

                $counter++;
            }
        }
    }

    private function createNotifications(array $owners, array $customers): void
    {
        foreach ($customers as $index => $customer) {
            $customer->notify(new PlatformNotification(
                'payment_succeeded',
                'تم الدفع بنجاح',
                'تم تأكيد الدفع وتجهيز كروت طلبك. (إشعار تجريبي)',
                ['order_number' => sprintf('NC-DEMO-%06d', $index + 1), 'demo' => true],
            ));
            if ($index % 3 === 0) {
                $customer->notify(new PlatformNotification(
                    'order_update',
                    'تحديث حالة الطلب',
                    'تم تحديث حالة طلبك التجريبي.',
                    ['demo' => true],
                ));
            }
        }

        foreach ($owners as $index => $owner) {
            $owner->notify(new PlatformNotification(
                'sale_completed',
                'عملية بيع جديدة',
                'تم بيع باقة من شبكتك وإضافة المستحقات إلى محفظتك. (إشعار تجريبي)',
                ['network_index' => $index + 1, 'demo' => true],
            ));
            $owner->notify(new PlatformNotification(
                'withdrawal_requested',
                'طلب سحب تجريبي',
                'يوجد طلب سحب تجريبي لمراجعته.',
                ['demo' => true],
            ));
        }
    }

    private function createVerificationCodes(User $pendingCustomer, User $customer): void
    {
        DB::table('auth_verification_codes')->insert([
            [
                'email' => $pendingCustomer->email,
                'purpose' => 'email_verification',
                'code_hash' => Hash::make('123456'),
                'attempts' => 0,
                'expires_at' => now()->addDays(30),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'email' => $customer->email,
                'purpose' => 'password_reset',
                'code_hash' => Hash::make('654321'),
                'attempts' => 0,
                'expires_at' => now()->addDays(30),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
