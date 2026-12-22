<?php

use AltDesign\AltRedirect\Contracts\RepositoryInterface;
use Illuminate\Http\UploadedFile;
use Statamic\Facades\User;

beforeEach(fn () => config(['alt-redirect.driver' => 'file']));

it('serves the page when a redirect points at its own address', function (string $to) {
    app(RepositoryInterface::class)->save('redirects', [
        'id' => 'self-redirect-test',
        'from' => '/news/article',
        'to' => $to,
        'redirect_type' => 301,
        'sites' => ['default'],
    ]);

    $this->get('/news/article')->assertNotFound();
})->with(['/news/article', '/news/article/', 'news/article', 'news/article/']);

it('serves the page when a redirect points at its own full URL', function () {
    app(RepositoryInterface::class)->save('redirects', [
        'id' => 'self-redirect-test',
        'from' => '/news/article',
        'to' => url('/news/article'),
        'redirect_type' => 301,
        'sites' => ['default'],
    ]);

    $this->get('/news/article')->assertNotFound();
});

it('skips an imported redirect that points at its own address', function (string $to) {
    $file = UploadedFile::fake()->createWithContent(
        'redirects.csv',
        "from,to,redirect_type,sites,id\n/news/article,$to,301,default,self\n/old,/new,301,default,other\n"
    );

    $this->actingAs(User::make()->makeSuper()->save())
        ->post(cp_route('alt-redirect.import'), ['file' => $file])
        ->assertRedirect();

    $redirects = app(RepositoryInterface::class)->all('redirects');

    expect(collect($redirects)->pluck('from')->all())->toBe(['/old']);
})->with(['/news/article', '/news/article/', 'news/article']);

it('refuses a control panel redirect that points at its own address', function () {
    $this->actingAs(User::make()->makeSuper()->save())
        ->postJson(cp_route('alt-redirect.create'), [
            'from' => '/news/article',
            'to' => 'news/article',
            'redirect_type' => '301',
            'sites' => ['default'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from', 'to']);
});
