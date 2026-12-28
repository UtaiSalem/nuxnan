<?php

namespace App\Services\Campaign;

final class GuestTransferAccount
{
    public static function get(): ?array
    {
        $account = [];
        foreach (['bank_name', 'account_number', 'account_name'] as $field) {
            $value = trim((string) config('campaign.transfer_account.'.$field));
            if ($value === '') {
                return null;
            }
            $account[$field] = $value;
        }

        return $account;
    }
}
