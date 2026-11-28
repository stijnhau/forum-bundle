<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Scope;

use Doctrine\ORM\QueryBuilder;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;

final class AllCategoriesArePublic implements ForumScopeInterface
{
    public function isPublic(AbstractForumCategory $category): bool
    {
        return true;
    }

    public function restrictToPublic(QueryBuilder $queryBuilder, string $categoryAlias): void
    {
    }
}
