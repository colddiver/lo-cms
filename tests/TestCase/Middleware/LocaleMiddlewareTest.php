<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\LocaleMiddleware;
use App\Test\TestCase\SeededTestCase;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\I18n\I18n;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class LocaleMiddlewareTest extends SeededTestCase
{
    /**
     * @param array<string, mixed> $config Request config
     * @return string Locale chosen
     */
    private function choose(array $config): string
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
        (new LocaleMiddleware())->process(new ServerRequest($config), $handler);

        return I18n::getLocale();
    }

    public function testOrderOfPrecedence(): void
    {
        $this->assertSame('en_CA', $this->choose([]));
        $this->assertSame('fr_CA', $this->choose(['environment' => ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9,en;q=0.5']]));
        $this->assertSame('fr_CA', $this->choose(['environment' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE,fr;q=0.5']]));
        $this->assertSame('en_CA', $this->choose(['environment' => ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']]));

        $session = new Session();
        $session->write(LocaleMiddleware::SESSION_KEY, 'fr_CA');
        $this->assertSame('fr_CA', $this->choose(['session' => $session, 'environment' => ['HTTP_ACCEPT_LANGUAGE' => 'en']]));
        $this->assertSame('en_CA', $this->choose(['session' => $session, 'query' => ['lang' => 'en_CA']]));
        // Inactive or unknown languages are ignored.
        $this->assertSame('fr_CA', $this->choose(['session' => $session, 'query' => ['lang' => 'xx_YY']]));
    }
}
