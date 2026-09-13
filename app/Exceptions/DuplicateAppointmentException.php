<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown inside a transaction when a write would leave a patient holding two
 * active appointments of the same type in the same semester, so the
 * surrounding write rolls back rather than tripping the unique index.
 */
class DuplicateAppointmentException extends RuntimeException {}
