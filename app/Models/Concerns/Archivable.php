<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Hides rows a fresh start moved into the archive (D-070), the way SoftDeletes
 * hides deleted ones: every query gets "finance_archive_id is null" added.
 *
 *     Debt::withArchived()->...                    archived and current together
 *     Debt::withArchived()->where('finance_archive_id', $id)   one archive's rows
 *
 * @mixin Model
 */
trait Archivable
{
    public static function bootArchivable(): void
    {
        static::addGlobalScope('archived', function (Builder $builder): void {
            $builder->whereNull($builder->qualifyColumn('finance_archive_id'));
        });
    }

    /**
     * Lift the archive filter.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithArchived(Builder $query): void
    {
        $query->withoutGlobalScope('archived');
    }

    public function isArchived(): bool
    {
        return $this->getAttribute('finance_archive_id') !== null;
    }
}
