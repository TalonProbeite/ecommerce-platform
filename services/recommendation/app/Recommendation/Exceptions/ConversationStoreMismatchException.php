<?php

declare(strict_types=1);

namespace App\Recommendation\Exceptions;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final class ConversationStoreMismatchException extends UnprocessableEntityHttpException
{
    public function __construct(
        public readonly string $conversationId,
        public readonly string $requestedStoreId,
        public readonly string $conversationStoreId,
    ) {
        parent::__construct('Conversation does not belong to the requested store.');
    }
}
