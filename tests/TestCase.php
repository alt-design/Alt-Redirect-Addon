<?php

namespace AltDesign\AltRedirect\Tests;

use AltDesign\AltRedirect\ServiceProvider;
use Illuminate\Support\Facades\File;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    protected function setUp(): void
    {
        parent::setUp();

        File::deleteDirectory(base_path('content/alt-redirect'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(base_path('content/alt-redirect'));

        parent::tearDown();
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('statamic.stache.stores.users.directory', $app->storagePath('framework/testing/users'));
    }
}
