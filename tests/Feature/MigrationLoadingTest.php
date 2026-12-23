<?php

namespace AltDesign\AltRedirect\Tests\Feature;

use AltDesign\AltRedirect\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class MigrationLoadingTest extends TestCase
{
    private string $driver = 'file';

    protected function tearDown(): void
    {
        File::delete(File::glob(database_path('migrations/2024_04_09_00000*.php')));

        parent::tearDown();
    }

    #[Test]
    public function it_does_not_create_the_tables_on_the_file_driver(): void
    {
        $this->bootWithDriver('file');
        $this->artisan('migrate')->assertSuccessful();

        $this->assertFalse(Schema::hasTable('alt_redirects'));
        $this->assertFalse(Schema::hasTable('alt_query_strings'));
    }

    #[Test]
    public function it_creates_the_tables_on_the_database_driver(): void
    {
        $this->bootWithDriver('database');
        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('alt_redirects'));
        $this->assertDatabaseCount('alt_query_strings', 9);
    }

    #[Test]
    public function it_runs_published_migrations_on_the_file_driver(): void
    {
        $this->bootWithDriver('file');
        $this->artisan('vendor:publish', ['--tag' => 'alt-redirect-migrations'])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('alt_redirects'));
        $this->assertTrue(Schema::hasTable('alt_query_strings'));
    }

    #[Test]
    public function it_runs_published_migrations_once_on_the_database_driver(): void
    {
        $this->bootWithDriver('database');
        $this->artisan('vendor:publish', ['--tag' => 'alt-redirect-migrations'])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(2, DB::table('migrations')->where('migration', 'like', '2024_04_09_%')->count());
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('alt-redirect.driver', $this->driver);
    }

    /**
     * Leave the migrations to the service provider, which is what these tests cover.
     */
    protected function defineDatabaseMigrations() {}

    private function bootWithDriver(string $driver): void
    {
        $this->driver = $driver;
        $this->refreshApplication();
    }
}
