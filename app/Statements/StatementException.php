<?php

namespace App\Statements;

use RuntimeException;

/** A statement file that cannot be imported. The message is user-facing Hungarian and never carries statement text. */
final class StatementException extends RuntimeException {}
