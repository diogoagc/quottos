<?php

/**
 * Load config/accounts.php as if UNVERIFIED_ACCOUNTS_RETENTION_DAYS held the given value, or wasn't set for null.
 *
 * The variable is restored afterwards, so a value in the developer's .env doesn't leak into other tests or vice versa.
 *
 * @return array<string, mixed>
 */
function loadAccountsConfigWithUnverifiedRetentionDays(?string $retentionDays): array
{
    $putenvValue = getenv('UNVERIFIED_ACCOUNTS_RETENTION_DAYS');
    $originalValue = $_SERVER['UNVERIFIED_ACCOUNTS_RETENTION_DAYS'] ?? $_ENV['UNVERIFIED_ACCOUNTS_RETENTION_DAYS'] ?? ($putenvValue === false ? null : $putenvValue);

    setUnverifiedAccountsRetentionDays($retentionDays);

    try {
        return require config_path('accounts.php');
    } finally {
        setUnverifiedAccountsRetentionDays($originalValue);
    }
}

/**
 * Set or unset UNVERIFIED_ACCOUNTS_RETENTION_DAYS in $_SERVER, $_ENV and getenv(), the three places env() reads from.
 */
function setUnverifiedAccountsRetentionDays(?string $value): void
{
    if ($value === null) {
        unset($_SERVER['UNVERIFIED_ACCOUNTS_RETENTION_DAYS'], $_ENV['UNVERIFIED_ACCOUNTS_RETENTION_DAYS']);
        putenv('UNVERIFIED_ACCOUNTS_RETENTION_DAYS');

        return;
    }

    $_SERVER['UNVERIFIED_ACCOUNTS_RETENTION_DAYS'] = $_ENV['UNVERIFIED_ACCOUNTS_RETENTION_DAYS'] = $value;
    putenv("UNVERIFIED_ACCOUNTS_RETENTION_DAYS={$value}");
}

describe('unverified retention days', function () {
    it('keeps unverified accounts 7 days when UNVERIFIED_ACCOUNTS_RETENTION_DAYS is not set', function () {
        $config = loadAccountsConfigWithUnverifiedRetentionDays(null);

        expect($config['unverified_retention_days'])->toBe(7);
    });

    it('reads the number of days from UNVERIFIED_ACCOUNTS_RETENTION_DAYS', function () {
        $config = loadAccountsConfigWithUnverifiedRetentionDays('30');

        expect($config['unverified_retention_days'])->toBe(30);
    });

    it('keeps unverified accounts forever when UNVERIFIED_ACCOUNTS_RETENTION_DAYS is :dataset', function (string $retentionDays) {
        $config = loadAccountsConfigWithUnverifiedRetentionDays($retentionDays);

        expect($config['unverified_retention_days'])->toBeNull();
    })->with([
        'null' => 'null',
        'empty' => '',
    ]);
});
