<?php

use AltDesign\AltRedirect\Helpers\DefaultQueryStrings;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed the default query strings into the database. The file driver installs its own once at boot.
     */
    public function up(): void
    {
        if (config('alt-redirect.driver') !== 'database') {
            return;
        }

        (new DefaultQueryStrings)->makeDefaultQueryStrings();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No need to remove them on down, they are part of the table data
    }
};
