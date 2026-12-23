<?php

namespace AltDesign\AltRedirect\Http\Middleware;

use AltDesign\AltRedirect\Contracts\RepositoryInterface;
use AltDesign\AltRedirect\Helpers\URISupport;
use Closure;
use Illuminate\Http\Request;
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
            if (in_array($to, $candidates, true)) {
                return $next($request);
            }
            if (! ($redirect['sites'] ?? false) || (in_array(Site::current(), $redirect['sites']))) {
                return $this->redirectWithPreservedParams($to, $redirect['redirect_type'] ?? 301);
            }
        }

        // Regex checks
        $uri = URISupport::uriWithFilteredQueryStrings();
        $subjects = array_values(array_unique([$uri, $this->decodeUnicodeEscapes($uri)]));

        foreach ($repository->getRegex('redirects') as $redirect) {
            $from = $redirect['from'];

            // Determine if the pattern is already delimited
            $isDelimited = @preg_match($from, '') !== false;
            $pattern = $isDelimited ? $from : '#'.$from.'#u';

            // Handle the ? hack for non-delimited patterns
            if (! $isDelimited && ! $this->matchesAny($pattern, $subjects) && strpos($from, '?') !== false && strpos($from, '\?') === false) {
                $pattern = '#'.str_replace('?', '\?', $from).'#u';
            }

            foreach ($subjects as $subject) {
                if (preg_match($pattern, $subject)) {
                    $redirectTo = preg_replace($pattern, $redirect['to'], $subject);
                    if (! ($redirect['sites'] ?? false) || (in_array(Site::current(), $redirect['sites']))) {
                        return $this->redirectWithPreservedParams($redirectTo ?? '/', $redirect['redirect_type'] ?? 301);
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

    private function redirectWithPreservedParams($to, $status)
    {
        $stripKeys = [];
        $repository = app(RepositoryInterface::class);
        foreach ($repository->all('query-strings') as $item) {
            if ($item['strip'] ?? false) {
                $stripKeys[] = strtolower($item['query_string']);
            }
        }

        // Parse raw query string to handle double-encoding and duplicates
        $rawQueryString = request()->getQueryString();
        $filteredStrings = [];
        $seenKeys = [];

        if ($rawQueryString) {
            $parsedParams = $this->parseQueryString($rawQueryString);

            foreach ($parsedParams as $key => $value) {
                $normalizedKey = strtolower($key);
                // Strip only parameters marked with strip:true, preserve all others
                if (! in_array($normalizedKey, $stripKeys) && ! isset($seenKeys[$normalizedKey])) {
                    $seenKeys[$normalizedKey] = true;
                    $filteredStrings[] = sprintf('%s=%s', urlencode($key), urlencode($value));
                }
            }
        }

        if ($filteredStrings) {
            $to .= str_contains($to, '?') ? '&' : '?';
            $to .= implode('&', $filteredStrings);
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
