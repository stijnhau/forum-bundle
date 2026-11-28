<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Query;

use Stijnhau\ForumBundle\Model\AbstractForumCategory;

final readonly class CategorySummary
{
    public function __construct(
        public AbstractForumCategory $category,
        public int $topicCount,
    ) {
    }
}
