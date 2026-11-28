<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Model\AbstractForumCategory;
use Stijnhau\ForumBundle\Query\CategorySummary;
use Stijnhau\ForumBundle\Query\ForumReader;
use Stijnhau\ForumBundle\Scope\ForumScopeInterface;

/**
 * The forum's admin: the public categories - list, create, edit, reorder,
 * delete (only once empty, so no topic is ever lost by accident). Access
 * control is the caller's; this only enforces what a category may be.
 */
final class CategoryAdmin
{
    /**
     * @param class-string<AbstractForumCategory> $categoryClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ForumReader $reader,
        private readonly ForumScopeInterface $scope,
        private readonly ContentPolicy $policy,
        private readonly string $categoryClass,
        private readonly bool $descriptionRequired,
    ) {
    }

    /**
     * @return list<CategorySummary>
     */
    public function list(): array
    {
        return $this->reader->publicCategorySummaries();
    }

    public function find(int $id): ?AbstractForumCategory
    {
        return $this->reader->findPublicCategory($id);
    }

    /**
     * A null position puts it last.
     *
     * @throws ForumException
     */
    public function create(string $name, string $description, ?int $position = null): AbstractForumCategory
    {
        [$name, $description] = $this->policy->category($name, $description, $this->descriptionRequired);
        $this->assertNameFree($name, null);

        $category = new ($this->categoryClass)($name, $description, $position ?? $this->nextPosition());
        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    /** @throws ForumException */
    public function update(AbstractForumCategory $category, string $name, string $description, ?int $position = null): void
    {
        $this->assertPublic($category);
        [$name, $description] = $this->policy->category($name, $description, $this->descriptionRequired);
        $this->assertNameFree($name, $category);

        $category->setName($name);
        $category->setDescription($description);
        if (null !== $position) {
            $category->setPosition($position);
        }
        $this->entityManager->flush();
    }

    /**
     * Swaps places with its neighbour, then renumbers 10, 20, 30... so equal
     * or gappy positions can't get stuck.
     *
     * @throws ForumException
     */
    public function move(AbstractForumCategory $category, bool $up): void
    {
        $this->assertPublic($category);
        $ordered = $this->reader->publicCategories();
        $i = array_search($category, $ordered, true);
        $j = $up ? $i - 1 : $i + 1;
        if (false === $i || !isset($ordered[$j])) {
            return;
        }

        [$ordered[$i], $ordered[$j]] = [$ordered[$j], $ordered[$i]];
        foreach ($ordered as $k => $each) {
            $each->setPosition(($k + 1) * 10);
        }
        $this->entityManager->flush();
    }

    /** @throws ForumException */
    public function delete(AbstractForumCategory $category): void
    {
        $this->assertPublic($category);
        if ($this->reader->countTopics($category) > 0) {
            throw ForumException::categoryHasTopics();
        }

        $this->entityManager->remove($category);
        $this->entityManager->flush();
    }

    private function nextPosition(): int
    {
        $positions = array_map(static fn (AbstractForumCategory $c) => $c->getPosition(), $this->reader->publicCategories());

        return ([] === $positions ? 0 : max($positions)) + 10;
    }

    private function assertNameFree(string $name, ?AbstractForumCategory $except): void
    {
        foreach ($this->reader->publicCategories() as $existing) {
            if ($existing !== $except && mb_strtolower($existing->getName()) === mb_strtolower($name)) {
                throw ForumException::categoryNameTaken();
            }
        }
    }

    private function assertPublic(AbstractForumCategory $category): void
    {
        if (!$this->scope->isPublic($category)) {
            throw ForumException::categoryNotFound();
        }
    }
}
