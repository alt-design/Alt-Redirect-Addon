<?php

use AltDesign\AltRedirect\Contracts\RepositoryInterface;
use AltDesign\AltRedirect\Models\Redirect;
use AltDesign\AltRedirect\Repositories\DatabaseRepository;
use AltDesign\AltRedirect\Repositories\FileRepository;
use Illuminate\Http\UploadedFile;
use Statamic\Facades\User;

function importRedirects(string $csv): void
{
    $user = User::make()->makeSuper()->save();

    test()->actingAs($user)
        ->post(cp_route('alt-redirect.import'), [
            'file' => UploadedFile::fake()->createWithContent('redirects.csv', $csv),
        ])
        ->assertRedirect();
}

it('uses a 301 when the stored type is not a redirect status', function (mixed $type, string $from) {
    config(['alt-redirect.driver' => 'file']);

    (new FileRepository)->save('redirects', [
        'id' => 'type-test',
        'from' => $from,
        'to' => '/new',
        'redirect_type' => $type,
        'sites' => ['default'],
    ]);

    $this->get('/old/page')->assertRedirect('/new')->assertStatus(301);
})
    ->with(['blank' => '', 'null' => null, 'text' => 'permanent', 'not a redirect' => '410'])
    ->with(['simple' => '/old/page', 'regex' => '^/old/(.*)$']);

it('uses a 301 when a database row has a blank type', function (string $from, bool $isRegex) {
    config(['alt-redirect.driver' => 'database']);

    Redirect::query()->insert([
        'id' => 'type-test',
        'from' => $from,
        'to' => '/new',
        'redirect_type' => '',
        'is_regex' => $isRegex,
        'sites' => json_encode(['default']),
    ]);

    $this->get('/old/page')->assertRedirect('/new')->assertStatus(301);
})->with(['simple' => ['/old/page', false], 'regex' => ['^/old/(.*)$', true]]);

it('keeps a stored type that is a redirect status', function (string $type) {
    config(['alt-redirect.driver' => 'file']);

    (new FileRepository)->save('redirects', [
        'id' => 'type-test',
        'from' => '/old',
        'to' => '/new',
        'redirect_type' => $type,
        'sites' => ['default'],
    ]);

    $this->get('/old')->assertRedirect('/new')->assertStatus((int) $type);
})->with(['301', '302', '303', '307', '308']);

it('imports a blank or missing type as 301', function (string $driver) {
    config(['alt-redirect.driver' => $driver]);

    importRedirects("from,to,redirect_type,sites,id\n/blank,/new,,default,blank\n/missing,/new\n/temporary,/new,302,default,temporary\n");

    $repository = app(RepositoryInterface::class);

    expect($repository->find('redirects', 'from', '/blank')['redirect_type'])->toEqual(301)
        ->and($repository->find('redirects', 'from', '/missing')['redirect_type'])->toEqual(301)
        ->and($repository->find('redirects', 'from', '/temporary')['redirect_type'])->toEqual(302);
})->with(['file', 'database']);

it('stores a blank type as 301 when file redirects move to the database', function () {
    (new FileRepository)->save('redirects', [
        'id' => 'type-test',
        'from' => '/old',
        'to' => '/new',
        'redirect_type' => '',
        'sites' => ['default'],
    ]);

    $this->artisan('alt-redirect:migrate-file-redirects')
        ->expectsConfirmation('This will migrate all file-based redirects and query strings to the database. Do you wish to continue?', 'yes')
        ->assertSuccessful();

    expect((new DatabaseRepository)->find('redirects', 'from', '/old')['redirect_type'])->toBe(301);
});
