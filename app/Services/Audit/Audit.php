<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

final class Audit
{
    /** Field names that must never be logged as values. */
    private const SENSITIVE = [
        'password', 'email', 'consultation_symptoms', 'consultation_vitals', 'follow_up_plan',
        'chief_complaint', 'additional_notes', 'reason', 'rejection_note', 'dispensed_items', 'notes',
    ];

    /**
     * @param  array<string, mixed>  $changes  field => value, or field => [old, new]. Sensitive fields are reduced to "changed".
     * @param  User|null  $actor  who acted, when auth()->user() can't be relied on yet (a Login event fires before the guard holds the user)
     */
    public static function record(string $action, ?Model $subject = null, array $changes = [], ?int $clinicId = null, ?User $actor = null): void
    {
        try {
            $user = $actor ?? auth()->user();

            AuditLog::create([
                'user_id' => $user?->id,
                'role' => $user?->clinicStaff?->role ?? ($user ? null : 'system'),
                'clinic_id' => $clinicId ?? $subject?->clinic_id ?? $user?->clinicStaff?->clinic_id,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey() !== null ? (string) $subject->getKey() : null,
                'changes' => self::clean($changes) ?: null,
                'ip_address' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            report($e);   // never block the user's action
        }
    }

    /** Dirty fields of a model, safe to log. Call after save(): $model->getChanges(). */
    public static function diff(Model $model): array
    {
        // After save() the model's "original" already holds the new values;
        // getPrevious() keeps the raw stored values from before that save.
        // Loading them into a scratch copy puts them through the same casts
        // as the current values (booleans, dates, JSON), not raw DB forms.
        $before = $model->newInstance()->setRawAttributes($model->getPrevious());

        $out = [];
        foreach (array_keys($model->getChanges()) as $field) {
            if ($field === 'updated_at') {
                continue;
            }
            // Sensitive fields are never read, so their stored (possibly
            // encrypted) values are never decrypted here.
            $out[$field] = in_array($field, self::SENSITIVE, true)
                ? 'changed'
                : [$before->getAttribute($field), $model->getAttribute($field)];
        }

        return $out;
    }

    private static function clean(array $changes): array
    {
        foreach ($changes as $field => $value) {
            if (in_array($field, self::SENSITIVE, true)) {
                $changes[$field] = 'changed';
            }
        }

        return $changes;
    }
}
