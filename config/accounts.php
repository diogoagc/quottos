<?php

$unverifiedRetentionDays = env('UNVERIFIED_ACCOUNTS_RETENTION_DAYS', 7);

return [

    /*
     * How many days an account that never verified its email address is kept. `app:prune-unverified-users`, scheduled
     * every day, deletes the older ones for good, which frees their email: an email can't be changed, so a mistyped
     * one, or one registered by somebody else, would otherwise stay taken forever.
     *
     * `UNVERIFIED_ACCOUNTS_RETENTION_DAYS=null`, or an empty value, never deletes them.
     */
    'unverified_retention_days' => is_numeric($unverifiedRetentionDays) ? (int) $unverifiedRetentionDays : null,

];
