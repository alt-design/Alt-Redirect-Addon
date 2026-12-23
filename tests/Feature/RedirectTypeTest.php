<?php

use AltDesign\AltRedirect\Helpers\Data;
use Illuminate\Http\UploadedFile;
use Statamic\Facades\User;

function saveRedirect(array $redirect): void
{
    (new Data('redirects'))->setAll([
        'id' => 'redirect-test',
        'from' => '/old/page',
        'to' => '/new',
        'redirect_type' => '301',
        'sites' => ['default'],
        ...$redirect,
    ]);
}

function importRedirects(string $csv): void
{
    test()->actingAs(User::make()->id('editor')->email('editor@example.com')->makeSuper())
        ->post(cp_route('alt-redirect.import'), [
            'data' => '[]',
            'file' => UploadedFile::fake()->createWithContent('redirects.csv', $csv),
        ])
        ->assertOk();
}

it('uses a 301 when the stored type is not a redirect status', function (mixed $type, string $from) {
    saveRedirect(['from' => $from, 'redirect_type' => $type]);

    $this->get('/old/page')->assertRedirect('/new')->assertStatus(301);
})
    ->with(['blank' => '', 'null' => null, 'text' => 'permanent', 'not a redirect' => '410'])
    ->with(['simple' => '/old/page', 'regex' => '^/old/(.*)$']);

it('keeps a stored type that is a redirect status', function (string $type) {
    saveRedirect(['redirect_type' => $type]);

    $this->get('/old/page')->assertRedirect('/new')->assertStatus((int) $type);
})->with(['301', '302', '303', '307', '308']);

it('imports a blank or missing type as 301', function () {
    importRedirects("from,to,redirect_type,sites,id\n/blank,/new,,default,blank\n/missing,/new\n/temporary,/new,302,default,temporary\n");

    $types = collect((new Data('redirects'))->all())->pluck('redirect_type', 'from');

    expect($types->sortKeys()->all())->toBe(['/blank' => '301', '/missing' => '301', '/temporary' => '302']);
});

it('serves the page when a redirect points at its own address', function (string $to) {
    saveRedirect(['to' => $to]);

    $this->get('/old/page')->assertNotFound();
})->with(['/old/page', '/old/page/', 'old/page', 'old/page/']);

it('skips an imported redirect that points at its own address', function (string $to) {
    importRedirects("from,to,redirect_type,sites,id\n/old/page,$to,301,default,self\n/old,/new,301,default,other\n");

    expect(collect((new Data('redirects'))->all())->pluck('from')->all())->toBe(['/old']);
})->with(['/old/page', '/old/page/', 'old/page']);

it('refuses a control panel redirect that points at its own address', function () {
    $this->actingAs(User::make()->id('editor')->email('editor@example.com')->makeSuper())
        ->postJson(cp_route('alt-redirect.create'), [
            'from' => '/old/page',
            'to' => 'old/page',
            'redirect_type' => '301',
            'sites' => ['default'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from', 'to']);
});

it('passes the query string on once', function (string $from) {
    saveRedirect(['from' => $from]);

    $this->get('/old/page?foo=bar&size[]=8')
        ->assertRedirect('/new?foo=bar&size%5B0%5D=8');
})->with(['simple' => '/old/page', 'regex' => '^/old/(.*)$']);
