<?php

use AltDesign\AltRedirect\Models\QueryString;
use AltDesign\AltRedirect\Repositories\FileRepository;

function runSeedDefaultQueryStringsMigration(): void
{
    (require __DIR__.'/../../src/Database/Migrations/2024_04_09_000001_seed_default_query_strings.php')->up();
}

it('leaves existing query string files alone on the file driver', function () {
    config(['alt-redirect.driver' => 'file']);

    $repository = new FileRepository;
    $repository->save('query-strings', [
        'id' => 'id-set-by-an-editor',
        'sites' => ['default'],
        'query_string' => 'utm_source',
        'strip' => false,
    ]);

    runSeedDefaultQueryStringsMigration();

    $queryString = $repository->find('query-strings', 'query_string', 'utm_source');

    expect($queryString['strip'])->toBeFalse()
        ->and($queryString['id'])->toBe('id-set-by-an-editor');
});

it('seeds the default query strings on the database driver', function () {
    config(['alt-redirect.driver' => 'database']);
    QueryString::query()->delete();

    runSeedDefaultQueryStringsMigration();

    expect(QueryString::query()->count())->toBe(9)
        ->and(QueryString::query()->where('query_string', 'utm_source')->value('strip'))->toBeTruthy();
});
