<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsEventListener(event: KernelEvents::EXCEPTION)]
final class ApiExceptionListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $throwable = $event->getThrowable();

        if ($throwable instanceof AuthenticationException) {
            $event->setResponse(new JsonResponse([
                'error' => $throwable->getMessage(),
            ], Response::HTTP_UNAUTHORIZED));

            return;
        }

        if ($throwable instanceof AccessDeniedException) {
            $event->setResponse(new JsonResponse([
                'error' => 'Access denied.',
            ], Response::HTTP_FORBIDDEN));

            return;
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $statusCode = $throwable->getStatusCode();
            $previous = $throwable->getPrevious();

            if ($previous instanceof ValidationFailedException) {
                $errors = [];
                foreach ($previous->getViolations() as $violation) {
                    $errors[$violation->getPropertyPath()][] = $violation->getMessage();
                }

                $event->setResponse(new JsonResponse([
                    'error' => 'Validation failed.',
                    'violations' => $errors,
                ], $statusCode));

                return;
            }

            $message = $throwable->getMessage() ?: (Response::$statusTexts[$statusCode] ?? 'Error');
            if ($statusCode === Response::HTTP_NOT_FOUND && str_contains($message, 'object not found')) {
                $message = 'Resource not found.';
            }

            $event->setResponse(new JsonResponse([
                'error' => $message,
            ], $statusCode, $throwable->getHeaders()));
        }
    }
}
