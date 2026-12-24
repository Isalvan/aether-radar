<?php

namespace App\Errors;

use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;

/** Lo que sale hacia Sentry: el tipo de fallo y dónde ocurrió, nunca precios, productos ni cuentas. */
final class ErrorFilter
{
    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        // Respuestas previstas: sin permiso, no encontrado, datos no válidos, Aether o Flowt caídos.
        $error = $hint?->exception;
        if (
            $error instanceof HttpExceptionInterface
            || $error instanceof AccessDeniedException
            || $error instanceof AuthenticationException
            || $error instanceof SerializerException
            || [] === $event->getExceptions()
        ) {
            return null;
        }

        // Se monta un aviso nuevo con lo justo, en vez de quitar cosas del que prepara Sentry.
        $clean = Event::createEvent($event->getId());
        $clean->setLevel($event->getLevel());
        $clean->setRelease($event->getRelease());
        $clean->setEnvironment($event->getEnvironment());
        // La ruta, sin parámetros ni identificadores.
        $clean->setTransaction(preg_replace(['/\?.*/s', '#/[^/]*\d[^/]*#'], ['', '/:id'], $event->getTransaction() ?? ''));
        $clean->setExceptions(array_map($this->exception(...), $event->getExceptions()));

        return $clean;
    }

    private function exception(ExceptionDataBag $exception): ExceptionDataBag
    {
        // Solo los mensajes de PHP dicen algo del código: los demás pueden llevar datos.
        $isPhpError = is_a($exception->getType(), \Error::class, true) && !str_contains($exception->getType(), '\\');
        $exception->setValue($isPhpError ? $this->mask($exception->getValue()) : '[filtrado]');

        if (null !== $trace = $exception->getStacktrace()) {
            $exception->setStacktrace(new Stacktrace(array_map(
                static fn (Frame $frame) => new Frame($frame->getFunctionName(), $frame->getFile(), $frame->getLine(), $frame->getRawFunctionName(), $frame->getAbsoluteFilePath(), [], $frame->isInApp()),
                $trace->getFrames(),
            )));
        }

        return $exception;
    }

    private function mask(string $message): string
    {
        return (string) preg_replace(['/"[^"]*"|\'[^\']*\'/', '/[^\s@]+@[^\s@]+/', '/\d+(?:[.,]\d+)*/'], ['[filtrado]', '[filtrado]', '#'], $message);
    }
}
