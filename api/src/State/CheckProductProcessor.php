<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\CheckPrice;
use App\Tracking\CheckPriceHandler;
use App\Tracking\ProductAssessor;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/** @implements ProcessorInterface<mixed, Product> */
final class CheckProductProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly MessageBusInterface $bus,
        private readonly ProductAssessor $assessor,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $product = $this->context->product($uriVariables);
        if (null === $product->getUrl() || !$product->isOpen()) {
            throw new ConflictHttpException('Este producto no se lee de ninguna tienda.');
        }
        $wait = \sprintf('-%d minutes', CheckPriceHandler::MIN_MINUTES);
        if ($product->getLastCheckedAt() > $this->clock->now()->modify($wait)) {
            throw new TooManyRequestsHttpException(CheckPriceHandler::MIN_MINUTES * 60, 'Lo acabo de mirar. Prueba en unos minutos.');
        }
        $this->bus->dispatch(new CheckPrice($product->getId()->toRfc4122()));
        $this->assessor->assess([$product]);

        return $product;
    }
}
