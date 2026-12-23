<?php

namespace AltDesign\AltRedirect\Http\Middleware;

use AltDesign\AltRedirect\Contracts\RepositoryInterface;
use AltDesign\AltRedirect\Helpers\RedirectType;
use AltDesign\AltRedirect\Helpers\URISupport;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Statamic\Facades\Site;
use Symfony\Component\HttpFoundation\Response;

class CheckForRedirects
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $repository = app(RepositoryInterface::class);

        // Grab path, make alternate / permutation
        $pathOnly = URISupport::path();
        if (str_ends_with($pathOnly, '/')) {
            $permuPathOnly = substr($pathOnly, 0, strlen($pathOnly) - 1);
        } else {
            $permuPathOnly = $pathOnly.'/';
        }

        $path = URISupport::uriWithFilteredQueryStrings($pathOnly);
        $permuPath = URISupport::uriWithFilteredQueryStrings($permuPathOnly);
        $candidates = array_values(array_unique([
            $path,
            $permuPath,
            $pathOnly,
            $permuPathOnly,
            $this->decodeUnicodeEscapes($path),
            $this->decodeUnicodeEscapes($permuPath),
            $this->decodeUnicodeEscapes($pathOnly),
            $this->decodeUnicodeEscapes($permuPathOnly),
        ]));

        // Check simple redirects
        $redirect = null;
        foreach ($candidates as $candidate) {
            if ($redirect = $repository->find('redirects', 'from', $candidate)) {
                break;
            }
        }

        if ($redirect) {
            $to = $redirect['to'] ?? '/';
            // There's no need to redirect.
            $target = Str::chopStart($to, $request->root());
            if (collect($candidates)->contains(fn (string $candidate) => URISupport::isSameAddress($target, $candidate))) {
                return $next($request);
            }
            if (! ($redirect['sites'] ?? false) || (in_array(Site::current(), $redirect['sites']))) {
                return $this->redirectWithPreservedParams($to, RedirectType::resolve($redirect['redirect_type'] ?? null));
            }
        }

        // Regex checks
        $uri = URISupport::uriWithFilteredQueryStrings();
        $pathSubjects = [$pathOnly, $this->decodeUnicodeEscapes($pathOnly)];
        $uriSubjects = [$uri, $this->decodeUnicodeEscapes($uri)];
        $pathFirst = array_unique([...$pathSubjects, ...$uriSubjects]);
        $uriFirst = array_unique([...$uriSubjects, ...$pathSubjects]);

        foreach ($repository->getRegex('redirects') as $redirect) {
            $from = $redirect['from'];

            // Determine if the pattern is already delimited
            $isDelimited = @preg_match($from, '') !== false;
            $pattern = $isDelimited ? $from : '#'.$from.'#u';

            // Handle the ? hack for non-delimited patterns
            if (! $isDelimited && ! $this->matchesAny($pattern, $pathFirst) && strpos($from, '?') !== false && strpos($from, '\?') === false) {
                $pattern = '#'.str_replace('?', '\?', $from).'#u';
            }

            foreach ($this->isWrittenForQueryString($pattern) ? $uriFirst : $pathFirst as $subject) {
                if (preg_match($pattern, $subject)) {
                    $redirectTo = preg_replace($pattern, $redirect['to'], $subject) ?? '/';
                    // Matching the path again after a redirect to that same path would never end.
                    if (! in_array($subject, $uriSubjects, true) && $this->isCurrentPath($redirectTo)) {
                        break;
                    }
                    if (! ($redirect['sites'] ?? false) || (in_array(Site::current(), $redirect['sites']))) {
                        return $this->redirectWithPreservedParams($redirectTo, RedirectType::resolve($redirect['redirect_type'] ?? null));
                    }
                }
            }
        }

        // No redirect
        return $next($request);
    }

    private function decodeUnicodeEscapes(string $uri): string
    {
        return preg_replace_callback(
            '/(?:%[89a-f][0-9a-f])+/i',
            fn (array $matches) => rawurldecode($matches[0]),
            $uri
        ) ?? $uri;
    }

    private function matchesAny(string $pattern, array $subjects): bool
    {
        foreach ($subjects as $subject) {
            if (preg_match($pattern, $subject)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a regex rule matches a literal question mark, escaped or in a character class, so needs
     * the query string in its subject.
     */
    private function isWrittenForQueryString(string $pattern): bool
    {
        return preg_match('/\\\\\?|\[(?!\^)[^\]]*\?/', $pattern) === 1;
    }

    private function isCurrentPath(string $to): bool
    {
        $path = Str::before(Str::before(Str::chopStart($to, request()->root()), '#'), '?');

        return URISupport::isSameAddress(
            $this->decodeUnicodeEscapes($path),
            $this->decodeUnicodeEscapes(URISupport::path())
        );
    }

    private function redirectWithPreservedParams(string $to, int $status): Response
    {
        $stripKeys = [];
        $repository = app(RepositoryInterface::class);
        foreach ($repository->all('query-strings') as $item) {
            if ($item['strip'] ?? false) {
                $stripKeys[] = strtolower($item['query_string']);
            }
        }

        $targetParams = $this->parseQueryString(parse_url($to, PHP_URL_QUERY) ?: null);
        $filteredStrings = [];
        $seenKeys = [];

        foreach ($this->parseQueryString(request()->getQueryString()) as $key => $value) {
            $normalizedKey = strtolower($key);
            $isInTarget = ($targetParams[$key] ?? null) === $value;
            // Strip only parameters marked with strip:true, preserve all others
            if (! $isInTarget && ! in_array($normalizedKey, $stripKeys) && ! isset($seenKeys[$normalizedKey])) {
                $seenKeys[$normalizedKey] = true;
                $filteredStrings[] = http_build_query([$key => $value]);
            }
        }

        if ($filteredStrings) {
            $fragment = strstr($to, '#') ?: '';
            $to = Str::before($to, '#');
            $to .= str_contains($to, '?') ? '&' : '?';
            $to .= implode('&', $filteredStrings).$fragment;
        }

        return redirect($to, $status, config('alt-redirect.headers', []));
    }

    /**
     * Parse a query string whose names and values may be encoded more than once.
     *
     * The string is split into parameters before anything is decoded, so an encoded "&", "="
     * or "+" inside a value stays part of that value. Each name and value is then decoded
     * until nothing encoded is left. If decoding a name uncovers a "=" or "&", the separators
     * themselves were encoded, and that pair is read as a query string of its own so a
     * stripped parameter cannot be hidden inside it.
     *
     * @return array<int|string, mixed>
     */
    private function parseQueryString(?string $queryString): array
    {
        $pairs = [];

        foreach (explode('&', (string) $queryString) as $pair) {
            [$rawKey, $rawValue] = array_pad(explode('=', $pair, 2), 2, null);
            $key = $this->decodeFully($rawKey);
            $value = $rawValue === null ? null : $this->decodeFully($rawValue);

            if (str_contains($key, '=') || str_contains($key, '&')) {
                $pairs[] = $value === null ? $key : $key.'='.$value;

                continue;
            }

            $pairs[] = $value === null ? urlencode($key) : urlencode($key).'='.urlencode($value);
        }

        parse_str(implode('&', $pairs), $params);

        return $params;
    }

    /**
     * Decode one name or value from a query string, then again for as long as it is still
     * percent-encoded. Only the first pass reads "+" as a space: after it, a "+" is a real
     * plus sign.
     */
    private function decodeFully(string $encoded): string
    {
        $decoded = urldecode($encoded);

        while (preg_match('/%[0-9a-fA-F]{2}/', $decoded)) {
            $decoded = rawurldecode($decoded);
        }

        return $decoded;
    }
}
