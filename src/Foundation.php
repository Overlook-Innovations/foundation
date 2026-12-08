<?php

namespace Overlook\Foundation;

use Composer\InstalledVersions;
use OutOfBoundsException;

final class Foundation
{
    /**
     * Sent with every call a site's server makes to the platform, which records
     * it so the studio can see which sites a rollout has not reached. The name
     * is a contract with the platform's RecordFoundationVersion middleware.
     */
    public const string VERSION_HEADER = 'X-Overlook-Foundation';

    /** The installed release as Composer names it ("v1.0.0", "dev-main"), or "dev" when Composer cannot say. */
    public static function version(): string
    {
        try {
            return InstalledVersions::getPrettyVersion('overlook/foundation') ?? 'dev';
        } catch (OutOfBoundsException) {
            return 'dev';
        }
    }
}
