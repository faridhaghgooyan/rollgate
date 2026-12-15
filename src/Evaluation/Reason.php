<?php

declare(strict_types=1);

namespace Rollgate\Evaluation;

/**
 * Why a value was returned; the values match OpenFeature's reasons.
 */
final class Reason
{
    /** No targeting: the flag's default variant. */
    public const STATIC = 'STATIC';
    /** Targeting ran but did not pick a variant. */
    public const DEFAULT = 'DEFAULT';
    /** Targeting picked a variant. */
    public const TARGETING_MATCH = 'TARGETING_MATCH';
    /** A percentage rollout picked a variant. */
    public const SPLIT = 'SPLIT';
    /** The flag is switched off: the caller's default value. */
    public const DISABLED = 'DISABLED';
    /** Something went wrong: the caller's default value. */
    public const ERROR = 'ERROR';

    private function __construct()
    {
    }
}
