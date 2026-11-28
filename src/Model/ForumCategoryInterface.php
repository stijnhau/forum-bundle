<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Model;

/**
 * Resolved to the configured `stijnhau_forum.category_class`, which extends
 * AbstractForumCategory - only there so associations can point at the
 * app's concrete class.
 */
interface ForumCategoryInterface
{
    public function getId(): ?int;
}
