<?php

namespace App\Services;

use RuntimeException;

/** An order step that can't happen right now; the message is shown to the admin. */
class OrderWorkflowException extends RuntimeException
{
}
