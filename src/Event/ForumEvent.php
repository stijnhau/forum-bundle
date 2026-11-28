<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Event;

use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Model\ForumUserInterface;

/**
 * Dispatched after a forum change is flushed (for deletions: just before,
 * while the topic/post can still be read). `actor` did it; for a
 * moderation action compare it with the post's/topic's author.
 */
abstract class ForumEvent
{
    public function __construct(
        public readonly ForumUserInterface $actor,
        public readonly AbstractForumTopic $topic,
        public readonly ?AbstractForumPost $post = null,
    ) {
    }

    public function isByAuthor(): bool
    {
        $author = null !== $this->post ? $this->post->getAuthor() : $this->topic->getAuthor();

        return $author === $this->actor || (null !== $author->getId() && $author->getId() === $this->actor->getId());
    }
}
