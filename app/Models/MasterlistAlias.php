<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maps a name as it appears on an imported masterlist (e.g. one HR export
 * sub-office) to the one canonical department or college its headcount
 * should be summed into. unit_type mirrors analytics_dim_affiliation's
 * values: 'office' for a department (employees), 'college' for a college
 * (students) — exactly one of department_id/college_id is set, matching
 * unit_type.
 */
class MasterlistAlias extends Model
{
    public const TYPE_OFFICE = 'office';

    public const TYPE_COLLEGE = 'college';

    protected $fillable = [
        'alias_name',
        'unit_type',
        'department_id',
        'college_id',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function college(): BelongsTo
    {
        return $this->belongsTo(College::class);
    }
}
