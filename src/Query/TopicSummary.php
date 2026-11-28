<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Query;

use Stijnhau\ForumBundle\Model\AbstractForumTopic;

final readonly class TopicSummary
{
    public function __construct(
        public AbstractForumTopic $topic,
        /** Posts after the opening one. */
        public int $replyCount,
    ) {
    }
}
