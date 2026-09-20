<?php

namespace App\Models\Scopes;

use App\Support\Rbac\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class ClinicScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $staff = auth()->user()?->clinicStaff;

        // SUPER_ADMIN and any staff with global (branch-less) access see every
        // clinic's data unscoped — their reports/filters supply their own
        // explicit clinic_id constraint instead of relying on this scope.
        if (! $staff || $staff->role === Role::SUPER_ADMIN || $staff->isGlobal()) {
            return;
        }

        $table = $model->getTable();

        $builder->where(function (Builder $query) use ($staff, $table) {
            $query->where("{$table}.clinic_id", $staff->clinic_id)
                ->orWhereNull("{$table}.clinic_id");
        });
    }
}
