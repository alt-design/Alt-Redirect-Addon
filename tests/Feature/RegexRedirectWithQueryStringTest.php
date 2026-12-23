<?php

use AltDesign\AltRedirect\Contracts\RepositoryInterface;

function saveRegexRedirect(string $driver, string $from, string $to): void
{
    config(['alt-redirect.driver' => $driver]);

    app(RepositoryInterface::class)->save('redirects', [
        'id' => 'regex-query-string-test',
        'from' => $from,
        'to' => $to,
        'redirect_type' => 301,
        'sites' => ['default'],
    ]);
}

it('passes the query string on once when a capture group reaches the end of the path', function (string $driver) {
    saveRegexRedirect($driver, '^/old-section(/.*)?$', '/new/old-section$1');

    $this->get('/old-section/about?campaign=newsletter&foo=bar')
        ->assertRedirect('/new/old-section/about?campaign=newsletter&foo=bar');
})->with(['file', 'database']);

it('matches a rule anchored to the end of the path when the request has a query string', function (string $driver) {
    saveRegexRedirect($driver, '^/old-section(/.*)?$', '/new/old-section$1');

    $this->get('/old-section?foo=bar')
        ->assertRedirect('/new/old-section?foo=bar');
})->with(['file', 'database']);

it('keeps the query string out of a capture used inside the target', function (string $driver) {
    saveRegexRedirect($driver, '/old-page/(.*)', '/new-page?wildcard=$1');

    $this->get('/old-page/shoes?foo=bar')
        ->assertRedirect('/new-page?wildcard=shoes&foo=bar');
})->with(['file', 'database']);

it('does not repeat a parameter that a query string rule already placed in the target', function (string $driver) {
    saveRegexRedirect($driver, '^/search\?(.*)$', '/find?$1');

    $this->get('/search?page=2&term=red+shoes')
        ->assertRedirect('/find?page=2&term=red+shoes');
})->with(['file', 'database']);

it('still captures an optional query string', function (string $driver) {
    saveRegexRedirect($driver, '^/search(\?term=(.*))?$', '/find/$2');

    $this->get('/search?term=shoes')
        ->assertRedirect('/find/shoes?term=shoes');
})->with(['file', 'database']);

it('keeps a parameter whose value differs from the one in the target', function (string $driver) {
    saveRegexRedirect($driver, '^/old/(.*)$', '/new/$1?source=redirect');

    $this->get('/old/shoes?source=email')
        ->assertRedirect('/new/shoes?source=redirect&source=email');
})->with(['file', 'database']);

it('serves the page when a rule adds a parameter to its own address', function (string $driver) {
    saveRegexRedirect($driver, '^/listing$', '/listing?sort=date');

    $this->get('/listing')->assertRedirect('/listing?sort=date');
    $this->get('/listing?sort=date')->assertNotFound();
    $this->get('/listing?sort=price')->assertNotFound();
})->with(['file', 'database']);

it('passes on array parameters', function (string $driver) {
    saveRegexRedirect($driver, '^/old/(.*)$', '/new/$1');

    $this->get('/old/shoes?size[]=8&size[]=9')
        ->assertRedirect('/new/shoes?size%5B0%5D=8&size%5B1%5D=9');
})->with(['file', 'database']);

it('serves the page when a unicode rule adds a parameter to its own address', function (string $driver) {
    saveRegexRedirect($driver, '^/unicode-テスト$', '/unicode-テスト?sort=date');

    $this->get('/unicode-%E3%83%86%E3%82%B9%E3%83%88?sort=date')->assertNotFound();
})->with(['file', 'database']);

it('serves the page when an unanchored rule adds a parameter to its own address', function (string $driver) {
    saveRegexRedirect($driver, '/(listing)(/?)', '/listing?sort=date');

    $this->get('/listing?sort=date')->assertNotFound();
})->with(['file', 'database']);

it('captures a query string matched by a character class', function (string $driver) {
    saveRegexRedirect($driver, '^/search([?]term=(.*))?$', '/find/$2');

    $this->get('/search?term=shoes')
        ->assertRedirect('/find/shoes?term=shoes');
})->with(['file', 'database']);

it('adds the query string before a fragment in the target', function (string $driver) {
    saveRegexRedirect($driver, '^/old/(.*)$', '/new/$1#details');

    $this->get('/old/shoes?foo=bar')
        ->assertRedirect('/new/shoes?foo=bar#details');
})->with(['file', 'database']);

it('serves the page when a rule adds a fragment to its own address', function (string $driver) {
    saveRegexRedirect($driver, '^/listing$', '/listing#results');

    $this->get('/listing?page=2')->assertNotFound();
})->with(['file', 'database']);
