<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown inside a transaction when a slot turns out to be taken, so the
 * surrounding write rolls back rather than double-booking.
 */
class SlotUnavailableException extends RuntimeException {}
