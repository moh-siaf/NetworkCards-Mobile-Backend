<?php

namespace App\Console\Commands;

use App\Services\Wallet\WithdrawalSettlementService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class SettleWithdrawal extends Command
{
    protected $signature = 'withdrawals:settle {withdrawal : Withdrawal ID} {status : paid or failed} {--reference= : External provider reference for paid withdrawals}';
    protected $description = 'Settle a pending withdrawal from a trusted server-side operator workflow.';

    public function handle(WithdrawalSettlementService $service): int
    {
        if (!ctype_digit((string) $this->argument('withdrawal')) || (int) $this->argument('withdrawal') < 1) {
            $this->error('Withdrawal ID must be a positive integer.');
            return self::FAILURE;
        }

        try {
            $withdrawal = $service->settle(
                (int) $this->argument('withdrawal'),
                (string) $this->argument('status'),
                $this->option('reference') ? (string) $this->option('reference') : null,
            );
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));
            return self::FAILURE;
        }

        $this->info("Withdrawal #{$withdrawal->id} status: {$withdrawal->status}");
        return self::SUCCESS;
    }
}
