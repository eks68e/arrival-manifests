<?php

namespace App\Approval;

use RuntimeException;

/** The person may do this, but not in the current stage or while something is still open. */
class NotAllowedNow extends RuntimeException {}
