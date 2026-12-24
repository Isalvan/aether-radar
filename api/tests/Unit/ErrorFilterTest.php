<?php

namespace App\Tests\Unit;

use App\Errors\ErrorFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Sentry\UserDataBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

final class ErrorFilterTest extends TestCase
{
    public function testAETHERERRORES2ElAvisoNoLlevaImportesNiCorreos(): void
    {
        $sent = $this->filter(new \RuntimeException('Silla de roble a 129,95 € para ana@example.com'));

        self::assertNotNull($sent);
        [$exception] = $sent->getExceptions();
        self::assertSame(\RuntimeException::class, $exception->getType());
        self::assertSame('[filtrado]', $exception->getValue());
        $frame = $exception->getStacktrace()?->getFrame(0);
        self::assertSame(['/src/Tracking/CheckPrice.php', 12, []], [$frame?->getFile(), $frame?->getLine(), $frame?->getVars()]);
        self::assertSame([], $sent->getRequest());
        self::assertSame([], $sent->getExtra());
        self::assertSame([], $sent->getBreadcrumbs());
        self::assertNull($sent->getUser());
        self::assertNull($sent->getServerName());
        self::assertSame('radar@1', $sent->getRelease());
        self::assertSame('/api/products/:id/buy', $sent->getTransaction());
    }

    public function testLosMensajesDePhpSeEntiendenSinSusValores(): void
    {
        $sent = $this->filter(new \TypeError('Unsupported operand types: string + int en "129,95" línea 12'));

        self::assertSame('Unsupported operand types: string + int en [filtrado] línea #', $sent?->getExceptions()[0]->getValue());
    }

    /** @return iterable<string, array{\Throwable}> */
    public static function expected(): iterable
    {
        yield 'no encontrado' => [new NotFoundHttpException('No encuentro ese producto.')];
        yield 'Aether caído' => [new ServiceUnavailableHttpException()];
        yield 'sin sesión' => [new BadCredentialsException()];
    }

    #[DataProvider('expected')]
    public function testLoPrevistoNoAvisa(\Throwable $error): void
    {
        self::assertNull($this->filter($error));
    }

    private function filter(\Throwable $error): ?Event
    {
        $event = Event::createEvent();
        $event->setRelease('radar@1');
        $event->setTransaction('/api/products/0190aaaa-1/buy?precio=129');
        $event->setRequest(['url' => 'https://radar.aether.test/api/products?q=ana@example.com']);
        $event->setExtra(['precio' => 12995]);
        $event->setUser(UserDataBag::createFromUserIdentifier('ana'));
        $event->setServerName('servidor');
        $event->setBreadcrumb([new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'sql', '129,95')]);
        $trace = new Stacktrace([new Frame('check', '/src/Tracking/CheckPrice.php', 12, null, null, ['precio' => 12995])]);
        $event->setExceptions([new ExceptionDataBag($error, $trace)]);

        return (new ErrorFilter())($event, EventHint::fromArray(['exception' => $error]));
    }
}
