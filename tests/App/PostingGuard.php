<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests\App;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Model\ForumUserInterface;
use Stijnhau\ForumBundle\Security\PostingGuardInterface;

final class PostingGuard implements PostingGuardInterface
{
    /** @var list<string> */
    public array $muted = [];

    public function assertMayPost(ForumUserInterface $author, \DateTimeImmutable $now): void
    {
        if (\in_array($author->getForumDisplayName(), $this->muted, true)) {
            throw ForumException::muted();
        }
    }
}
