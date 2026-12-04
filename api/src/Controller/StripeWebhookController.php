<?php

namespace App\Controller;

use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Stripe appelle cette adresse pour annoncer un paiement. C'est la SEULE façon de confirmer une inscription payante.
 * Pas de JWT ici : c'est la signature qui prouve que l'appel vient de Stripe.
 */
final class StripeWebhookController
{
    public function __construct(
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')] private readonly string $webhookSecret,
        private readonly RegistrationRepository $registrations,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/webhooks/stripe', name: 'stripe_webhook', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $event = $this->verify($request);

        if (Event::CHECKOUT_SESSION_COMPLETED === $event->type) {
            /** @var Session $session */
            $session = $event->data->object;
            $this->confirm($session);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function verify(Request $request): Event
    {
        // Sans secret, n'importe qui pourrait calculer une signature valable.
        if ('' === $this->webhookSecret) {
            throw new ServiceUnavailableHttpException(message: 'STRIPE_WEBHOOK_SECRET n\'est pas configuré.');
        }

        try {
            return Webhook::constructEvent($request->getContent(), $request->headers->get('Stripe-Signature', ''), $this->webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            throw new BadRequestHttpException('Signature ou contenu invalide.', $e);
        }
    }

    private function confirm(Session $session): void
    {
        $registration = $this->registrations->findOneBy(['checkoutSessionId' => $session->id]);
        if (!$registration instanceof Registration || Session::PAYMENT_STATUS_PAID !== $session->payment_status) {
            $this->logger->warning('Paiement Stripe sans inscription à confirmer.', ['session' => $session->id]);

            return;
        }

        $registration->setStatus(RegistrationStatus::Paid);
        $this->em->flush();
    }
}
