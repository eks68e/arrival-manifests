<?php

namespace App\Importing;

use RuntimeException;

/** The whole file was rejected. Nothing from it was saved. */
class ImportFailed extends RuntimeException {}
