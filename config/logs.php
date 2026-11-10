<?php

$retentionDays = env('LOGS_RETENTION_DAYS', 90);

return [

    /*
     * How many days the database logs that grow with traffic keep a row: the usage log (`api_request_logs`) and the
     * quote serves (`quote_serves`). `app:prune-logs`, scheduled every day, deletes the older rows.
     *
     * `LOGS_RETENTION_DAYS=null`, or an empty value, keeps them forever. The audit log and the moderation history are
     * append-only and never deleted. The log files in `storage/logs` are set in `config/logging.php` instead.
     */
    'retention_days' => is_numeric($retentionDays) ? (int) $retentionDays : null,

];
