<?php

namespace App\Services\Sms;

use RuntimeException;

/**
 * Thrown when an SMS could not be handed to the provider.
 *
 * Deliberately not swallowed: if the sms channel returns quietly on failure the
 * database channel still succeeds, so the patient sees an in-app entry for a
 * text that never arrived. Letting this bubble marks the queued notification
 * failed so it is retried, then lands in failed_jobs where staff can see it.
 */
class SmsDeliveryException extends RuntimeException {}
