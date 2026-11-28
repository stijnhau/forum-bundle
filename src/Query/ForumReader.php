<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Query;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;
use Stijnhau\ForumBundle\Model\AbstractForumPost;
use Stijnhau\ForumBundle\Model\AbstractForumTopic;
use Stijnhau\ForumBundle\Scope\ForumScopeInterface;

/**
 * Every read the forum pages need - public categories, a category's topics
 * a page at a time (most recently active first), a topic's posts a page at
 * a time (oldest first) - in a fixed number of queries per page, however
 * many rows it lists.
 *
 * "Public" lookups go through ForumScopeInterface: a category the scope
 * keeps private, and its topics and posts, read as missing (null).
 */
final class ForumReader
{
    /**
     * @param class-string<AbstractForumCategory> $categoryClass
     * @param class-string<AbstractForumTopic>    $topicClass
     * @param class-string<AbstractForumPost>     $postClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ForumScopeInterface $scope,
        private readonly string $categoryClass,
        private readonly string $topicClass,
        private readonly string $postClass,
        private readonly int $perPage,
    ) {
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /**
     * @return list<AbstractForumCategory>
     */
    public function publicCategories(): array
    {
        $queryBuilder = $this->entityManager->createQueryBuilder()
            ->select('c')
            ->from($this->categoryClass, 'c')
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.id', 'ASC');
        $this->scope->restrictToPublic($queryBuilder, 'c');

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * @return list<CategorySummary>
     */
    public function publicCategorySummaries(): array
    {
        return $this->summarize($this->publicCategories());
    }

    /**
     * Topic counts for any categories, public or not, in one query.
     *
     * @param list<AbstractForumCategory> $categories
     *
     * @return list<CategorySummary>
     */
    public function summarize(array $categories): array
    {
        $counts = [];
        if ([] !== $categories) {
            $rows = $this->entityManager->createQueryBuilder()
                ->select('IDENTITY(t.category) AS categoryId', 'COUNT(t.id) AS topicCount')
                ->from($this->topicClass, 't')
                ->andWhere('t.category IN (:categories)')
                ->setParameter('categories', $categories)
                ->groupBy('t.category')
                ->getQuery()
                ->getArrayResult();
            foreach ($rows as $row) {
                $counts[(int) $row['categoryId']] = (int) $row['topicCount'];
            }
        }

        return array_map(static fn (AbstractForumCategory $category) => new CategorySummary($category, $counts[$category->getId()] ?? 0), $categories);
    }

    public function findPublicCategory(int $id): ?AbstractForumCategory
    {
        $category = $this->entityManager->find($this->categoryClass, $id);

        return null !== $category && $this->scope->isPublic($category) ? $category : null;
    }

    public function findPublicTopic(int $id): ?AbstractForumTopic
    {
        $topic = $this->entityManager->find($this->topicClass, $id);

        return null !== $topic && $this->scope->isPublic($topic->getCategory()) ? $topic : null;
    }

    public function findPublicPost(int $id): ?AbstractForumPost
    {
        $post = $this->entityManager->find($this->postClass, $id);

        return null !== $post && $this->scope->isPublic($post->getTopic()->getCategory()) ? $post : null;
    }

    public function countTopics(AbstractForumCategory $category): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from($this->topicClass, 't')
            ->andWhere('t.category = :category')
            ->setParameter('category', $category)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPosts(AbstractForumTopic $topic): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(p.id)')
            ->from($this->postClass, 'p')
            ->andWhere('p.topic = :topic')
            ->setParameter('topic', $topic)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return Page<TopicSummary>
     */
    public function topicsPage(AbstractForumCategory $category, int $requestedPage): Page
    {
        $total = $this->countTopics($category);
        $page = Page::clamp($requestedPage, $total, $this->perPage);

        /** @var list<AbstractForumTopic> $topics */
        $topics = $this->entityManager->createQueryBuilder()
            ->select('t', 'author')
            ->from($this->topicClass, 't')
            ->join('t.author', 'author')
            ->andWhere('t.category = :category')
            ->setParameter('category', $category)
            ->orderBy('t.updatedAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setFirstResult(($page - 1) * $this->perPage)
            ->setMaxResults($this->perPage)
            ->getQuery()
            ->getResult();

        $counts = $this->postCounts($topics);

        return new Page(
            array_map(static fn (AbstractForumTopic $topic) => new TopicSummary($topic, max(0, ($counts[$topic->getId()] ?? 1) - 1)), $topics),
            $page,
            Page::lastPage($total, $this->perPage),
            $total,
        );
    }

    /**
     * @return Page<AbstractForumPost>
     */
    public function postsPage(AbstractForumTopic $topic, int $requestedPage): Page
    {
        $total = $this->countPosts($topic);
        $page = Page::clamp($requestedPage, $total, $this->perPage);

        $posts = $this->postsQuery($topic)
            ->setFirstResult(($page - 1) * $this->perPage)
            ->setMaxResults($this->perPage)
            ->getQuery()
            ->getResult();

        return new Page($posts, $page, Page::lastPage($total, $this->perPage), $total);
    }

    /**
     * The replies only - everything after the opening post - for pages that
     * show the opening post on its own above every page of replies.
     *
     * @return Page<AbstractForumPost>
     */
    public function repliesPage(AbstractForumTopic $topic, int $requestedPage): Page
    {
        $total = max(0, $this->countPosts($topic) - 1);
        $page = Page::clamp($requestedPage, $total, $this->perPage);

        $replies = $this->postsQuery($topic)
            ->setFirstResult(($page - 1) * $this->perPage + 1)
            ->setMaxResults($this->perPage)
            ->getQuery()
            ->getResult();

        return new Page($replies, $page, Page::lastPage($total, $this->perPage), $total);
    }

    public function lastPage(AbstractForumTopic $topic): int
    {
        return Page::lastPage($this->countPosts($topic), $this->perPage);
    }

    /** The topic's first post - what was written when it was started. */
    public function openingPost(AbstractForumTopic $topic): ?AbstractForumPost
    {
        return $this->postsQuery($topic)->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    public function isOpeningPost(AbstractForumPost $post): bool
    {
        return $this->openingPost($post->getTopic()) === $post;
    }

    private function postsQuery(AbstractForumTopic $topic): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('p', 'author')
            ->from($this->postClass, 'p')
            ->join('p.author', 'author')
            ->andWhere('p.topic = :topic')
            ->setParameter('topic', $topic)
            ->orderBy('p.createdAt', 'ASC')
            // Posts created in the same second share a createdAt; without
            // a unique tie-break they could swap places across pages.
            ->addOrderBy('p.id', 'ASC');
    }

    /**
     * @param list<AbstractForumTopic> $topics
     *
     * @return array<int, int> topic id => post count
     */
    private function postCounts(array $topics): array
    {
        if ([] === $topics) {
            return [];
        }

        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(p.topic) AS topicId', 'COUNT(p.id) AS postCount')
            ->from($this->postClass, 'p')
            ->andWhere('p.topic IN (:topics)')
            ->setParameter('topics', $topics)
            ->groupBy('p.topic')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['topicId']] = (int) $row['postCount'];
        }

        return $counts;
    }
}
