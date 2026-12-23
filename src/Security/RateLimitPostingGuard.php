<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Security;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * How often one user may post: topics and replies share the allowance
 * (stijnhau_forum.limiter). Runs after the app's own guards, so a post one of
 * those refuses doesn't use any of it. The key is the user's id, for an app
 * that spends the same limiter elsewhere.
 */
final readonly class RateLimitPostingGuard implements PostingGuardInterface
{
    public function __construct(private RateLimiterFactoryInterface $limiter)
    {
    }

    public function assertMayPost(ForumUserInterface $author, \DateTimeImmutable $now): void
    {
        if (!$this->limiter->create((string) $author->getId())->consume()->isAccepted()) {
            throw ForumException::postingTooFast();
        }
    }
}
