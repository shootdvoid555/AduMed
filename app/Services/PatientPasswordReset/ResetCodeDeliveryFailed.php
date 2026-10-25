<?php

namespace App\Services\PatientPasswordReset;

use RuntimeException;

/**
 * The reset-code email could not be sent. Already logged (sanitized) and the
 * code invalidated; callers only decide what the patient is told.
 */
class ResetCodeDeliveryFailed extends RuntimeException {}
