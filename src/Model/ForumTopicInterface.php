<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

/**
 * Resolved to the configured `stijnhau_forum.topic_class`, which extends
 * AbstractForumTopic.
 */
interface ForumTopicInterface
{
    public function getId(): ?int;
}
