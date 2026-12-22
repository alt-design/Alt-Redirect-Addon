<?php

declare(strict_types=1);

namespace AltDesign\AltRedirect\Helpers;

class RedirectType
{
    public const DEFAULT = 301;

    private const SUPPORTED = [301, 302, 303, 307, 308];

    /**
     * Returns the status code for a stored redirect type, or the default when it is blank or not a redirect.
     */
    public static function resolve(mixed $type): int
    {
        return in_array((int) $type, self::SUPPORTED, true) ? (int) $type : self::DEFAULT;
    }
}
