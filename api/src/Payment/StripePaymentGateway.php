<?php

namespace App\Payment;

use App\Entity\Registration;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')] private readonly string $secretKey,
        #[Autowire(env: 'FRONT_URL')] private readonly string $frontUrl,
    ) {
    }

    public function getCheckoutUrl(Registration $registration): string
    {
        $sessions = (new StripeClient($this->secretKey))->checkout->sessions;

        // Une page de paiement encore ouverte est réutilisée : impossible de payer deux fois la même place.
        if (null !== $registration->getCheckoutSessionId()) {
            $session = $sessions->retrieve($registration->getCheckoutSessionId());
            if (Session::STATUS_OPEN === $session->status) {
                return $session->url;
            }
            if (Session::STATUS_COMPLETE === $session->status) {
                throw new ConflictHttpException('Votre paiement est déjà reçu, il est en cours de confirmation.');
            }
        }

        $event = $registration->getEvent();
        $session = $sessions->create([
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
}
