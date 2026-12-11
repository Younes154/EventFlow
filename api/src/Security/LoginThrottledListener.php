<?php

namespace App\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Response\JWTAuthenticationFailureResponse;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Trop d'essais de connexion : répondre 429 plutôt que 401, pour que le front puisse le dire.
 * La limite elle-même est réglée dans security.yaml (login_throttling).
 */
#[AsEventListener(event: Events::AUTHENTICATION_FAILURE)]
final class LoginThrottledListener
{
    public function __invoke(AuthenticationFailureEvent $event): void
    {
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            $event->setResponse(new JWTAuthenticationFailureResponse(
                'Trop de tentatives, réessayez dans une minute.',
                Response::HTTP_TOO_MANY_REQUESTS,
            ));
        }
    }
}
