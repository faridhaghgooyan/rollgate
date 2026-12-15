<?php

declare(strict_types=1);

namespace Rollgate\Evaluation;

/**
 * Error codes; the values match OpenFeature's error codes.
 */
enum ErrorCode: string
{
    case FlagNotFound = 'FLAG_NOT_FOUND';
    case ParseError = 'PARSE_ERROR';
    case TypeMismatch = 'TYPE_MISMATCH';
    case General = 'GENERAL';
}
