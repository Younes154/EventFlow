<?php

namespace App\Tests\Api;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\RegistrationStatus;
use App\Message\GenerateTicket;
use Stripe\WebhookSignature;

final class StripeWebhookTest extends ApiTestCase
{
    private const PAYLOAD = '{"id":"evt_1","object":"event","type":"checkout.session.completed","data":{"object":{"id":"cs_test_1","object":"checkout.session","payment_status":"paid"}}}';

    public function testInvalidSignatureIsRejected(): void
    {
        $registration = $this->createPendingRegistration();

        $this->sendWebhook(self::PAYLOAD, WebhookSignature::generateSignatureHeader(self::PAYLOAD, 'mauvais secret'));

        $this->assertResponseStatusCodeSame(400);
        $this->assertStringNotContainsString($_SERVER['STRIPE_WEBHOOK_SECRET'], static::getClient()->getResponse()->getContent(false));
        $this->assertSame(RegistrationStatus::PendingPayment, $this->reload($registration));
    }

    public function testModifiedPayloadIsRejected(): void
    {
        $signature = WebhookSignature::generateSignatureHeader(self::PAYLOAD, $_SERVER['STRIPE_WEBHOOK_SECRET']);

        $this->sendWebhook(str_replace('cs_test_1', 'cs_test_2', self::PAYLOAD), $signature);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testValidWebhookMarksRegistrationAsPaid(): void
    {
        $registration = $this->createPendingRegistration();

        $this->sendWebhook(self::PAYLOAD, WebhookSignature::generateSignatureHeader(self::PAYLOAD, $_SERVER['STRIPE_WEBHOOK_SECRET']));

        $this->assertResponseStatusCodeSame(204);
        $this->assertEquals([new GenerateTicket($registration->getId())], $this->getQueuedMessages());
        $this->assertSame(RegistrationStatus::Paid, $this->reload($registration));
    }

    public function testSameEventIsProcessedOnlyOnce(): void
    {
        $registration = $this->createPendingRegistration();
        $signature = WebhookSignature::generateSignatureHeader(self::PAYLOAD, $_SERVER['STRIPE_WEBHOOK_SECRET']);
        $this->sendWebhook(self::PAYLOAD, $signature);

        // Remise en attente : un deuxième traitement la repasserait à « payée ».
        $this->em->refresh($registration);
        $registration->setStatus(RegistrationStatus::PendingPayment);
        $this->em->flush();
        $this->sendWebhook(self::PAYLOAD, $signature);

        $this->assertResponseStatusCodeSame(204);
        $this->assertSame([], $this->getQueuedMessages());
        $this->assertSame(RegistrationStatus::PendingPayment, $this->reload($registration));
    }

    public function testPaidRegistrationCannotBeCancelled(): void
    {
        $registration = $this->createPendingRegistration();
        $registration->setStatus(RegistrationStatus::Paid);
        $this->em->flush();

        $this->createAuthenticatedClient('alice@eventflow.test')->request('DELETE', '/api/registrations/'.$registration->getId());

        $this->assertResponseStatusCodeSame(409);
    }

    public function testEventWithPaidPlacesCannotBeDeleted(): void
    {
        $registration = $this->createPendingRegistration();
        $registration->setStatus(RegistrationStatus::Paid);
        $this->createUser('admin@eventflow.test', roles: ['ROLE_ADMIN']);

        $this->createAuthenticatedClient('admin@eventflow.test')->request('DELETE', '/api/events/'.$registration->getEvent()->getId());

        $this->assertResponseStatusCodeSame(409);
    }

    private function sendWebhook(string $payload, string $signature): void
    {
        static::createClient()->request('POST', '/api/webhooks/stripe', [
            'body' => $payload,
            'headers' => ['Accept' => '*/*', 'Content-Type' => 'application/json', 'Stripe-Signature' => $signature],
        ]);
    }

    private function createPendingRegistration(): Registration
    {
        $event = (new Event())
            ->setTitle('Concert')
            ->setLocation('Amphi')
            ->setPrice(1000)
            ->setStartsAt(new \DateTimeImmutable('+1 week'));
        $registration = (new Registration($this->createUser('alice@eventflow.test'), $event, RegistrationStatus::PendingPayment))
            ->setCheckoutSessionId('cs_test_1');
        $this->em->persist($event);
        $this->em->persist($registration);
        $this->em->flush();

        return $registration;
    }

    private function reload(Registration $registration): RegistrationStatus
    {
        $this->em->clear();

        return $this->em->find(Registration::class, $registration->getId())->getStatus();
    }
}
