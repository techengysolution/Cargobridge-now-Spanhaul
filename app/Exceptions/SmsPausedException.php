<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when SMS must not be sent: the account has no credit, or a recent
 * balance check showed zero. Never retried, because a retry cannot succeed
 * until the account is topped up.
 */
class SmsPausedException extends RuntimeException {}
