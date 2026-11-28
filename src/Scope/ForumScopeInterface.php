<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Scope;

use Doctrine\ORM\QueryBuilder;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;

/**
 * Which categories make up the public forum. An app whose category table
 * also holds private sub-forums (an alliance's or gang's own categories)
 * implements this to keep those out: every public listing, every lookup by
 * id and every post goes through it. Register one service implementing it
 * (autowiring alias); the default treats every category as public.
 */
interface ForumScopeInterface
{
    public function isPublic(AbstractForumCategory $category): bool;

    /** Narrows a query whose root (or a join) aliased the category as $categoryAlias. */
    public function restrictToPublic(QueryBuilder $queryBuilder, string $categoryAlias): void;
}
