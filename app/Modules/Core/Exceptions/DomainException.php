<?php

namespace App\Modules\Core\Exceptions;

use RuntimeException;

/**
 * A business-rule violation with a message safe to show to the user
 * (e.g. "The last active Super Administrator cannot be deactivated").
 */
class DomainException extends RuntimeException {}
