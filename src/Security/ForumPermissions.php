<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Security;

use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Model\ForumUserInterface;

/**
 * Who may do what to existing topics and posts. Moderators
 * (ForumUserInterface::isForumModerator()) may do everything; authors may
 * delete their own topics and replies only when `authors_may_delete` is on.
 * Editing and removing (the soft, history-keeping kind) is for moderators.
 */
final class ForumPermissions
{
    public function __construct(private readonly bool $authorsMayDelete)
    {
    }

    public function canDeleteTopic(ForumUserInterface $actor, AbstractForumTopic $topic): bool
    {
        return $actor->isForumModerator() || ($this->authorsMayDelete && self::same($actor, $topic->getAuthor()));
    }

    public function canDeletePost(ForumUserInterface $actor, AbstractForumPost $post): bool
    {
        return $actor->isForumModerator() || ($this->authorsMayDelete && self::same($actor, $post->getAuthor()));
    }

    public function canModerate(ForumUserInterface $actor): bool
    {
        return $actor->isForumModerator();
    }

    public static function same(ForumUserInterface $a, ForumUserInterface $b): bool
    {
        return $a === $b || (null !== $a->getId() && $a->getId() === $b->getId());
    }
}
