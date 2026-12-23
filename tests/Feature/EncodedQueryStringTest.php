<?php

use AltDesign\AltRedirect\Contracts\RepositoryInterface;

// What a redirect does with the query string it passes on. A value keeps its encoded
// characters, a link that arrives encoded twice is still read, and none of that gives a
// way round the "strip" setting (CVE-2025-60868).
beforeEach(function () {
    config(['alt-redirect.driver' => 'database']);

    $repository = app(RepositoryInterface::class);

    $repository->save('redirects', [
        'id' => 'encoded-simple',
        'from' => '/old',
        'to' => '/new',
        'redirect_type' => 301,
        'sites' => ['default'],
    ]);

    $repository->save('query-strings', [
        'id' => 'strip-gclid',
        'query_string' => 'gclid',
        'strip' => true,
        'sites' => ['default'],
    ]);
});

// Simple rules only. A regex rule passes the query string on through the same code, but
// until DEV-12168 is fixed it also repeats it, which these addresses would not survive.
dataset('rules', [
    'a simple rule' => ['/old', '/new'],
]);

it('keeps an encoded ampersand inside its value', function (string $from, string $to) {
    $this->get($from.'?q=a%26b')->assertRedirect($to.'?q=a%26b');
})->with('rules');

it('keeps an encoded plus sign as a plus sign', function (string $from, string $to) {
    $this->get($from.'?q=1%2B1')->assertRedirect($to.'?q=1%2B1');
})->with('rules');

it('keeps an encoded equals sign inside its value', function (string $from, string $to) {
    $this->get($from.'?q=a%3Db&r=1')->assertRedirect($to.'?q=a%3Db&r=1');
})->with('rules');

it('still reads a space written as a plus sign', function () {
    $this->get('/old?q=a+b')->assertRedirect('/new?q=a+b');
});

it('reads a value that arrives encoded twice', function (string $from, string $to) {
    $this->get($from.'?q=caf%25C3%25A9&r=a%2526b')->assertRedirect($to.'?q=caf%C3%A9&r=a%26b');
})->with('rules');

it('strips a parameter whatever the case or encoding of its name', function (string $query) {
    $this->get('/old?'.$query)->assertRedirect('/new?keep=1');
})->with([
    'plain' => 'keep=1&gclid=abc',
    'upper case' => 'keep=1&GCLID=abc',
    'encoded name' => 'keep=1&%67clid=abc',
    'name encoded twice' => 'keep=1&%2567clid=abc',
    'whole pair encoded' => 'keep=1&gclid%3Dabc',
    'whole pair encoded twice' => 'keep=1&gclid%253Dabc',
]);

it('does not let a stripped name ride along inside a value', function () {
    // The destination reads one parameter, q, whose value is "a&gclid=abc". It never
    // sees a gclid parameter.
    $this->get('/old?q=a%26gclid%3Dabc')->assertRedirect('/new?q=a%26gclid%3Dabc');
});

it('strips a parameter hidden behind an encoded ampersand in a name', function () {
    $this->get('/old?keep=1&x%26gclid=abc')->assertRedirect('/new?keep=1&x=');
});

it('passes on only one of a parameter repeated in another case', function () {
    // The request's query string reaches the addon sorted by name, so "A" comes first.
    $this->get('/old?a=1&A=2')->assertRedirect('/new?A=2');
});
