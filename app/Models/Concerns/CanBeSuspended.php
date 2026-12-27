<?php

namespace App\Models\Concerns;

/** A suspended record is not found anywhere in the system, except on the administrator's "All records" page. */
trait CanBeSuspended
{
    protected static function bootCanBeSuspended(): void
    {
        static::addGlobalScope('suspended', fn ($query) => $query->whereNull($query->getModel()->getTable().'.suspended_at'));
    }
}
