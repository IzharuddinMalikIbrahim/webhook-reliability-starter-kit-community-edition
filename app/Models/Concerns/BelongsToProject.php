<?php

namespace App\Models\Concerns;

use App\Models\Project;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Adds project tenancy to a model.
 *
 * A global scope limits queries to the active project whenever a tenant context
 * is present. Console commands, queue workers and inbound webhooks run without
 * a context, so they keep operating across every project.
 */
trait BelongsToProject
{
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForProject(Builder $query, ?int $projectId): Builder
    {
        return $query->when($projectId !== null, fn (Builder $builder) => $builder->where($this->getTable().'.project_id', $projectId));
    }

    protected static function bootBelongsToProject(): void
    {
        static::addGlobalScope('project', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->hasProject()) {
                $builder->where($builder->getModel()->getTable().'.project_id', $context->projectId());
            }
        });

        static::creating(function ($model): void {
            if (blank($model->project_id)) {
                $model->project_id = app(TenantContext::class)->projectId();
            }
        });
    }
}
