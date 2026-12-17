<?php

namespace App\Exceptions;

use RuntimeException;

/** A business-rule violation in a financial operation. Message is safe to show to users. */
class FinancialException extends RuntimeException {}
