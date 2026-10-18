<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsAuditLog extends Model
{
    public const ACTION_DRILL_THROUGH_OPENED = 'drill_through_opened';

    public const ACTION_CSV_EXPORTED = 'csv_exported';

    public const ACTION_ID_REVEALED = 'id_revealed';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'role', 'action', 'filters', 'row_count', 'ip_address'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
