<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit logs are append only.'));
        static::deleting(fn () => throw new LogicException('Audit logs are append only.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Action catalog. Add new actions here, never as loose strings.
    public const APPOINTMENT_APPROVED = 'appointment.approved';

    public const APPOINTMENT_REJECTED = 'appointment.rejected';

    public const APPOINTMENT_RESCHEDULED = 'appointment.rescheduled';

    public const APPOINTMENT_CANCELLED = 'appointment.cancelled';

    public const APPOINTMENT_STATUS_CHANGED = 'appointment.status_changed';

    public const APPOINTMENT_COMPLETED = 'appointment.completed';

    public const APPOINTMENTS_AUTO_MISSED = 'appointment.auto_missed';

    public const CONSULTATION_RECORDED = 'consultation.recorded';

    public const DISPENSED = 'dispensing.recorded';

    public const DENTAL_RECORD_SAVED = 'dental_record.saved';

    public const INVENTORY_STOCK_IN = 'inventory.stock_in';

    public const INVENTORY_STOCK_OUT = 'inventory.stock_out';

    public const INVENTORY_ADJUSTED = 'inventory.adjusted';

    public const INVENTORY_ITEM_CREATED = 'inventory.item_created';

    public const INVENTORY_ITEM_DELETED = 'inventory.item_deleted';

    public const INVENTORY_TRANSFER_SENT = 'inventory.transfer_sent';

    public const INVENTORY_TRANSFER_RECEIVED = 'inventory.transfer_received';

    public const INVENTORY_DISPENSED = 'inventory.dispensed';

    public const INVENTORY_CLINIC_BACKFILL = 'inventory.clinic_backfill';

    public const INVENTORY_CATALOG_BACKFILL = 'inventory.catalog_backfill';

    public const INVENTORY_CATALOG_UPDATED = 'inventory.catalog_updated';

    public const STAFF_CREATED = 'staff.created';

    public const STAFF_UPDATED = 'staff.updated';

    public const STAFF_PERMISSIONS_CHANGED = 'staff.permissions_changed';

    public const STAFF_PASSWORD_RESET = 'staff.password_reset';

    public const PATIENT_UPDATED = 'patient.updated';

    public const PATIENT_PASSWORD_RESET = 'patient.password_reset';

    public const PATIENTS_IMPORTED = 'patient.imported';

    public const CLINIC_CHANGED = 'clinic.changed';

    public const SETTINGS_CHANGED = 'settings.changed';

    public const APE_CLEARED = 'ape.cleared';

    public const APE_DOCUMENT_DELETED = 'ape.document_deleted';

    public const REPORT_EXPORTED = 'report.exported';

    public const DRILL_EXPORTED = 'drill_through.exported';

    public const PRIVACY_CONSENT_ACCEPTED = 'privacy.consent_accepted';

    public const AUTH_LOGIN = 'auth.login';

    public const AUTH_LOGOUT = 'auth.logout';

    public const AUTH_PASSWORD_CHANGED = 'auth.password_changed';
}
