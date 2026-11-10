<?php

/**
 * Load config/logs.php as if LOGS_RETENTION_DAYS held the given value, or wasn't set for null.
 *
 * The variable is restored afterwards, so a value in the developer's .env doesn't leak into other tests or vice versa.
 *
 * @return array<string, mixed>
 */
function loadLogsConfigWithRetentionDays(?string $retentionDays): array
{
    $putenvValue = getenv('LOGS_RETENTION_DAYS');
    $originalValue = $_SERVER['LOGS_RETENTION_DAYS'] ?? $_ENV['LOGS_RETENTION_DAYS'] ?? ($putenvValue === false ? null : $putenvValue);

    setLogsRetentionDays($retentionDays);

    try {
        return require config_path('logs.php');
    } finally {
        setLogsRetentionDays($originalValue);
    }
}

/**
 * Set or unset LOGS_RETENTION_DAYS in $_SERVER, $_ENV and getenv(), the three places env() reads from.
 */
function setLogsRetentionDays(?string $value): void
{
    if ($value === null) {
        unset($_SERVER['LOGS_RETENTION_DAYS'], $_ENV['LOGS_RETENTION_DAYS']);
        putenv('LOGS_RETENTION_DAYS');

        return;
    }

    $_SERVER['LOGS_RETENTION_DAYS'] = $_ENV['LOGS_RETENTION_DAYS'] = $value;
    putenv("LOGS_RETENTION_DAYS={$value}");
}

describe('retention days', function () {
    it('keeps the logs 90 days when LOGS_RETENTION_DAYS is not set', function () {
        $config = loadLogsConfigWithRetentionDays(null);

        expect($config['retention_days'])->toBe(90);
    });

    it('reads the number of days from LOGS_RETENTION_DAYS', function () {
        $config = loadLogsConfigWithRetentionDays('30');

        expect($config['retention_days'])->toBe(30);
    });

    it('keeps the logs forever when LOGS_RETENTION_DAYS is :dataset', function (string $retentionDays) {
        $config = loadLogsConfigWithRetentionDays($retentionDays);

        expect($config['retention_days'])->toBeNull();
    })->with([
        'null' => 'null',
        'empty' => '',
    ]);
});
