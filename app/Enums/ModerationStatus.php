<?php

namespace App\Enums;

/**
 * Where a quote, author or category stands in moderation.
 */
enum ModerationStatus: string
{
    /**
     * Waiting for an admin to approve or reject it.
     */
    case Pending = 'pending';

    /**
     * An admin approved it.
     */
    case Approved = 'approved';

    /**
     * An admin rejected it.
     */
    case Rejected = 'rejected';
}
