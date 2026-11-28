<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

/**
 * What the forum needs from the app's user entity. The bundle's mapped
 * superclasses point at this interface; the bundle resolves it to the
 * configured `stijnhau_forum.user_class` (Doctrine resolve_target_entities).
 */
interface ForumUserInterface
{
    public function getId(): ?int;

    /** The name shown next to a post, and in "removed by ..." notes. */
    public function getForumDisplayName(): string;

    /** Moderators edit/remove anyone's posts and delete anyone's topics. */
    public function isForumModerator(): bool;
}
