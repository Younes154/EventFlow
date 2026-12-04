<?php

namespace App\Payment;

use App\Entity\Registration;
use Psr\Log\LoggerInterface;
use Stripe\ApiRequestor;
use Stripe\Checkout\Session;
use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')] private readonly string $secretKey,
        #[Autowire(env: 'FRONT_URL')] private readonly string $frontUrl,
        private readonly LoggerInterface $logger,
    ) {
        // Par défaut, la bibliothèque attend jusqu'à 80 secondes un Stripe en panne.
        ApiRequestor::setHttpClient((new CurlClient())->setConnectTimeout(5)->setTimeout(10));
    }

    public function getCheckoutUrl(Registration $registration): string
    {
        return $this->callStripe(fn (): string => $this->openCheckout($registration));
    }

    public function closeCheckout(Registration $registration): bool
    {
        return $this->callStripe(function () use ($registration): bool {
            $session = $this->findSession($registration);
            if (Session::STATUS_OPEN === $session?->status) {
                $session->expire();
            }

            return Session::STATUS_COMPLETE !== $session?->status;
        });
    }

    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    private function callStripe(callable $call): mixed
    {
        try {
            return $call();
        } catch (ExceptionInterface $e) {
            // Panne réseau, mauvaise clé, erreur de Stripe : l'inscription reste en attente, l'utilisateur pourra réessayer.
            $this->logger->error('Stripe est indisponible.', ['exception' => $e]);

            throw new ServiceUnavailableHttpException(message: 'Paiement indisponible, réessayez plus tard.', previous: $e);
        }
    }

    private function openCheckout(Registration $registration): string
    {
        // Une page de paiement encore ouverte est réutilisée : impossible de payer deux fois la même place.
        $session = $this->findSession($registration);
        if (Session::STATUS_OPEN === $session?->status) {
            return $session->url;
        }
        if (Session::STATUS_COMPLETE === $session?->status) {
            throw new ConflictHttpException('Votre paiement est déjà reçu, il est en cours de confirmation.');
        }

        $event = $registration->getEvent();
        $session = $this->stripe()->checkout->sessions->create([
            'mode' => 'payment',
            // Carte seulement : le paiement est immédiat, alors qu'un virement n'arrive que plusieurs jours après.
            'allowed_payment_method_types' => ['card'],
            'customer_email' => $registration->getUser()->getEmail(),
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $event->getPrice(),
                    'product_data' => ['name' => $event->getTitle()],
                ],
            ]],
            'success_url' => $this->frontUrl.'/events?payment=success',
            'cancel_url' => $this->frontUrl.'/events?payment=cancelled',
        ]);
        $registration->setCheckoutSessionId($session->id);

        return $session->url;
    }

    private function findSession(Registration $registration): ?Session
    {
        if (null === $registration->getCheckoutSessionId()) {
            return null;
        }

        try {
            return $this->stripe()->checkout->sessions->retrieve($registration->getCheckoutSessionId());
        } catch (InvalidRequestException $e) {
            // Page inconnue de ce compte Stripe (la clé a changé) : personne ne peut plus la payer ici.
            return 'resource_missing' === $e->getStripeCode() ? null : throw $e;
        }
    }

    private function stripe(): StripeClient
    {
        return new StripeClient($this->secretKey);
    }
}
