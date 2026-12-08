<?php

namespace Overlook\Foundation\Tests;

/**
 * An application that is a client marketing site: it has a content file, so
 * everything under Site\ boots.
 */
abstract class SiteTestCase extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('foundation.site.content', __DIR__.'/fixtures/content/site.json');
        $app['config']->set('app.url', 'https://cedarhollow.example');
        $app['config']->set('mail.from.name', null);
    }
}
