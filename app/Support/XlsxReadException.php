<?php

namespace App\Support;

use RuntimeException;

/** Curated safe user-facing workbook rejection, not raw parser/library errors. */
final class XlsxReadException extends RuntimeException {}
