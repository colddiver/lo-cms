<?php
declare(strict_types=1);

namespace App\Middleware;

use App\I18n\Locales;
use Cake\Http\ServerRequest;
use Cake\I18n\I18n;
use Locale;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Chooses the locale for the request, before authentication:
 *
 * 1. `?lang=fr_CA` (this request only: links to a document in a language);
 * 2. the language switch, kept in the session (`Config.language`);
 * 3. the browser's Accept-Language, restricted to the active locales
 *    (as CakePHP's LocaleSelectorMiddleware does);
 * 4. the default language.
 *
 * The signed-in user's preference, which comes first, is applied by
 * AppController once the identity is known.
 */
class LocaleMiddleware implements MiddlewareInterface
{
    public const SESSION_KEY = 'Config.language';

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $query = $request->getQueryParams();
        $locale = Locales::match(is_string($query['lang'] ?? null) ? $query['lang'] : null);
        $source = 'query';

        if ($locale === null) {
            $session = $request instanceof ServerRequest ? $request->getSession() : null;
            $locale = $session?->check(self::SESSION_KEY) ? Locales::match((string)$session->read(self::SESSION_KEY)) : null;
            $source = 'session';
        }
        if ($locale === null) {
            $locale = $this->fromAcceptLanguage($request->getHeaderLine('Accept-Language'));
            $source = 'browser';
        }
        if ($locale === null) {
            $locale = Locales::default();
            $source = 'default';
        }

        I18n::setLocale($locale);

        return $handler->handle($request->withAttribute('localeSource', $source));
    }

    /**
     * @param string $header Accept-Language
     * @return string|null
     */
    protected function fromAcceptLanguage(string $header): ?string
    {
        if ($header === '') {
            return null;
        }
        $active = array_keys(Locales::active());
        $best = Locale::lookup($active, (string)Locale::acceptFromHttp($header), true);
        if ($best !== '' && $best !== null) {
            return Locales::match($best);
        }
        // acceptFromHttp only gives the first choice; try the rest in order.
        foreach (explode(',', $header) as $part) {
            $match = Locales::match(trim(explode(';', $part)[0]));
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }
}
