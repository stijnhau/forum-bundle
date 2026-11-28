<?php

declare(strict_types=1);

namespace Stijnhau\ForumBundle\Tests;

use Stijnhau\ForumBundle\Exception\ForumException;
use Stijnhau\ForumBundle\Query\CategorySummary;
use Stijnhau\ForumBundle\Service\CategoryAdmin;
use Stijnhau\ForumBundle\Service\Forum;

final class CategoryAdminTest extends ForumTestCase
{
    public function testCreateAppendsAndRefusesDuplicates(): void
    {
        $admin = $this->service(CategoryAdmin::class);
        $admin->create('News', 'What is new', 5);
        $admin->create('Help', 'Ask away');

        self::assertSame([['News', 5], ['Help', 15]], array_map(static fn (CategorySummary $s) => [$s->category->getName(), $s->category->getPosition()], $admin->list()));

        $this->expectExceptionObject(ForumException::categoryNameTaken());
        $admin->create('news', 'again');
    }

    public function testMoveRenumbersAndDeleteNeedsAnEmptyCategory(): void
    {
        $admin = $this->service(CategoryAdmin::class);
        $a = $admin->create('A', 'a', 10);
        $b = $admin->create('B', 'b', 10);
        $c = $admin->create('C', 'c', 10);

        $admin->move($c, true);
        self::assertSame(['A', 'C', 'B'], array_map(static fn (CategorySummary $s) => $s->category->getName(), $admin->list()));
        self::assertSame([10, 30, 20], [$a->getPosition(), $b->getPosition(), $c->getPosition()]);

        $this->service(Forum::class)->startTopic($this->user('alice'), $a, 'T', 'b');
        try {
            $admin->delete($a);
            self::fail('A category with topics stays.');
        } catch (ForumException $e) {
            self::assertSame('error.category_has_topics', $e->getKey());
        }

        $admin->delete($b);
        self::assertCount(2, $admin->list());
    }
}
