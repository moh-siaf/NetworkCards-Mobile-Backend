<?php

return [
    'withdrawal_providers' => array_filter(array_map('trim', explode(',', env('WALLET_WITHDRAWAL_PROVIDERS', 'generic')))),
    'minimum_withdrawal' => (int) env('WALLET_MINIMUM_WITHDRAWAL', 1),
];
