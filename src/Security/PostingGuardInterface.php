<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Security;

use Stijnhau\ForumBundle\Model\ForumUserInterface;

/**
 * Runs before every new topic or reply - the app's hook for mutes, bans,
 * rate limits, unverified accounts... Throw to refuse (a ForumException, or
 * whatever exception the app's controllers already turn into an error).
 *
 * Every service implementing this is picked up automatically
 * (tag `stijnhau_forum.posting_guard`).
 */
interface PostingGuardInterface
{
    public function assertMayPost(ForumUserInterface $author, \DateTimeImmutable $now): void;
}
